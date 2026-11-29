<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

interface Transport
{
    /** @param array<string, int|string> $fields */
    public function post(string $url, array $fields): string;
}
