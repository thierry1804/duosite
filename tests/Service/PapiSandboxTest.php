<?php

namespace App\Tests\Service;

use App\Service\PapiPaymentService;
use App\Service\PapiSandbox;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class PapiSandboxTest extends TestCase
{
    private const SECRET = 'pwhsec_test';

    private function sandbox(string $mode = 'local', string $env = 'dev'): PapiSandbox
    {
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(
            static fn (string $name, array $params) => 'http://localhost/sandbox/papi/' . $params['token']
        );

        return new PapiSandbox($urls, self::SECRET, 'app-secret', $mode, $env);
    }

    public function testDisabledInProdEvenWithFlag(): void
    {
        self::assertFalse($this->sandbox('local', 'prod')->isEnabled());
        self::assertFalse($this->sandbox('', 'dev')->isEnabled());
        self::assertTrue($this->sandbox('local', 'dev')->isEnabled());
    }

    public function testApiModeAllowedInProdButAmountLockedThere(): void
    {
        $prod = $this->sandbox('api', 'prod');
        self::assertTrue($prod->isApiCheckout());
        self::assertFalse($prod->canEditAmount());
        self::assertTrue($this->sandbox('api', 'dev')->canEditAmount());
    }

    public function testLinkRoundTripAndTamperDetection(): void
    {
        $sandbox = $this->sandbox();
        $link = $sandbox->createLink(12500.0, 'Jean', 'DUO-1', 'Test', 'http://x/n', 'http://x/ok', 'http://x/ko', 'MVOLA');
        self::assertTrue($link['isTestMode']);

        $token = substr($link['paymentLink'], strlen('http://localhost/sandbox/papi/'));
        $data = $sandbox->decode($token);
        self::assertSame('DUO-1', $data['reference']);
        self::assertSame(12500.0, (float) $data['amount']);

        [$payload, $sig] = explode('.', $token, 2);
        self::assertNull($sandbox->decode($payload . 'A.' . $sig));
        self::assertNull($sandbox->decode('garbage'));
    }

    public function testSignedNotificationPassesRealVerifier(): void
    {
        $sandbox = $this->sandbox();
        $payment = ['reference' => 'DUO-1', 'amount' => 1000, 'provider' => 'MVOLA'];
        $body = json_encode($sandbox->buildNotification($payment, 'success', '0341230001'));

        $papi = new PapiPaymentService(new MockHttpClient(), new NullLogger(), 'key', self::SECRET);
        self::assertTrue($papi->verifyNotificationSignature($body, $sandbox->signatureHeader($body)));
        self::assertFalse($papi->verifyNotificationSignature($body . ' ', $sandbox->signatureHeader($body)));

        self::assertSame('FAILED', $sandbox->buildNotification($payment, 'blocked', '0341230004')['paymentStatus']);
        self::assertSame('PENDING', $sandbox->buildNotification($payment, 'pending', '0341230001')['paymentStatus']);
    }

    public function testPaymentServiceDelegatesToSandboxWithoutHttpCall(): void
    {
        $papi = new PapiPaymentService(new MockHttpClient(static fn () => throw new \LogicException('no HTTP expected')), new NullLogger(), 'key', self::SECRET, 'https://x', $this->sandbox());
        $link = $papi->createPaymentLink(500.0, 'A', 'R1', 'D');
        self::assertStringContainsString('/sandbox/papi/', $link['paymentLink']);
    }

    public function testInitiatePaymentSendsExpectedRequestAndReturnsData(): void
    {
        $captured = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$captured) {
            $captured = ['method' => $method, 'url' => $url, 'body' => json_decode($options['body'], true), 'headers' => $options['normalized_headers']['token'][0] ?? null];

            return new \Symfony\Component\HttpClient\Response\MockResponse(json_encode(['data' => ['paymentStatus' => 'PENDING', 'reference' => 'DUO-1', 'papiPaymentReference' => 'abc']]));
        });
        $papi = new PapiPaymentService($client, new NullLogger(), 'key123', self::SECRET, 'https://papi.test/api');

        $data = $papi->initiatePayment('MVOLA', 5000, 'DUO-1', 'Desc', 'Jean', '0341230001', null, 'http://x/n');

        self::assertSame('PENDING', $data['paymentStatus']);
        self::assertSame('POST', $captured['method']);
        self::assertSame('https://papi.test/api/v1/payments', $captured['url']);
        self::assertSame('Token: key123', $captured['headers']);
        self::assertSame(5000, $captured['body']['amount']);
        self::assertSame('MGA', $captured['body']['currency']);
        self::assertArrayNotHasKey('temporaryCode', $captured['body']);
    }

    public function testInitiatePaymentThrowsOnApiError(): void
    {
        $client = new MockHttpClient(new \Symfony\Component\HttpClient\Response\MockResponse(
            json_encode(['error' => ['code' => 'PAYMENT_CONFLICT', 'message' => 'Conflit']]),
            ['http_code' => 409]
        ));
        $papi = new PapiPaymentService($client, new NullLogger(), 'k', self::SECRET);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_CONFLICT');
        $papi->initiatePayment('MVOLA', 5000, 'R', 'D', 'N', '0341230001');
    }
}
