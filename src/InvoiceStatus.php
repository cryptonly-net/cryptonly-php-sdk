<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Statuses of an invoice. */
final class InvoiceStatus
{
    public const CREATED = 'created';
    public const PROCESSING = 'processing';
    public const PAID = 'paid';
    public const PARTIALLY_PAID = 'partially_paid';
    public const OVERPAID = 'overpaid';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';
    public const FAILED = 'failed';
    public const SUSPENDED = 'suspended';

    private function __construct()
    {
    }

    /** Whether money arrived for the invoice: paid in full, in part or in excess. */
    public static function isPaymentSettled(string $status): bool
    {
        return $status === self::PAID || $status === self::PARTIALLY_PAID || $status === self::OVERPAID;
    }
}
