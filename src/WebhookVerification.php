<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/**
 * What Webhook::verify() found.
 *
 * - `ok` true, `version` 2: an API v2 webhook; `event` is its body.
 * - `ok` true, `version` 1: an API v1 webhook (a resource created through API v1); `envelope` is its body.
 * - `ok` false: `reason` says why.
 *
 * @phpstan-import-type WebhookEvent from Types
 */
final class WebhookVerification
{
    /** No `x-webhook-signature` header. */
    public const MISSING_SIGNATURE = 'missing_signature';

    /** The signature matches none of the keys. */
    public const INVALID_SIGNATURE = 'invalid_signature';

    /** An API v2 webhook signed longer ago than the tolerance allows. */
    public const TIMESTAMP_OUT_OF_TOLERANCE = 'timestamp_out_of_tolerance';

    /** The body is not the JSON object a webhook carries. */
    public const INVALID_JSON = 'invalid_json';

    public bool $ok;

    /** 2 or 1 when `ok`; null otherwise. */
    public ?int $version;

    /**
     * The API v2 event: `id`, `event`, `apiVersion`, `test`, `createdAt` and `data`.
     *
     * @var WebhookEvent|null
     */
    public ?array $event;

    /**
     * The API v1 body: `event`, `data` and `timestamp`. Amounts in it are JSON numbers.
     *
     * @var array<string, mixed>|null
     */
    public ?array $envelope;

    /** One of the reason constants when not `ok`; null otherwise. */
    public ?string $reason;

    /**
     * @param WebhookEvent|null $event
     * @param array<string, mixed>|null $envelope
     */
    private function __construct(bool $ok, ?int $version, ?array $event, ?array $envelope, ?string $reason)
    {
        $this->ok = $ok;
        $this->version = $version;
        $this->event = $event;
        $this->envelope = $envelope;
        $this->reason = $reason;
    }

    /**
     * @internal
     * @param WebhookEvent $event
     */
    public static function v2(array $event): self
    {
        return new self(true, 2, $event, null, null);
    }

    /**
     * @internal
     * @param array<string, mixed> $envelope
     */
    public static function v1(array $envelope): self
    {
        return new self(true, 1, null, $envelope, null);
    }

    /** @internal */
    public static function failed(string $reason): self
    {
        return new self(false, null, null, null, $reason);
    }
}
