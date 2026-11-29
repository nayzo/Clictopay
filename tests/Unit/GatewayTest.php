<?php

/*
 * (c) Ala Eddine Khefifi <alakfpro@gmail.com>
 * Distributed under the BSD terms in LICENSE.
 */

declare(strict_types=1);

namespace Nayzo\Clictopay\Tests;

use Nayzo\Clictopay\Gateway;
use Nayzo\Clictopay\GatewayException;
use Nayzo\Clictopay\Transport;
use PHPUnit\Framework\TestCase;

final class GatewayTest extends TestCase
{
    public function testRegistrationPostsCredentialsAndSameSignedReturnForSuccessAndFailure(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('post')->with(
            'https://test.clictopay.com/payment/rest/register.do',
            ['userName' => 'merchant', 'password' => 'fixture', 'orderNumber' => 'attempt', 'amount' => 1501,
                'currency' => 788, 'returnUrl' => 'https://shop.example/return?key=signed', 'failUrl' => 'https://shop.example/return?key=signed',
                'language' => 'fr', 'description' => 'PrestaShop payment attempt']
        )->willReturn('{"OrderId":"gateway-id","FormURL":"https://test.clictopay.com/pay","ErrorCode":"0"}');
        $gateway = new Gateway('test', 'merchant', 'fixture', $transport);
        self::assertSame(['order_id' => 'gateway-id', 'form_url' => 'https://test.clictopay.com/pay'],
            $gateway->register('attempt', 1501, 788, 'https://shop.example/return?key=signed', 'fr'));
    }

    public function testOnlyHttpsFormOnSelectedHostIsAccepted(): void
    {
        foreach (['http://test.clictopay.com/pay', 'https://unrelated.example/pay', 'https://ipay.clictopay.com/pay', 'https://merchant@test.clictopay.com/pay', 'https://test.clictopay.com:8443/pay'] as $url) {
            $gateway = $this->gateway(json_encode(['formUrl' => $url, 'orderId' => 'id']));
            try {
                $gateway->register('attempt', 1235, 788, 'https://shop.example/return', 'en');
                self::fail('The form URL should have been rejected.');
            } catch (GatewayException $exception) {
                self::assertSame(GatewayException::PROTOCOL, $exception->getCode());
            }
        }
    }

    public function testGatewayErrorIsSanitized(): void
    {
        $this->expectException(GatewayException::class);
        $this->expectExceptionCode(GatewayException::REJECTED);
        $this->expectExceptionMessage('Gateway rejected registration');
        $this->gateway('{"errorCode":"5","errorMessage":"merchant:fixture"}')->register('attempt', 1235, 788, 'https://shop.example/return', 'en');
    }

    public function testStatusUsesServerOrderIdAndAcceptsNumericStringsAndMixedCase(): void
    {
        $transport = $this->createMock(Transport::class);
        $transport->expects(self::once())->method('post')->with('https://ipay.clictopay.com/payment/rest/getOrderStatusExtended.do',
            ['userName' => 'merchant', 'password' => 'fixture', 'orderId' => 'gateway-id'])
            ->willReturn('{"ORDERSTATUS":"02","AMOUNT":1235,"Currency":"788","OrderNumber":"attempt","errorCode":0}');
        $status = (new Gateway('production', 'merchant', 'fixture', $transport))->status('gateway-id');
        self::assertSame('paid', $status->evaluate(1235, 788, 'attempt'));
    }

    public function testDeclinedStatusAndPaidWithInvalidAmount(): void
    {
        self::assertSame('declined', $this->gateway('{"orderStatus":6,"actionCode":52}')->status('id')->evaluate(1235, 788, 'attempt'));
        self::assertSame('mismatch', $this->gateway('{"orderStatus":2,"amount":1235.0,"currency":788,"orderNumber":"attempt"}')->status('id')->evaluate(1235, 788, 'attempt'));
    }

    public function testMalformedOrAmbiguousResponsesFailClosed(): void
    {
        foreach (['{', '[]', '{"orderStatus":2,"OrderStatus":0}', '{"orderStatus":2,"errorCode":5}', '{"orderStatus":2,"errorCode":null}', '{"orderStatus":7}'] as $body) {
            try {
                $this->gateway($body)->status('id');
                self::fail('The status should have been rejected.');
            } catch (GatewayException $exception) {
                self::assertContains($exception->getCode(), [GatewayException::PROTOCOL, GatewayException::REJECTED]);
            }
        }
    }

    public function testTimeoutDoesNotBecomeADecline(): void
    {
        $transport = $this->createStub(Transport::class);
        $transport->method('post')->willThrowException(new GatewayException('Timeout', GatewayException::TRANSPORT));
        $this->expectException(GatewayException::class);
        $this->expectExceptionCode(GatewayException::TRANSPORT);
        (new Gateway('test', 'merchant', 'fixture', $transport))->status('id');
    }

    public function testConnectionProbeDistinguishesDenialFromAnUnknownOrder(): void
    {
        self::assertSame('denied', $this->gateway('{"ErrorCode":"5","ErrorMessage":"Access denied"}')->probe());
        self::assertSame('not_found', $this->gateway('{"errorCode":6,"errorMessage":"Order not found"}')->probe());
        self::assertSame('unknown', $this->gateway('{"errorCode":6,"errorMessage":"Invalid parameter"}')->probe());
    }

    private function gateway(string $response): Gateway
    {
        $transport = $this->createStub(Transport::class);
        $transport->method('post')->willReturn($response);

        return new Gateway('test', 'merchant', 'fixture', $transport);
    }
}
