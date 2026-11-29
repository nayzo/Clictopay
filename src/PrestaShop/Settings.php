<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay\PrestaShop;

use Configuration;
use Nayzo\Clictopay\Gateway;
use Nayzo\Clictopay\Key;
use OrderState;
use Shop;
use Validate;

final class Settings
{
    private const NAME = 'CLICTOPAY_SETTINGS';
    public const DEFAULTS = [
        'MODE' => 'test', 'LOGIN' => '', 'PASSWORD' => '', 'LANGUAGE' => 'fr',
        'CURRENCIES' => 'TND', 'ORDER_STATE' => '0', 'DEBUG' => '0',
    ];

    public static function get(string $key, Shop $shop): string
    {
        return self::all($shop)[$key] ?? self::DEFAULTS[$key];
    }

    public static function saveAll(array $values, Shop $shop): void
    {
        $encoded = json_encode($values + self::all($shop));
        if ($encoded === false || !Configuration::updateValue(self::NAME, base64_encode($encoded), false, (int) $shop->id_shop_group, (int) $shop->id)) {
            throw new \RuntimeException('Could not save payment configuration');
        }
    }

    public static function delete(): bool
    {
        $ok = Configuration::deleteByName(self::NAME);
        foreach (['FIXED', 'VAR', 'FIXED_FOREIGN', 'VAR_FOREIGN'] as $suffix) {
            $ok = Configuration::deleteByName('CONF_CLICTOPAY_'.$suffix) && $ok;
        }

        return $ok;
    }

    public static function orderState(Shop $shop): int
    {
        return (int) self::get('ORDER_STATE', $shop)
            ?: (int) Configuration::get('PS_OS_PAYMENT', null, (int) $shop->id_shop_group, (int) $shop->id);
    }

    public static function isPaidState(int $id): bool
    {
        $state = new OrderState($id);

        return Validate::isLoadedObject($state) && $state->logable && $state->paid && !$state->deleted;
    }

    public static function account(Shop $shop): string
    {
        return Key::sign(_COOKIE_KEY_, 'account', (string) $shop->id, self::get('MODE', $shop), self::get('LOGIN', $shop));
    }

    public static function gateway(Shop $shop): Gateway
    {
        return new Gateway(self::get('MODE', $shop), self::get('LOGIN', $shop), self::password($shop));
    }

    public static function cronToken(Shop $shop): string
    {
        return Key::sign(_COOKIE_KEY_, 'cron', (string) $shop->id);
    }

    public static function seal(string $password, Shop $shop): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($password, 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, $iv, $tag, (string) $shop->id);
        if ($encrypted === false) {
            throw new \RuntimeException('Could not store gateway password');
        }

        return base64_encode($iv.$tag.$encrypted);
    }

    private static function password(Shop $shop): string
    {
        $record = base64_decode(self::get('PASSWORD', $shop), true);
        if ($record === false || strlen($record) <= 28) {
            return '';
        }
        $password = openssl_decrypt(substr($record, 28), 'aes-256-gcm', self::encryptionKey(), OPENSSL_RAW_DATA, substr($record, 0, 12), substr($record, 12, 16), (string) $shop->id);

        return $password === false ? '' : $password;
    }

    private static function encryptionKey(): string
    {
        return hash_hmac('sha256', 'clictopay:stored-password', _COOKIE_KEY_, true);
    }

    private static function all(Shop $shop): array
    {
        $raw = base64_decode((string) Configuration::get(self::NAME, null, (int) $shop->id_shop_group, (int) $shop->id), true);
        $decoded = $raw === false ? null : json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
