<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

final class GatewayException extends \RuntimeException
{
    public const TRANSPORT = 1;
    public const PROTOCOL = 2;
    public const REJECTED = 3;
}
