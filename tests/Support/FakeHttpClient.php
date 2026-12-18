<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests\Support;

use Cryptonly\Sdk\Http\HttpClientInterface;
use Cryptonly\Sdk\Http\Request;
use Cryptonly\Sdk\Http\Response;

/** An HTTP client that answers from a queue and records what it was sent. */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<array{url: string, method: string, headers: array<string, string>, body: mixed, rawBody: string|null, timeout: float}> */
    public array $requests = [];

    /** @var list<Response|\Throwable|callable(Request): Response> */
    private array $queue;

    /**
     * @param Response|\Throwable|callable(Request): Response ...$replies
     */
    public function __construct(...$replies)
    {
        $this->queue = $replies;
    }

    /**
     * @param mixed $body Encoded as JSON unless $text is given.
     * @param array<string, string> $headers
     */
    public static function reply($body = null, int $status = 200, array $headers = [], ?string $text = null): Response
    {
        if ($text === null) {
            $text = $body === null ? '' : (string) \json_encode($body, \JSON_UNESCAPED_SLASHES);
        }

        return new Response($status, $headers, $text);
    }

    /**
     * @param list<mixed> $data
     */
    public static function page(array $data, ?string $nextCursor = null): Response
    {
        return self::reply(['data' => $data, 'pagination' => ['nextCursor' => $nextCursor, 'hasMore' => $nextCursor !== null]]);
    }

    public function send(Request $request): Response
    {
        $headers = [];
        foreach ($request->getHeaders() as $name => $value) {
            $headers[\strtolower($name)] = $value;
        }
        $raw = $request->getBody();
        $this->requests[] = [
            'url' => $request->getUrl(),
            'method' => $request->getMethod(),
            'headers' => $headers,
            'body' => $raw === null ? null : \json_decode($raw, true),
            'rawBody' => $raw,
            'timeout' => $request->getTimeout(),
        ];

        // The last reply repeats, so a test can queue one answer for many calls.
        $reply = \count($this->queue) > 1 ? \array_shift($this->queue) : ($this->queue[0] ?? self::reply(['data' => []]));
        if ($reply instanceof \Throwable) {
            throw $reply;
        }
        if ($reply instanceof Response) {
            return $reply;
        }

        return $reply($request);
    }

    /**
     * @return array{url: string, method: string, headers: array<string, string>, body: mixed, rawBody: string|null, timeout: float}
     */
    public function last(): array
    {
        return $this->requests[\count($this->requests) - 1];
    }
}
