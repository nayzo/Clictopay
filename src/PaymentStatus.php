<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay;

final class PaymentStatus
{
    /** @var int */
    private $status;
    /** @var ?int */
    private $amount;
    /** @var ?int */
    private $currency;
    /** @var ?string */
    private $number;

    public function __construct(int $status, ?int $amount, ?int $currency, ?string $number)
    {
        $this->status = $status;
        $this->amount = $amount;
        $this->currency = $currency;
        $this->number = $number;
    }

    public function code(): int
    {
        return $this->status;
    }

    public function evaluate(int $amount, int $currency, string $number): string
    {
        if ($this->status === 2) {
            return $this->amount === $amount && $this->currency === $currency && $this->number === $number
                ? 'paid' : 'mismatch';
        }

        return [3 => 'cancelled', 4 => 'refunded', 6 => 'declined'][$this->status] ?? 'pending';
    }
}
