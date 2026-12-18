<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Http;

use Cryptonly\Sdk\Exception\CryptonlyException;

/**
 * No complete response arrived. Thrown by an HttpClientInterface; the SDK
 * retries the request and, when it gives up, throws an ApiException with
 * status 0 that carries this one as its previous exception.
 */
class TransportException extends \RuntimeException implements CryptonlyException
{
    private bool $timeout;

    public function __construct(string $message, bool $timeout = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->timeout = $timeout;
    }

    /** Whether the request ran out of time. */
    public function isTimeout(): bool
    {
        return $this->timeout;
    }
}
