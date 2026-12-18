<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

/** One HTTP response, as an HttpClientInterface returns it. */
final class Response
{
    private int $status;

    /** @var array<string, string> */
    private array $headers = [];

    private string $body;

    /**
     * @param array<string, string> $headers Header names in any case; a repeated header joined with ", ".
     */
    public function __construct(int $status, array $headers, string $body)
    {
        $this->status = $status;
        foreach ($headers as $name => $value) {
            $this->headers[\strtolower((string) $name)] = $value;
        }
        $this->body = $body;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /** The value of a header, whatever the case of its name; null when it is missing. */
    public function getHeader(string $name): ?string
    {
        return $this->headers[\strtolower($name)] ?? null;
    }

    /**
     * Header names in lower case.
     *
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBody(): string
    {
        return $this->body;
    }
}
