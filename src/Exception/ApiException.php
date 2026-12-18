<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Exception;

/**
 * A request the API refused, or that never got an answer.
 *
 * Branch on getErrorCode() (`invoice.referenceTaken`, `validation.failed`,
 * `rateLimit.exceeded`, …), not on the message, whose wording can change.
 * getStatus() is 0 when no response arrived: a timeout or a network failure,
 * with the reason in getPrevious().
 *
 * A POST that failed this way may still have been carried out. Send the same
 * call again with `['idempotencyKey' => $e->getIdempotencyKey()]`: the API
 * acts once and returns the first answer.
 *
 * getCode() returns the HTTP status too, as an int.
 */
class ApiException extends \RuntimeException implements CryptonlyException
{
    private int $status;

    private string $path;

    private ?string $errorCode;

    /** @var list<array{field: string, code: string, message: string}>|null */
    private ?array $fields;

    /** @var array<string, mixed>|null */
    private ?array $details;

    private ?string $docUrl;

    private ?string $requestId;

    /** @var mixed */
    private $body;

    private int $attempts;

    private ?string $idempotencyKey;

    /**
     * @param array{
     *     status: int,
     *     path: string,
     *     code?: string|null,
     *     fields?: list<array{field: string, code: string, message: string}>|null,
     *     details?: array<string, mixed>|null,
     *     docUrl?: string|null,
     *     requestId?: string|null,
     *     body?: mixed,
     *     attempts?: int,
     *     idempotencyKey?: string|null,
     *     previous?: \Throwable|null
     * } $init
     */
    public function __construct(string $message, array $init)
    {
        parent::__construct($message, $init['status'], $init['previous'] ?? null);
        $this->status = $init['status'];
        $this->path = $init['path'];
        $this->errorCode = $init['code'] ?? null;
        $this->fields = $init['fields'] ?? null;
        $this->details = $init['details'] ?? null;
        $this->docUrl = $init['docUrl'] ?? null;
        $this->requestId = $init['requestId'] ?? null;
        $this->body = $init['body'] ?? null;
        $this->attempts = $init['attempts'] ?? 1;
        $this->idempotencyKey = $init['idempotencyKey'] ?? null;
    }

    /** HTTP status, or 0 when no response arrived. */
    public function getStatus(): int
    {
        return $this->status;
    }

    /** Request path, e.g. `/v2/invoices`. */
    public function getPath(): string
    {
        return $this->path;
    }

    /** Stable machine-readable code, e.g. `invoice.referenceTaken`; null when the body carried none. */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * The fields that failed validation; null for other errors.
     *
     * @return list<array{field: string, code: string, message: string}>|null
     */
    public function getFields(): ?array
    {
        return $this->fields;
    }

    /**
     * Data for handling the error, e.g. `existingId` for a taken reference.
     *
     * @return array<string, mixed>|null
     */
    public function getDetails(): ?array
    {
        return $this->details;
    }

    /** Where the error is documented. */
    public function getDocUrl(): ?string
    {
        return $this->docUrl;
    }

    /** Id of the request, for support. */
    public function getRequestId(): ?string
    {
        return $this->requestId;
    }

    /**
     * The parsed response body, or its text when it was not JSON.
     *
     * @return mixed
     */
    public function getBody()
    {
        return $this->body;
    }

    /** How many attempts were made, retries included. */
    public function getAttempts(): int
    {
        return $this->attempts;
    }

    /** The `Idempotency-Key` a POST carried, yours or the generated one. */
    public function getIdempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }
}
