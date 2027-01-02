<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Statuses of a withdrawal. */
final class WithdrawalStatus
{
    public const CREATED = 'created';
    /** Held for a compliance review before it is sent. Ends in `processing` or `failed`. */
    public const SUSPENDED = 'suspended';
    public const PROCESSING = 'processing';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    private function __construct()
    {
    }
}
