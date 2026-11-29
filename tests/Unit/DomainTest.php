<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay\Tests;

use Nayzo\Clictopay\Key;
use Nayzo\Clictopay\Money;
use Nayzo\Clictopay\PaymentStatus;
use PHPUnit\Framework\TestCase;

final class DomainTest extends TestCase
{
    public function testIsoCurrencyAmounts(): void
    {
        self::assertSame(788, Money::numeric('TND'));
        self::assertSame(978, Money::numeric('EUR'));
        self::assertSame(840, Money::numeric('USD'));
        self::assertSame(1000, Money::minor('1', 'TND'));
        self::assertSame(1235, Money::minor('1.2345', 'TND'));
        self::assertSame(1000, Money::minor('0.9995', 'TND'));
        self::assertSame(120, Money::minor('1.20499', 'EUR'));
        self::assertSame(101, Money::minor('1.005', 'USD'));
        self::assertSame(1.235, Money::major(1235, 'TND'));
    }

    public function testUnsupportedCurrency(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::minor('1', 'GBP');
    }

    public function testOverflowIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::minor((string) PHP_INT_MAX, 'TND');
    }

    public function testReturnSignatureBindsCustomerCartShopAndPurpose(): void
    {
        $signature = Key::sign('fixture', 'return', 'attempt', '1', '2', '3');
        self::assertTrue(Key::matches($signature, 'fixture', 'return', 'attempt', '1', '2', '3'));
        self::assertFalse(Key::matches($signature, 'fixture', 'return', 'attempt', '1', '2', '4'));
        self::assertFalse(Key::matches($signature, 'fixture', 'return', 'attempt', '1', '5', '3'));
        self::assertFalse(Key::matches($signature, 'fixture', 'return', 'attempt', '6', '2', '3'));
        self::assertFalse(Key::matches($signature, 'fixture', 'cron', 'attempt', '1', '2', '3'));
        self::assertFalse(Key::matches($signature, 'rotated', 'return', 'attempt', '1', '2', '3'));
    }

    public function testBpcStatusMappingAndPaidChecks(): void
    {
        foreach (['pending', 'pending', 'paid', 'cancelled', 'refunded', 'pending', 'declined'] as $code => $expected) {
            self::assertSame($expected, (new PaymentStatus($code, 1235, 788, 'attempt'))->evaluate(1235, 788, 'attempt'));
        }
        $paid = new PaymentStatus(2, 1235, 788, 'attempt');
        self::assertSame('mismatch', $paid->evaluate(1234, 788, 'attempt'));
        self::assertSame('mismatch', $paid->evaluate(1235, 978, 'attempt'));
        self::assertSame('mismatch', $paid->evaluate(1235, 788, 'another'));
        self::assertSame('mismatch', (new PaymentStatus(2, null, null, null))->evaluate(1235, 788, 'attempt'));
    }
}
