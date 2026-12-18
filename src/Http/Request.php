<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

use Cryptonly\Sdk\Exception\InvalidArgumentException;

/** One HTTP request to the API, as an HttpClientInterface receives it. */
final class Request
{
    /** @var non-empty-string */
    private string $method;

    /** @var non-empty-string */
    private string $url;

    /** @var array<string, string> */
    private array $headers;

    private ?string $body;

    private float $timeout;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(string $method, string $url, array $headers, ?string $body, float $timeout)
    {
        if ($method === '' || $url === '') {
            throw new InvalidArgumentException('A request needs a method and a URL');
        }
        $this->method = $method;
        $this->url = $url;
        $this->headers = $headers;
        $this->body = $body;
        $this->timeout = $timeout;
    }

    /**
     * `GET` or `POST`.
     *
     * @return non-empty-string
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * @return non-empty-string
     */
    public function getUrl(): string
    {
        return $this->url;
    }

    /**
     * Header names as the SDK writes them, e.g. `Authorization`.
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /** JSON, or null when the request has no body. */
    public function getBody(): ?string
    {
        return $this->body;
    }

    /** Seconds the request may take, the response included. */
    public function getTimeout(): float
    {
        return $this->timeout;
    }
}
