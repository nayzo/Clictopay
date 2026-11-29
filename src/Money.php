<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

final class Money
{
    public const CURRENCIES = ['TND' => [788, 3], 'EUR' => [978, 2], 'USD' => [840, 2]];

    public static function numeric(string $iso): int
    {
        if (!isset(self::CURRENCIES[$iso])) {
            throw new \InvalidArgumentException('Unsupported currency');
        }

        return self::CURRENCIES[$iso][0];
    }

    public static function minor(string $decimal, string $iso): int
    {
        if (!isset(self::CURRENCIES[$iso]) || !preg_match('/\A([0-9]+)(?:\.([0-9]+))?\z/', $decimal, $parts)) {
            throw new \InvalidArgumentException('Invalid amount or currency');
        }

        $exponent = self::CURRENCIES[$iso][1];
        $fraction = str_pad($parts[2] ?? '', $exponent + 1, '0');
        $value = ltrim($parts[1].substr($fraction, 0, $exponent), '0');
        $roundUp = $fraction[$exponent] >= '5';
        $limit = (string) (PHP_INT_MAX - (int) $roundUp);
        if (strlen($value) > strlen($limit) || (strlen($value) === strlen($limit) && strcmp($value, $limit) > 0)) {
            throw new \InvalidArgumentException('Amount out of range');
        }

        return (int) $value + (int) $roundUp;
    }

    public static function major(int $minor, string $iso): float
    {
        self::numeric($iso);

        return $minor / (10 ** self::CURRENCIES[$iso][1]);
    }
}
