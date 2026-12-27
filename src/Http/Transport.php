<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Version;

/**
 * @internal Sends API requests for the resources, retrying what is safe to retry.
 *
 * A GET and a PATCH, which sets fields to given values, are always safe. A
 * POST carries an `Idempotency-Key`, the caller's or a generated one, so the
 * API acts once however many attempts arrive.
 * Retried: network failures and timeouts, 429, 500, 502, 503, 504, and 409
 * `idempotency.inProgress`.
 */
final class Transport
{
    public const SDK_VERSION_HEADER = 'x-cryptonly-php-sdk-version';
    public const PLUGIN_NAME_HEADER = 'x-cryptonly-plugin-name';
    public const PLUGIN_VERSION_HEADER = 'x-cryptonly-plugin-version';

    /** The longest timeout one attempt may have, in seconds. */
    public const MAX_TIMEOUT_SECONDS = 3600;

    private const RETRYABLE_STATUSES = [429, 500, 502, 503, 504];
    /** The API holds a key while the first request with it is still running. */
    private const IN_PROGRESS_CODE = 'idempotency.inProgress';
    /** The wait before asking again while it is; doubles with every attempt. */
    private const IN_PROGRESS_DELAY_MS = 1000;
    private const BASE_DELAY_MS = 500;
    private const MAX_DELAY_MS = 8000;
    /** A `Retry-After` longer than this is not waited out; the error is thrown. */
    private const MAX_RETRY_AFTER_MS = 60000;
    private const MAX_IDEMPOTENCY_KEY_LENGTH = 255;
    private const TOKEN_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._+-]{0,39}\z/';
    /** What a header value can carry: visible ASCII. */
    private const HEADER_VALUE_PATTERN = '/^[\x21-\x7E]+\z/';

    private string $baseUrl;

    private string $apiKey;

    private float $timeout;

    private int $maxRetries;

    private HttpClientInterface $httpClient;

    /** @var array{name: string, version?: string}|null */
    private ?array $appInfo;

    /** @var callable(int): void */
    private $sleep;

    /**
     * @param array{name: string, version?: string}|null $appInfo
     * @param (callable(int): void)|null $sleep Waits the given milliseconds between attempts; replaced in tests.
     */
    public function __construct(
        string $baseUrl,
        string $apiKey,
        float $timeout,
        int $maxRetries,
        HttpClientInterface $httpClient,
        ?array $appInfo = null,
        ?callable $sleep = null
    ) {
        self::assertTimeout($timeout);
        $this->baseUrl = \rtrim($baseUrl, '/');
        $this->apiKey = $apiKey;
        $this->timeout = $timeout;
        $this->maxRetries = \max(0, $maxRetries);
        $this->httpClient = $httpClient;
        $this->appInfo = $appInfo;
        $this->sleep = $sleep ?? static function (int $ms): void {
            if ($ms > 0) {
                \usleep($ms * 1000);
            }
        };
    }

    /**
     * Sends one request and returns the decoded body, which always has `data`.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed>|object|null $body
     * @param array<string, mixed> $options `idempotencyKey`, `timeout` (seconds)
     * @return array<string, mixed>
     *
     * @throws ApiException
     * @throws InvalidArgumentException
     */
    public function request(string $method, string $path, array $query = [], $body = null, array $options = []): array
    {
        return $this->send($method, $path, $query, $body, $options)['body'];
    }

    /**
     * Sends a POST that is safe to repeat as it is, so it takes and carries no `Idempotency-Key`.
     *
     * @param array<string, mixed>|object|null $body
     * @param array<string, mixed> $options `timeout` (seconds)
     * @return array{status: int, body: array<string, mixed>}
     *
     * @throws ApiException
     * @throws InvalidArgumentException
     */
    public function postRepeatable(string $path, $body, array $options = []): array
    {
        if (\array_key_exists('idempotencyKey', $options)) {
            throw new InvalidArgumentException('This call takes no idempotencyKey: it is safe to repeat without one');
        }

        return $this->send('POST', $path, [], $body, $options, false);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|object|null $body
     * @param array<string, mixed> $options
     * @return array{status: int, body: array<string, mixed>}
     */
    private function send(
        string $method,
        string $path,
        array $query,
        $body,
        array $options,
        bool $withIdempotencyKey = true
    ): array {
        if (\strncmp($path, '/', 1) !== 0) {
            throw new InvalidArgumentException('path must start with "/": ' . $path);
        }
        $unknown = \array_diff(\array_keys($options), ['idempotencyKey', 'timeout']);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown request option: ' . \implode(', ', $unknown));
        }

        $url = $this->baseUrl . $path . self::queryString($query);
        $idempotencyKey = null;
        if ($method === 'POST' && $withIdempotencyKey) {
            $idempotencyKey = $options['idempotencyKey'] ?? 'sdk-' . self::uuid4();
            self::assertIdempotencyKey($idempotencyKey);
        }
        $timeout = $options['timeout'] ?? $this->timeout;
        self::assertTimeout($timeout);
        $timeout = (float) $timeout;
        $headers = $this->headers($body !== null, $idempotencyKey);
        $encoded = $body === null ? null : self::encode($body);
        $maxAttempts = $this->maxRetries + 1;

        for ($attempt = 1; ; $attempt++) {
            try {
                $response = $this->httpClient->send(new Request($method, $url, $headers, $encoded, $timeout));
            } catch (TransportException $e) {
                if ($attempt < $maxAttempts) {
                    $this->wait(self::backoffMs($attempt));
                    continue;
                }

                throw $this->failure(
                    $e->isTimeout()
                        ? 'Request timed out after ' . self::seconds($timeout) . ' s'
                        : 'Request failed before a response arrived',
                    $path,
                    $idempotencyKey,
                    ['status' => 0, 'attempts' => $attempt, 'previous' => $e]
                );
            }

            $payload = self::parseBody($response->getBody());
            $status = $response->getStatus();
            $requestId = $response->getHeader('x-request-id');

            if ($status >= 200 && $status < 300) {
                if (!self::isRecord($payload) || !\array_key_exists('data', $payload)) {
                    // Not an answer of the API: a proxy page, or a base URL of something else.
                    throw $this->failure('The response has no "data"', $path, $idempotencyKey, [
                        'status' => $status,
                        'requestId' => $requestId,
                        'body' => $payload,
                        'attempts' => $attempt,
                    ]);
                }

                return ['status' => $status, 'body' => $payload];
            }

            $parsed = self::parseErrorBody($payload);
            $inProgress = $status === 409 && $parsed['code'] === self::IN_PROGRESS_CODE;
            if (($inProgress || \in_array($status, self::RETRYABLE_STATUSES, true)) && $attempt < $maxAttempts) {
                $wait = $inProgress
                    ? self::IN_PROGRESS_DELAY_MS * 2 ** ($attempt - 1)
                    : (self::retryAfterMs($response) ?? self::msBeforeNext($parsed['details']) ?? self::backoffMs($attempt));
                if ($wait <= self::MAX_RETRY_AFTER_MS) {
                    $this->wait($wait);
                    continue;
                }
            }

            throw $this->failure($parsed['message'] ?? 'Request failed with status ' . $status, $path, $idempotencyKey, [
                'status' => $status,
                'code' => $parsed['code'],
                'fields' => $parsed['fields'],
                'details' => $parsed['details'],
                'docUrl' => $parsed['docUrl'],
                'requestId' => $parsed['requestId'] ?? $requestId,
                'body' => $payload,
                'attempts' => $attempt,
            ]);
        }
    }

    /**
     * The key as it goes into the header; a pasted key often ends with a newline.
     *
     * @param mixed $apiKey
     */
    public static function normalizeApiKey($apiKey): string
    {
        $key = \is_string($apiKey) ? \trim($apiKey) : '';
        if ($key === '') {
            throw new InvalidArgumentException('Cryptonly: apiKey is required');
        }
        if (\preg_match(self::HEADER_VALUE_PATTERN, $key) !== 1) {
            throw new InvalidArgumentException('Cryptonly: apiKey contains a space or a character no API key has');
        }

        return $key;
    }

    /**
     * @param mixed $timeout Seconds.
     */
    public static function assertTimeout($timeout): void
    {
        if (
            !(\is_int($timeout) || \is_float($timeout))
            || !\is_finite((float) $timeout)
            || $timeout <= 0
            || $timeout > self::MAX_TIMEOUT_SECONDS
        ) {
            throw new InvalidArgumentException(
                'timeout must be a number of seconds above 0 and up to ' . self::MAX_TIMEOUT_SECONDS
            );
        }
    }

    /**
     * Checked once, when the client is created.
     *
     * @param mixed $appInfo
     * @return array{name: string, version?: string}|null
     */
    public static function normalizeAppInfo($appInfo): ?array
    {
        if ($appInfo === null) {
            return null;
        }
        $message = 'must be 1 to 40 characters: letters, digits, ".", "_", "+" or "-"';
        if (!\is_array($appInfo) || !isset($appInfo['name']) || !self::isToken($appInfo['name'])) {
            throw new InvalidArgumentException('appInfo.name ' . $message);
        }
        if (\array_diff(\array_keys($appInfo), ['name', 'version']) !== []) {
            throw new InvalidArgumentException('appInfo takes only "name" and "version"');
        }
        $normalized = ['name' => $appInfo['name']];
        if (isset($appInfo['version'])) {
            if (!self::isToken($appInfo['version'])) {
                throw new InvalidArgumentException('appInfo.version ' . $message);
            }
            $normalized['version'] = $appInfo['version'];
        }

        return $normalized;
    }

    /**
     * @param mixed $value
     * @phpstan-assert-if-true string $value
     */
    private static function isToken($value): bool
    {
        return \is_string($value) && \preg_match(self::TOKEN_PATTERN, $value) === 1;
    }

    /**
     * @param mixed $key
     */
    private static function assertIdempotencyKey($key): void
    {
        if (
            !\is_string($key)
            || \strlen($key) > self::MAX_IDEMPOTENCY_KEY_LENGTH
            || \preg_match(self::HEADER_VALUE_PATTERN, $key) !== 1
        ) {
            throw new InvalidArgumentException(
                'idempotencyKey must be 1 to ' . self::MAX_IDEMPOTENCY_KEY_LENGTH
                . ' visible ASCII characters without spaces'
            );
        }
    }

    /** `cryptonly-php-sdk/1.0.0 PHP/8.3.14 whmcs/2.0.0` */
    private function userAgent(): string
    {
        $agent = 'cryptonly-php-sdk/' . Version::VERSION
            . ' PHP/' . \PHP_MAJOR_VERSION . '.' . \PHP_MINOR_VERSION . '.' . \PHP_RELEASE_VERSION;
        if ($this->appInfo === null) {
            return $agent;
        }

        return $agent . ' ' . $this->appInfo['name']
            . (isset($this->appInfo['version']) ? '/' . $this->appInfo['version'] : '');
    }

    /**
     * @return array<string, string>
     */
    private function headers(bool $hasBody, ?string $idempotencyKey): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent(),
            self::SDK_VERSION_HEADER => Version::VERSION,
        ];
        if ($this->appInfo !== null) {
            $headers[self::PLUGIN_NAME_HEADER] = $this->appInfo['name'];
            if (isset($this->appInfo['version'])) {
                $headers[self::PLUGIN_VERSION_HEADER] = $this->appInfo['version'];
            }
        }
        if ($hasBody) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($idempotencyKey !== null) {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        return $headers;
    }

    /**
     * @param array<string, mixed> $init
     */
    private function failure(string $message, string $path, ?string $idempotencyKey, array $init): ApiException
    {
        /** @var array{status: int, path: string, code?: string|null, fields?: list<array{field: string, code: string, message: string}>|null, details?: array<string, mixed>|null, docUrl?: string|null, requestId?: string|null, body?: mixed, attempts?: int, idempotencyKey?: string|null, previous?: \Throwable|null} $full */
        $full = $init + ['path' => $path, 'idempotencyKey' => $idempotencyKey];

        return new ApiException($message, $full);
    }

    private function wait(int $ms): void
    {
        ($this->sleep)($ms);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function queryString(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            if ($value === null) {
                continue;
            }
            if (\is_bool($value)) {
                $value = $value ? 'true' : 'false';
            } elseif (\is_int($value) || \is_float($value) || \is_string($value)) {
                $value = (string) $value;
            } else {
                throw new InvalidArgumentException('Query parameter ' . $name . ' must be a string, a number or a boolean');
            }
            $pairs[] = \urlencode((string) $name) . '=' . \urlencode($value);
        }

        return $pairs === [] ? '' : '?' . \implode('&', $pairs);
    }

    /**
     * @param array<string, mixed>|object $body
     */
    private static function encode($body): string
    {
        try {
            return \json_encode(
                $body,
                \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            throw new InvalidArgumentException('The request body cannot be sent as JSON: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @return mixed The decoded JSON, the text when it is not JSON, or null when there is none.
     */
    private static function parseBody(string $text)
    {
        if ($text === '') {
            return null;
        }
        $decoded = \json_decode($text, true, 512, \JSON_BIGINT_AS_STRING);

        return \json_last_error() === \JSON_ERROR_NONE ? $decoded : $text;
    }

    /**
     * @param mixed $value
     * @phpstan-assert-if-true array<string, mixed> $value
     */
    private static function isRecord($value): bool
    {
        return \is_array($value) && ($value === [] || \array_keys($value) !== \range(0, \count($value) - 1));
    }

    /**
     * Reads an error body. API v2 answers `{error: {code, message, fields,
     * details, docUrl, requestId}}`; the unversioned x402 routes answer
     * `{code, message, extension}` with the code prefixed `exceptions.`.
     *
     * @param mixed $body
     * @return array{code: string|null, message: string|null, fields: list<array{field: string, code: string, message: string}>|null, details: array<string, mixed>|null, docUrl: string|null, requestId: string|null}
     */
    private static function parseErrorBody($body): array
    {
        $parsed = ['code' => null, 'message' => null, 'fields' => null, 'details' => null, 'docUrl' => null, 'requestId' => null];
        if (!self::isRecord($body)) {
            return $parsed;
        }
        $error = $body['error'] ?? null;
        if (self::isRecord($error)) {
            /** @var list<array{field: string, code: string, message: string}>|null $fields */
            $fields = isset($error['fields']) && \is_array($error['fields']) ? \array_values($error['fields']) : null;

            return [
                'code' => self::stringOrNull($error['code'] ?? null),
                'message' => self::stringOrNull($error['message'] ?? null),
                'fields' => $fields,
                'details' => isset($error['details']) && self::isRecord($error['details']) ? $error['details'] : null,
                'docUrl' => self::stringOrNull($error['docUrl'] ?? null),
                'requestId' => self::stringOrNull($error['requestId'] ?? null),
            ];
        }

        $message = $body['message'] ?? null;
        if (\is_array($message)) {
            $message = \implode('; ', \array_filter($message, 'is_string'));
        }
        $code = self::stringOrNull($body['code'] ?? null);
        $parsed['code'] = $code === null ? null : (string) \preg_replace('/^exceptions\./', '', $code);
        $parsed['message'] = self::stringOrNull($message);
        $parsed['details'] = isset($body['extension']) && self::isRecord($body['extension']) ? $body['extension'] : null;

        return $parsed;
    }

    /**
     * @param mixed $value
     */
    private static function stringOrNull($value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    private static function retryAfterMs(Response $response): ?int
    {
        $header = $response->getHeader('retry-after');
        if ($header === null || \trim($header) === '') {
            return null;
        }
        $header = \trim($header);
        if (\is_numeric($header)) {
            return (float) $header >= 0 ? (int) \round((float) $header * 1000) : null;
        }
        $at = \strtotime($header);

        return $at === false ? null : \max(0, ($at - \time()) * 1000);
    }

    /**
     * The unversioned x402 routes name the wait in the body instead of a header.
     *
     * @param array<string, mixed>|null $details
     */
    private static function msBeforeNext(?array $details): ?int
    {
        $ms = $details['msBeforeNext'] ?? null;

        return (\is_int($ms) || \is_float($ms)) && \is_finite((float) $ms) && $ms >= 0 ? (int) \round($ms) : null;
    }

    private static function backoffMs(int $attempt): int
    {
        $ceiling = \min(self::MAX_DELAY_MS, self::BASE_DELAY_MS * 2 ** ($attempt - 1));
        $half = \intdiv($ceiling, 2);

        // Full jitter keeps clients that failed together from retrying together.
        return $half + \random_int(0, $half);
    }

    private static function uuid4(): string
    {
        $bytes = \random_bytes(16);
        $bytes[6] = \chr((\ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = \chr((\ord($bytes[8]) & 0x3f) | 0x80);
        $hex = \bin2hex($bytes);

        return \substr($hex, 0, 8) . '-' . \substr($hex, 8, 4) . '-' . \substr($hex, 12, 4) . '-'
            . \substr($hex, 16, 4) . '-' . \substr($hex, 20, 12);
    }

    private static function seconds(float $seconds): string
    {
        return \rtrim(\rtrim(\sprintf('%.3F', $seconds), '0'), '.');
    }
}
