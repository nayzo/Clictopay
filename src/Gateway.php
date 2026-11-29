<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

final class Gateway
{
    private const HOSTS = ['test' => 'test.clictopay.com', 'production' => 'ipay.clictopay.com'];

    /** @var string */
    private $host;
    /** @var string */
    private $username;
    /** @var string */
    private $password;
    /** @var Transport */
    private $transport;

    public function __construct(string $mode, string $username, string $password, ?Transport $transport = null)
    {
        if (!isset(self::HOSTS[$mode]) || $username === '' || $password === '') {
            throw new \InvalidArgumentException('Incomplete gateway configuration');
        }

        $this->host = self::HOSTS[$mode];
        $this->username = $username;
        $this->password = $password;
        $this->transport = $transport ?? new CurlTransport();
    }

    /** @return array{order_id: string, form_url: string} */
    public function register(string $number, int $amount, int $currency, string $returnUrl, string $language): array
    {
        $data = $this->request('register.do', [
            'orderNumber' => $number,
            'amount' => $amount,
            'currency' => $currency,
            'returnUrl' => $returnUrl,
            'failUrl' => $returnUrl,
            'language' => $language,
            'description' => 'PrestaShop payment '.$number,
        ]);
        $id = $data['orderid'] ?? null;
        $url = $data['formurl'] ?? null;
        $error = self::errorCode($data);

        if ($error !== null && $error !== 0 && $id === null && $url === null) {
            throw new GatewayException('Gateway rejected registration', GatewayException::REJECTED);
        }
        $parts = is_string($url) && filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        if ($error !== 0 || !is_string($id) || !preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $id)
            || !is_string($url) || $parts === false || ($parts['scheme'] ?? '') !== 'https'
            || strcasecmp($parts['host'] ?? '', $this->host) !== 0 || ($parts['port'] ?? 443) !== 443
            || isset($parts['user']) || isset($parts['pass'])) {
            throw new GatewayException('Unrecognized registration response', GatewayException::PROTOCOL);
        }

        return ['order_id' => $id, 'form_url' => $url];
    }

    public function status(string $orderId): PaymentStatus
    {
        $data = $this->request('getOrderStatusExtended.do', ['orderId' => $orderId]);
        if (self::errorCode($data) !== 0) {
            throw new GatewayException('Gateway rejected status lookup', GatewayException::REJECTED);
        }
        $status = self::number($data['orderstatus'] ?? null);
        if ($status === null || $status < 0 || $status > 6) {
            throw new GatewayException('Unrecognized order status', GatewayException::PROTOCOL);
        }
        $number = $data['ordernumber'] ?? null;

        return new PaymentStatus($status, self::number($data['amount'] ?? null), self::number($data['currency'] ?? null), is_string($number) ? $number : null);
    }

    public function probe(): string
    {
        $id = bin2hex(random_bytes(16));
        $id = substr($id, 0, 8).'-'.substr($id, 8, 4).'-'.substr($id, 12, 4).'-'.substr($id, 16, 4).'-'.substr($id, 20);
        $data = $this->request('getOrderStatusExtended.do', ['orderId' => $id]);
        $error = self::number($data['errorcode'] ?? null);
        $message = $data['errormessage'] ?? '';
        $message = is_string($message) ? $message : '';
        if ($error === 5 || preg_match('/access denied|authentication failed|invalid (credentials|password)|accès refusé/iu', $message)) {
            return 'denied';
        }
        if ($error !== null && $error !== 0 && preg_match('/order (?:id )?(?:not found|does not exist)|unknown order|commande (?:introuvable|inconnue)/iu', $message)) {
            return 'not_found';
        }

        return 'unknown';
    }

    /**
     * @param array<string, int|string> $fields
     *
     * @return array<string, mixed>
     */
    private function request(string $method, array $fields): array
    {
        $decoded = json_decode($this->transport->post('https://'.$this->host.'/payment/rest/'.$method, [
            'userName' => $this->username,
            'password' => $this->password,
        ] + $fields), true, 16, JSON_BIGINT_AS_STRING);
        if (!is_array($decoded) || $decoded === []) {
            throw new GatewayException('Invalid gateway response', GatewayException::PROTOCOL);
        }

        $result = [];
        foreach ($decoded as $key => $value) {
            if (!is_string($key) || array_key_exists(strtolower($key), $result)) {
                throw new GatewayException('Ambiguous gateway response', GatewayException::PROTOCOL);
            }
            $result[strtolower($key)] = $value;
        }

        return $result;
    }

    /** @param mixed $value */
    private static function number($value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value) || !preg_match('/\A[0-9]+\z/', $value)) {
            return null;
        }
        $digits = ltrim($value, '0');
        $parsed = (int) $digits;

        return (string) $parsed === ($digits === '' ? '0' : $digits) ? $parsed : null;
    }

    /** @param array<string, mixed> $data */
    private static function errorCode(array $data): ?int
    {
        return array_key_exists('errorcode', $data) ? self::number($data['errorcode']) : 0;
    }
}
