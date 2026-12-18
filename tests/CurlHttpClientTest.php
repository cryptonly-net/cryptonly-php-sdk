<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\CryptonlyClient;
use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\Http\CurlHttpClient;
use Cryptonly\Sdk\Http\Request;
use Cryptonly\Sdk\Http\TransportException;
use PHPUnit\Framework\TestCase;

/** Real requests to the PHP built-in server (tests/Fixtures/server.php). */
final class CurlHttpClientTest extends TestCase
{
    /** @var resource|null */
    private static $server;

    private static string $base;

    public static function setUpBeforeClass(): void
    {
        $socket = \stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $port = (int) \substr((string) \strrchr((string) \stream_socket_get_name($socket, false), ':'), 1);
        \fclose($socket);

        self::$base = 'http://127.0.0.1:' . $port;
        $command = [\PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/Fixtures/server.php'];
        $process = \proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($process);
        self::$server = $process;

        for ($i = 0; $i < 100; $i++) {
            $probe = @\fsockopen('127.0.0.1', $port);
            if ($probe !== false) {
                \fclose($probe);

                return;
            }
            \usleep(50000);
        }
        self::fail('The built-in server did not start');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            \proc_terminate(self::$server);
            \proc_close(self::$server);
            self::$server = null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function echoed(string $body): array
    {
        $decoded = \json_decode($body, true);
        self::assertIsArray($decoded);

        return $decoded['data'];
    }

    public function testSendsTheMethodHeadersAndBody(): void
    {
        $response = (new CurlHttpClient())->send(new Request(
            'POST',
            self::$base . '/echo?a=1',
            ['Authorization' => 'Bearer k', 'Content-Type' => 'application/json', 'Idempotency-Key' => 'key-1'],
            '{"amount":"1.00"}',
            5.0
        ));

        self::assertSame(200, $response->getStatus());
        self::assertSame('req_echo', $response->getHeader('X-Request-ID'));
        self::assertSame('a=1, b=2', $response->getHeader('set-cookie'));
        $echo = self::echoed($response->getBody());
        self::assertSame('POST', $echo['method']);
        self::assertSame('/echo?a=1', $echo['uri']);
        self::assertSame('{"amount":"1.00"}', $echo['body']);
        self::assertSame('Bearer k', $echo['headers']['authorization']);
        self::assertSame('key-1', $echo['headers']['idempotency-key']);
        self::assertSame('application/json', $echo['headers']['content-type']);
        self::assertArrayNotHasKey('expect', $echo['headers']);
    }

    public function testSendsAPostWithoutABodyWithAZeroLength(): void
    {
        $response = (new CurlHttpClient())->send(new Request('POST', self::$base . '/echo', [], null, 5.0));
        $echo = self::echoed($response->getBody());

        self::assertSame('POST', $echo['method']);
        self::assertSame('', $echo['body']);
        self::assertSame('0', $echo['headers']['content-length']);
    }

    public function testReturnsAnErrorStatusAsAResponse(): void
    {
        $response = (new CurlHttpClient())->send(new Request('GET', self::$base . '/status/422', [], null, 5.0));

        self::assertSame(422, $response->getStatus());
        self::assertStringContainsString('test.status', $response->getBody());
    }

    public function testDoesNotFollowARedirect(): void
    {
        $response = (new CurlHttpClient())->send(new Request('GET', self::$base . '/redirect', [], null, 5.0));

        self::assertSame(302, $response->getStatus());
        self::assertSame('/echo', $response->getHeader('location'));
    }

    public function testReturnsAnEmptyBody(): void
    {
        $response = (new CurlHttpClient())->send(new Request('GET', self::$base . '/empty', [], null, 5.0));

        self::assertSame(204, $response->getStatus());
        self::assertSame('', $response->getBody());
    }

    public function testTimesOut(): void
    {
        try {
            (new CurlHttpClient())->send(new Request('GET', self::$base . '/slow', [], null, 0.3));
            self::fail('Expected a TransportException');
        } catch (TransportException $e) {
            self::assertTrue($e->isTimeout());
        }
    }

    public function testReportsARefusedConnection(): void
    {
        $socket = \stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($socket);
        $address = (string) \stream_socket_get_name($socket, false);
        \fclose($socket);

        try {
            (new CurlHttpClient())->send(new Request('GET', 'http://' . $address . '/', [], null, 2.0));
            self::fail('Expected a TransportException');
        } catch (TransportException $e) {
            self::assertFalse($e->isTimeout());
            self::assertStringStartsWith('cURL error 7', $e->getMessage());
        }
    }

    public function testRefusesAnotherProtocol(): void
    {
        $this->expectException(TransportException::class);
        (new CurlHttpClient())->send(new Request('GET', 'file:///etc/passwd', [], null, 2.0));
    }

    public function testTheClientRetriesOverCurlAndThenReports(): void
    {
        try {
            (new CryptonlyClient(['apiKey' => 'k', 'baseUrl' => self::$base . '/status/503', 'maxRetries' => 1]))->account->get();
            self::fail('Expected an ApiException');
        } catch (ApiException $e) {
            self::assertSame(503, $e->getStatus());
            self::assertSame(2, $e->getAttempts());
        }
    }

    public function testTheClientReadsAnAnswerOverCurl(): void
    {
        $client = new CryptonlyClient(['apiKey' => 'k_live', 'baseUrl' => self::$base . '/echo', 'appInfo' => ['name' => 'test']]);
        $data = $client->deposits->create(['asset' => 'USDT', 'network' => 'tron'], ['idempotencyKey' => 'topup-1']);

        self::assertSame('POST', $data['method']);
        self::assertSame('/echo/v2/deposits', $data['uri']);
        self::assertSame('{"asset":"USDT","network":"tron"}', $data['body']);
        self::assertSame('Bearer k_live', $data['headers']['authorization']);
        self::assertSame('topup-1', $data['headers']['idempotency-key']);
        self::assertSame('test', $data['headers']['x-cryptonly-plugin-name']);
    }
}
