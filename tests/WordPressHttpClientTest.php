<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\CryptonlyClient;
use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Http\Request;
use Cryptonly\Sdk\Http\TransportException;
use Cryptonly\Sdk\Http\WordPressHttpClient;
use PHPUnit\Framework\TestCase;

/**
 * Each test runs in its own process: the WordPress stand-in defines global functions that would
 * make every later client pick WordPressHttpClient.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class WordPressHttpClientTest extends TestCase
{
    /**
     * @param list<mixed> $answers
     */
    private static function wordpress(array $answers): void
    {
        $GLOBALS['cryptonly_wp_answers'] = $answers;
        $GLOBALS['cryptonly_wp_calls'] = [];
    }

    /**
     * @param array<string, mixed> $headers
     * @return array<string, mixed>
     */
    private static function answer(int $code, string $body, $headers = []): array
    {
        return ['response' => ['code' => $code], 'headers' => $headers, 'body' => $body];
    }

    protected function setUp(): void
    {
        if ($this->getName() !== 'testNeedsWordPress') {
            require_once __DIR__ . '/Support/wordpress.php';
        }
    }

    public function testNeedsWordPress(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WordPressHttpClient();
    }

    public function testSendsTheRequestThroughTheWordPressHttpApi(): void
    {
        self::wordpress([self::answer(201, '{"data":{"id":"inv_1"}}', ['x-request-id' => 'req_1', 'Set-Cookie' => ['a=1', 'b=2']])]);
        $response = (new WordPressHttpClient())->send(new Request(
            'POST',
            'https://api.example/v2/invoices',
            ['Authorization' => 'Bearer k'],
            '{"amount":"1.00"}',
            7.5
        ));

        self::assertSame(201, $response->getStatus());
        self::assertSame('req_1', $response->getHeader('X-Request-Id'));
        self::assertSame('a=1, b=2', $response->getHeader('set-cookie'));
        self::assertSame('{"data":{"id":"inv_1"}}', $response->getBody());
        self::assertSame([[
            'url' => 'https://api.example/v2/invoices',
            'args' => [
                'method' => 'POST',
                'headers' => ['Authorization' => 'Bearer k'],
                'timeout' => 7.5,
                'redirection' => 0,
                'httpversion' => '1.1',
                'blocking' => true,
                'body' => '{"amount":"1.00"}',
            ],
        ]], $GLOBALS['cryptonly_wp_calls']);
    }

    public function testReadsHeadersFromAnIterableDictionary(): void
    {
        self::wordpress([self::answer(200, '{"data":1}', new \ArrayIterator(['Retry-After' => '2']))]);
        $response = (new WordPressHttpClient())->send(new Request('GET', 'https://api.example/v2/account', [], null, 5.0));

        self::assertSame('2', $response->getHeader('retry-after'));
        self::assertArrayNotHasKey('body', $GLOBALS['cryptonly_wp_calls'][0]['args']);
    }

    public function testSendsAnEmptyBodyWithAPost(): void
    {
        self::wordpress([self::answer(200, '{"data":1}')]);
        (new WordPressHttpClient())->send(new Request('POST', 'https://api.example/v2/invoices/inv_1/cancel', [], null, 5.0));

        self::assertSame('', $GLOBALS['cryptonly_wp_calls'][0]['args']['body']);
    }

    public function testTurnsAWordPressErrorIntoATransportException(): void
    {
        self::wordpress([new \WP_Error('http_request_failed', 'cURL error 28: Operation timed out after 5001 milliseconds')]);
        try {
            (new WordPressHttpClient())->send(new Request('GET', 'https://api.example/v2/account', [], null, 5.0));
            self::fail('Expected a TransportException');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
            self::assertStringContainsString('Operation timed out', $e->getMessage());
        }

        self::wordpress([new \WP_Error('http_request_failed', 'cURL error 6: Could not resolve host')]);
        try {
            (new WordPressHttpClient())->send(new Request('GET', 'https://api.example/v2/account', [], null, 5.0));
            self::fail('Expected a TransportException');
        } catch (TransportException $e) {
            self::assertFalse($e->isTimeout());
        }
    }

    public function testTheClientUsesWordPressWhenItIsLoaded(): void
    {
        self::wordpress([
            new \WP_Error('http_request_failed', 'cURL error 7: Failed to connect'),
            self::answer(200, '{"data":{"id":"acc_1"}}'),
        ]);
        $client = new CryptonlyClient(['apiKey' => 'k']);

        try {
            self::assertSame(['id' => 'acc_1'], $client->account->get());
        } catch (ApiException $e) {
            self::fail($e->getMessage());
        }
        self::assertCount(2, $GLOBALS['cryptonly_wp_calls']);
        self::assertSame('https://api-merchant.cryptonly.net/v2/account', $GLOBALS['cryptonly_wp_calls'][1]['url']);
    }
}
