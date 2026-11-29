<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

final class Key
{
    public static function sign(string $secret, string $purpose, string ...$parts): string
    {
        return hash_hmac('sha256', 'clictopay:'.$purpose.':'.implode(':', $parts), $secret);
    }

    public static function matches(string $candidate, string $secret, string $purpose, string ...$parts): bool
    {
        return hash_equals(self::sign($secret, $purpose, ...$parts), $candidate);
    }
}
