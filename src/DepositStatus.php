<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Statuses of a deposit, and of a payment toward an invoice. */
final class DepositStatus
{
    public const CREATED = 'created';
    public const PROCESSING = 'processing';
    public const COMPLETED = 'completed';
    /** Held for a compliance review. Ends in `completed` or `failed`. */
    public const SUSPENDED = 'suspended';
    /** Not credited. Final. */
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';

    private function __construct()
    {
    }
}
