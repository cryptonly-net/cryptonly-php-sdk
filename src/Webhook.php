<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

use Cryptonly\Sdk\Exception\InvalidArgumentException;

/**
 * Verifies Cryptonly webhooks.
 *
 * @phpstan-import-type WebhookEvent from Types
 */
final class Webhook
{
    /** Header with the signature. In `$_SERVER` it is `HTTP_X_WEBHOOK_SIGNATURE`. */
    public const SIGNATURE_HEADER = 'x-webhook-signature';

    /** Header with the event id. In `$_SERVER` it is `HTTP_X_WEBHOOK_ID`. */
    public const ID_HEADER = 'x-webhook-id';

    /** How old the signature of an API v2 webhook may be, in seconds, unless you say otherwise. */
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    private function __construct()
    {
    }

    /**
     * Verifies a Cryptonly webhook of either format and returns its content.
     *
     * Pass the body exactly as it arrived (`file_get_contents('php://input')`,
     * not a re-encoded array), the `x-webhook-signature` header and the signing
     * key of the account. Several keys can be passed, e.g. the old and the new
     * one while you rotate, or the keys of several accounts that share an endpoint.
     *
     * - API v2: the header is `t=<unix time>,v1=<signature>[,v1=<signature>]`,
     *   each signature the hex HMAC-SHA256 of `<t>.<body>`. The result has
     *   `version` 2 and the `event`.
     * - API v1 (resources created through the unversioned API): the header is
     *   the hex HMAC-SHA256 of the body. The result has `version` 1 and the
     *   `envelope`.
     *
     * Answer the webhook with any 2xx once `ok` is true and you have stored the
     * event; `event['id']` is the same on every retry.
     *
     * @param string|list<string> $keys
     * @param array{toleranceSeconds?: int, now?: int|\DateTimeInterface} $options
     *   - `toleranceSeconds`: how old the signature of an API v2 webhook may be. Defaults to 300.
     *     API v1 signatures carry no time and are not checked.
     *   - `now`: the current time, as a Unix timestamp or a date; for tests.
     *
     * @throws InvalidArgumentException Without a signing key or with an invalid tolerance, which are setup mistakes.
     */
    public static function verify(string $rawBody, ?string $signatureHeader, $keys, array $options = []): WebhookVerification
    {
        $secrets = [];
        foreach (\is_array($keys) ? $keys : [$keys] as $key) {
            if (\is_string($key) && $key !== '') {
                $secrets[] = $key;
            }
        }
        if ($secrets === []) {
            throw new InvalidArgumentException('Webhook::verify: a signing key is required');
        }
        $tolerance = self::tolerance($options['toleranceSeconds'] ?? self::DEFAULT_TOLERANCE_SECONDS);

        $header = \trim((string) $signatureHeader);
        if ($header === '') {
            return WebhookVerification::failed(WebhookVerification::MISSING_SIGNATURE);
        }

        if (\strncmp($header, 't=', 2) === 0) {
            return self::verifyV2($rawBody, $header, $secrets, $tolerance, $options);
        }

        $expected = [];
        foreach ($secrets as $secret) {
            $expected[] = \hash_hmac('sha256', $rawBody, $secret);
        }
        if (!self::matchesAny($expected, [$header])) {
            return WebhookVerification::failed(WebhookVerification::INVALID_SIGNATURE);
        }
        $envelope = self::parseObject($rawBody);
        if ($envelope === null || !isset($envelope['event']) || !\is_string($envelope['event'])) {
            return WebhookVerification::failed(WebhookVerification::INVALID_JSON);
        }

        return WebhookVerification::v1($envelope);
    }

    /**
     * @param non-empty-list<string> $secrets
     * @param int|float $tolerance
     * @param array{toleranceSeconds?: int, now?: int|\DateTimeInterface} $options
     */
    private static function verifyV2(string $rawBody, string $header, array $secrets, $tolerance, array $options): WebhookVerification
    {
        $timestamp = null;
        $signatures = [];
        foreach (\explode(',', $header) as $part) {
            $pair = \explode('=', \trim($part), 2);
            if ($pair[0] === 't') {
                $timestamp = $pair[1] ?? null;
            } elseif ($pair[0] === 'v1' && isset($pair[1]) && $pair[1] !== '') {
                $signatures[] = $pair[1];
            }
        }
        if ($timestamp === null || \preg_match('/^\d{1,12}\z/', $timestamp) !== 1 || $signatures === []) {
            return WebhookVerification::failed(WebhookVerification::INVALID_SIGNATURE);
        }

        $expected = [];
        foreach ($secrets as $secret) {
            $expected[] = \hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        }
        if (!self::matchesAny($expected, $signatures)) {
            return WebhookVerification::failed(WebhookVerification::INVALID_SIGNATURE);
        }

        $now = $options['now'] ?? \time();
        if ($now instanceof \DateTimeInterface) {
            $now = $now->getTimestamp();
        }
        if (\abs($now - (int) $timestamp) > $tolerance) {
            return WebhookVerification::failed(WebhookVerification::TIMESTAMP_OUT_OF_TOLERANCE);
        }

        $event = self::parseObject($rawBody);
        if ($event === null || !isset($event['event'], $event['id']) || !\is_string($event['event']) || !\is_string($event['id'])) {
            return WebhookVerification::failed(WebhookVerification::INVALID_JSON);
        }

        /** @var WebhookEvent $event */
        return WebhookVerification::v2($event);
    }

    /**
     * @param mixed $seconds
     * @return int|float
     */
    private static function tolerance($seconds)
    {
        // NAN compares false with everything, which would turn the check off.
        if (!\is_numeric($seconds) || !($seconds >= 0)) {
            throw new InvalidArgumentException('Webhook::verify: toleranceSeconds must be a number of seconds, 0 or more');
        }

        return $seconds + 0;
    }

    /**
     * Compares every candidate with every expected signature in constant time, without an early exit.
     *
     * @param list<string> $expected Lower-case hex.
     * @param list<string> $candidates
     */
    private static function matchesAny(array $expected, array $candidates): bool
    {
        $matched = false;
        foreach ($candidates as $candidate) {
            if (\preg_match('/^[0-9a-fA-F]{64}\z/', $candidate) !== 1) {
                continue;
            }
            $candidate = \strtolower($candidate);
            foreach ($expected as $digest) {
                if (\hash_equals($digest, $candidate)) {
                    $matched = true;
                }
            }
        }

        return $matched;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function parseObject(string $body): ?array
    {
        // Signed bytes need not be valid UTF-8; such a body still decodes once it is made valid.
        $decoded = \json_decode($body, true, 512, \JSON_BIGINT_AS_STRING | \JSON_INVALID_UTF8_SUBSTITUTE);
        if (!\is_array($decoded) || \json_last_error() !== \JSON_ERROR_NONE) {
            return null;
        }
        if ($decoded !== [] && \array_keys($decoded) === \range(0, \count($decoded) - 1)) {
            return null;
        }
        if ($decoded === [] && \trim($body) !== '{}') {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
