<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Http\Response;
use Cryptonly\Sdk\Http\Transport;
use Cryptonly\Sdk\Http\TransportException;
use Cryptonly\Sdk\Tests\Support\FakeHttpClient;
use Cryptonly\Sdk\Version;
use PHPUnit\Framework\TestCase;

final class TransportTest extends TestCase
{
    private FakeHttpClient $http;

    /** @var list<int> */
    private array $sleeps = [];

    /**
     * @param Response|\Throwable|callable ...$replies
     */
    private function transport(array $overrides = [], ...$replies): Transport
    {
        $this->http = new FakeHttpClient(...$replies);
        $this->sleeps = [];

        return new Transport(
            'https://api.example',
            'key_123',
            $overrides['timeout'] ?? 1.0,
            $overrides['maxRetries'] ?? 2,
            $this->http,
            $overrides['appInfo'] ?? null,
            function (int $ms): void {
                $this->sleeps[] = $ms;
            }
        );
    }

    /**
     * @param array<string, mixed> $extra
     * @return array{error: array<string, mixed>}
     */
    private static function v2Error(string $code, array $extra = []): array
    {
        return [
            'error' => $extra + [
                'code' => $code,
                'message' => $code . ' happened',
                'fields' => null,
                'details' => null,
                'docUrl' => 'https://docs.cryptonly.net/api-reference/errors/#' . $code,
                'requestId' => 'req_1',
            ],
        ];
    }

    private function catchApi(callable $call): ApiException
    {
        try {
            $call();
        } catch (ApiException $e) {
            return $e;
        }
        self::fail('Expected an ApiException');
    }

    public function testSendsTheKeyAsABearerTokenAndNamesTheSdk(): void
    {
        $this->transport([], FakeHttpClient::reply(['data' => 1]))->request('GET', '/v2/account');
        $last = $this->http->last();

        self::assertSame('https://api.example/v2/account', $last['url']);
        self::assertSame('Bearer key_123', $last['headers']['authorization']);
        self::assertSame(Version::VERSION, $last['headers']['x-cryptonly-php-sdk-version']);
        self::assertMatchesRegularExpression(
            '#^cryptonly-php-sdk/' . \preg_quote(Version::VERSION, '#') . ' PHP/\d+\.\d+\.\d+$#',
            $last['headers']['user-agent']
        );
        self::assertSame('application/json', $last['headers']['accept']);
        self::assertArrayNotHasKey('x-cryptonly-plugin-name', $last['headers']);
        self::assertArrayNotHasKey('content-type', $last['headers']);
        self::assertNull($last['rawBody']);
    }

    public function testNamesThePluginBuiltOnTheSdk(): void
    {
        $this->transport(['appInfo' => ['name' => 'whmcs', 'version' => '2.0.0']], FakeHttpClient::reply(['data' => 1]))
            ->request('GET', '/v2/account');
        $headers = $this->http->last()['headers'];

        self::assertSame('whmcs', $headers['x-cryptonly-plugin-name']);
        self::assertSame('2.0.0', $headers['x-cryptonly-plugin-version']);
        self::assertStringEndsWith(' whmcs/2.0.0', $headers['user-agent']);
    }

    public function testBuildsTheQueryAndDropsNullValues(): void
    {
        $this->transport([], FakeHttpClient::reply(['data' => []]))->request('GET', '/v2/invoices', [
            'limit' => 5,
            'status' => null,
            'reference' => 'a b',
            'includeTests' => true,
            'other' => false,
        ]);

        self::assertSame(
            'https://api.example/v2/invoices?limit=5&reference=a+b&includeTests=true&other=false',
            $this->http->last()['url']
        );
    }

    public function testRefusesAQueryValueThatIsNotScalar(): void
    {
        $transport = $this->transport([]);
        $this->expectException(InvalidArgumentException::class);
        $transport->request('GET', '/v2/invoices', ['status' => ['paid']]);
    }

    public function testSendsTheBodyAsJsonWithAmountsAsGiven(): void
    {
        $this->transport([], FakeHttpClient::reply(['data' => 1]))->request('POST', '/v2/invoices', [], [
            'amount' => '49.90',
            'currency' => 'EUR',
            'description' => 'Café / order',
            'items' => [['name' => 'A', 'quantity' => 1, 'unitPrice' => '49.90']],
        ]);

        $last = $this->http->last();
        self::assertSame('application/json', $last['headers']['content-type']);
        self::assertSame(
            '{"amount":"49.90","currency":"EUR","description":"Café / order","items":[{"name":"A","quantity":1,"unitPrice":"49.90"}]}',
            $last['rawBody']
        );
    }

    public function testRefusesABodyThatIsNotJson(): void
    {
        $transport = $this->transport([]);
        $this->expectException(InvalidArgumentException::class);
        $transport->request('POST', '/v2/invoices', [], ['description' => "\xB1\x31"]);
    }

    public function testGeneratesAnIdempotencyKeyForAPostAndNoneForAGet(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(['data' => 1]));
        $transport->request('POST', '/v2/invoices', [], ['amount' => '1']);
        $transport->request('GET', '/v2/invoices');

        self::assertMatchesRegularExpression(
            '/^sdk-[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $this->http->requests[0]['headers']['idempotency-key']
        );
        self::assertArrayNotHasKey('idempotency-key', $this->http->requests[1]['headers']);
    }

    public function testSendsTheCallersIdempotencyKey(): void
    {
        $this->transport([], FakeHttpClient::reply(['data' => 1]))
            ->request('POST', '/v2/invoices', [], [], ['idempotencyKey' => 'order-1001-create']);

        self::assertSame('order-1001-create', $this->http->last()['headers']['idempotency-key']);
    }

    public function testAPostWithoutABodyHasNoContentType(): void
    {
        $this->transport([], FakeHttpClient::reply(['data' => 1]))->request('POST', '/v2/invoices/inv_1/cancel');

        self::assertArrayNotHasKey('content-type', $this->http->last()['headers']);
        self::assertNull($this->http->last()['rawBody']);
        self::assertArrayHasKey('idempotency-key', $this->http->last()['headers']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function badIdempotencyKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'space' => ['two words'];
        yield 'too long' => [\str_repeat('x', 256)];
        yield 'newline' => ["line\nbreak"];
        yield 'trailing newline' => ["key\n"];
        yield 'not a string' => [123];
    }

    /**
     * @dataProvider badIdempotencyKeys
     * @param mixed $key
     */
    public function testRefusesAnIdempotencyKeyThatCannotGoIntoAHeader($key): void
    {
        $transport = $this->transport([]);
        try {
            $transport->request('POST', '/v2/invoices', [], [], ['idempotencyKey' => $key]);
            self::fail('Expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testReportsTheKeyAFailedPostCarried(): void
    {
        $transport = $this->transport(['maxRetries' => 0], new TransportException('connection refused'));
        $error = $this->catchApi(fn () => $transport->request('POST', '/v2/withdrawals', [], []));

        self::assertSame($this->http->last()['headers']['idempotency-key'], $error->getIdempotencyKey());
    }

    public function testKeepsOneKeyAcrossTheRetriesOfACall(): void
    {
        $this->transport([], FakeHttpClient::reply([], 503), FakeHttpClient::reply(['data' => 1]))
            ->request('POST', '/v2/invoices', [], []);

        self::assertCount(2, $this->http->requests);
        self::assertSame(
            $this->http->requests[0]['headers']['idempotency-key'],
            $this->http->requests[1]['headers']['idempotency-key']
        );
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function retryableStatuses(): iterable
    {
        foreach ([429, 500, 502, 503, 504] as $status) {
            yield (string) $status => [$status];
        }
    }

    /**
     * @dataProvider retryableStatuses
     */
    public function testRetries(int $status): void
    {
        $result = $this->transport(
            [],
            FakeHttpClient::reply(self::v2Error('x.y'), $status),
            FakeHttpClient::reply(['data' => 'ok'])
        )->request('GET', '/v2/assets');

        self::assertSame(['data' => 'ok'], $result);
        self::assertCount(2, $this->http->requests);
        self::assertCount(1, $this->sleeps);
        self::assertGreaterThanOrEqual(250, $this->sleeps[0]);
        self::assertLessThanOrEqual(500, $this->sleeps[0]);
    }

    public function testWaitsForRetryAfterOnA429(): void
    {
        $this->transport(
            [],
            FakeHttpClient::reply(self::v2Error('rateLimit.exceeded'), 429, ['Retry-After' => '3']),
            FakeHttpClient::reply(['data' => 1])
        )->request('GET', '/v2/assets');

        self::assertSame([3000], $this->sleeps);
    }

    public function testDoesNotWaitOutARetryAfterOverAMinute(): void
    {
        $transport = $this->transport(
            [],
            FakeHttpClient::reply(self::v2Error('rateLimit.exceeded'), 429, ['retry-after' => '61'])
        );
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(429, $error->getStatus());
        self::assertSame([], $this->sleeps);
        self::assertCount(1, $this->http->requests);
    }

    public function testRetriesANetworkFailureAndACutOffBody(): void
    {
        $this->transport(
            [],
            new TransportException('connection reset'),
            new TransportException('cURL error 18: transfer closed with bytes remaining'),
            FakeHttpClient::reply(['data' => 1])
        )->request('POST', '/v2/invoices', [], []);

        self::assertCount(3, $this->http->requests);
        self::assertCount(2, $this->sleeps);
    }

    public function testGivesTheFirstRequestTimeWhileTheApiStillHoldsTheKey(): void
    {
        $this->transport(
            [],
            FakeHttpClient::reply(self::v2Error('idempotency.inProgress'), 409),
            FakeHttpClient::reply(self::v2Error('idempotency.inProgress'), 409),
            FakeHttpClient::reply(['data' => 1])
        )->request('POST', '/v2/invoices', [], []);

        self::assertCount(3, $this->http->requests);
        self::assertSame([1000, 2000], $this->sleeps);
    }

    public function testWaitsAsLongAsAnUnversionedRouteSaysInTheBody(): void
    {
        $this->transport(
            [],
            FakeHttpClient::reply(['code' => 'exceptions.rateLimit.exceeded', 'extension' => ['msBeforeNext' => 4200]], 429),
            FakeHttpClient::reply(['data' => []])
        )->request('GET', '/x402/settlements');

        self::assertSame([4200], $this->sleeps);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function finalStatuses(): iterable
    {
        foreach ([400, 401, 403, 404, 409, 422] as $status) {
            yield (string) $status => [$status];
        }
    }

    /**
     * @dataProvider finalStatuses
     */
    public function testDoesNotRetry(int $status): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(self::v2Error('x.y'), $status));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame($status, $error->getStatus());
        self::assertSame($status, $error->getCode());
        self::assertCount(1, $this->http->requests);
    }

    public function testGivesUpAfterMaxRetriesAndReportsTheAttempts(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(self::v2Error('internal.error'), 503));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(503, $error->getStatus());
        self::assertSame(3, $error->getAttempts());
        self::assertCount(3, $this->http->requests);
    }

    public function testSendsOnceWhenRetriesAreOff(): void
    {
        $transport = $this->transport(['maxRetries' => 0], FakeHttpClient::reply([], 503));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(1, $error->getAttempts());
        self::assertCount(1, $this->http->requests);
    }

    public function testReadsTheApiV2ErrorBody(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(self::v2Error('validation.failed', [
            'fields' => [['field' => 'amount', 'code' => 'isDecimalString', 'message' => 'bad amount']],
        ]), 422));
        $error = $this->catchApi(fn () => $transport->request('POST', '/v2/invoices', [], []));

        self::assertSame(422, $error->getStatus());
        self::assertSame('/v2/invoices', $error->getPath());
        self::assertSame('validation.failed', $error->getErrorCode());
        self::assertSame('validation.failed happened', $error->getMessage());
        self::assertSame([['field' => 'amount', 'code' => 'isDecimalString', 'message' => 'bad amount']], $error->getFields());
        self::assertNull($error->getDetails());
        self::assertSame('https://docs.cryptonly.net/api-reference/errors/#validation.failed', $error->getDocUrl());
        self::assertSame('req_1', $error->getRequestId());
    }

    public function testCarriesTheDetailsOfATakenReference(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(
            self::v2Error('invoice.referenceTaken', ['details' => ['existingId' => 'inv_1']]),
            409
        ));
        $error = $this->catchApi(fn () => $transport->request('POST', '/v2/invoices', [], []));

        self::assertSame('invoice.referenceTaken', $error->getErrorCode());
        self::assertSame(['existingId' => 'inv_1'], $error->getDetails());
    }

    public function testReadsTheErrorBodyOfTheUnversionedX402Routes(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(
            ['code' => 'exceptions.x402.settlementNotFound', 'message' => 'Settlement not found', 'extension' => ['id' => 's_1']],
            404,
            ['x-request-id' => 'req_9']
        ));
        $error = $this->catchApi(fn () => $transport->request('GET', '/x402/settlements/s_1'));

        self::assertSame('x402.settlementNotFound', $error->getErrorCode());
        self::assertSame('Settlement not found', $error->getMessage());
        self::assertSame(['id' => 's_1'], $error->getDetails());
        self::assertSame('req_9', $error->getRequestId());
    }

    public function testJoinsAListOfMessages(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(['message' => ['amount is bad', 'currency is bad']], 400));
        $error = $this->catchApi(fn () => $transport->request('GET', '/x402/settlements'));

        self::assertSame('amount is bad; currency is bad', $error->getMessage());
    }

    public function testKeepsABodyThatIsNotJson(): void
    {
        $transport = $this->transport(['maxRetries' => 0], FakeHttpClient::reply(null, 502, [], '<html>Bad gateway</html>'));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(502, $error->getStatus());
        self::assertNull($error->getErrorCode());
        self::assertSame('<html>Bad gateway</html>', $error->getBody());
        self::assertSame('Request failed with status 502', $error->getMessage());
    }

    public function testReportsAnAnswerThatIsNotFromTheApiWithItsRealStatus(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(null, 200, [], '<html>Sign in</html>'));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(200, $error->getStatus());
        self::assertSame('The response has no "data"', $error->getMessage());
        self::assertSame('<html>Sign in</html>', $error->getBody());
        self::assertCount(1, $this->http->requests);
    }

    public function testRefusesAJsonListAsTheAnswer(): void
    {
        $transport = $this->transport([], FakeHttpClient::reply([1, 2]));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame('The response has no "data"', $error->getMessage());
    }

    public function testKeepsLargeIntegersExact(): void
    {
        $result = $this->transport([], FakeHttpClient::reply(null, 200, [], '{"data":{"amount":123456789012345678901234567890}}'))
            ->request('GET', '/v2/account');

        self::assertSame(['amount' => '123456789012345678901234567890'], $result['data']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function badTimeouts(): iterable
    {
        yield 'infinite' => [\INF];
        yield 'nan' => [\NAN];
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'over an hour' => [3601];
        yield 'a string' => ['10'];
    }

    /**
     * @dataProvider badTimeouts
     * @param mixed $timeout
     */
    public function testRefusesATimeout($timeout): void
    {
        $transport = $this->transport([], FakeHttpClient::reply(['data' => 1]));
        try {
            $transport->request('GET', '/v2/assets', [], null, ['timeout' => $timeout]);
            self::fail('Expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testPassesTheTimeoutOfTheCallToTheHttpClient(): void
    {
        $transport = $this->transport(['timeout' => 4.0], FakeHttpClient::reply(['data' => 1]));
        $transport->request('GET', '/v2/assets');
        $transport->request('GET', '/v2/assets', [], null, ['timeout' => 2]);

        self::assertSame(4.0, $this->http->requests[0]['timeout']);
        self::assertSame(2.0, $this->http->requests[1]['timeout']);
    }

    public function testReportsAFailureWithoutAResponseAsStatus0(): void
    {
        $cause = new TransportException('connection refused');
        $transport = $this->transport(['maxRetries' => 0], $cause);
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(0, $error->getStatus());
        self::assertSame('Request failed before a response arrived', $error->getMessage());
        self::assertSame($cause, $error->getPrevious());
    }

    public function testSaysWhenAnAttemptTimedOut(): void
    {
        $transport = $this->transport(['maxRetries' => 0, 'timeout' => 0.25], new TransportException('cURL error 28', true));
        $error = $this->catchApi(fn () => $transport->request('GET', '/v2/assets'));

        self::assertSame(0, $error->getStatus());
        self::assertSame('Request timed out after 0.25 s', $error->getMessage());
    }

    public function testRefusesAnUnknownOption(): void
    {
        $transport = $this->transport([]);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown request option: signal');
        $transport->request('GET', '/v2/assets', [], null, ['signal' => true]);
    }

    public function testRefusesAPathWithoutALeadingSlash(): void
    {
        $transport = $this->transport([]);
        $this->expectException(InvalidArgumentException::class);
        $transport->request('GET', 'v2/assets');
    }
}
