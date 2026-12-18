<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Statuses of a withdrawal. */
final class WithdrawalStatus
{
    public const CREATED = 'created';
    public const PROCESSING = 'processing';
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';

    private function __construct()
    {
    }
}
