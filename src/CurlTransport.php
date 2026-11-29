<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

final class CurlTransport implements Transport
{
    public function post(string $url, array $fields): string
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new GatewayException('Could not initialize gateway transport', GatewayException::TRANSPORT);
        }

        $body = '';
        try {
            $configured = curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => http_build_query($fields, '', '&', PHP_QUERY_RFC3986),
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/x-www-form-urlencoded'],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > 65536) {
                        return 0;
                    }
                    $body .= $chunk;

                    return strlen($chunk);
                },
            ]);
            if (!$configured || curl_exec($handle) === false) {
                throw new GatewayException('Gateway transport failed', GatewayException::TRANSPORT);
            }
            $code = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            if ($code < 200 || $code >= 300) {
                throw new GatewayException('Unexpected gateway HTTP status', GatewayException::TRANSPORT);
            }

            return $body;
        } finally {
            // PHP 8 releases CurlHandle when its last reference goes out of scope.
            if (is_resource($handle)) {
                curl_close($handle);
            }
        }
    }
}
