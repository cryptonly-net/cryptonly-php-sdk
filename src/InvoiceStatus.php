<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Statuses of an invoice. */
final class InvoiceStatus
{
    public const CREATED = 'created';
    public const PROCESSING = 'processing';
    public const PAID = 'paid';
    /** Less than the amount arrived; the customer can pay the rest (`due`) until `expiresAt`. */
    public const PARTIALLY_PAID_WAITING = 'partially_paid_waiting';
    /** Less than the amount arrived and nothing more can. Final. */
    public const PARTIALLY_PAID = 'partially_paid';
    public const OVERPAID = 'overpaid';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';
    /** Final. With `statusReason` `complianceRejected` a compliance review rejected the payment. */
    public const FAILED = 'failed';
    /** A payment is held for a compliance review. Ends in a paid status or `failed`. */
    public const SUSPENDED = 'suspended';

    private function __construct()
    {
    }

    /**
     * Whether the invoice ended with money received: paid in full, in part or in
     * excess. False for `partially_paid_waiting`, which is not final.
     */
    public static function isPaymentSettled(string $status): bool
    {
        return $status === self::PAID || $status === self::PARTIALLY_PAID || $status === self::OVERPAID;
    }

    /**
     * Whether the customer can still pay the invoice on its payment page: nothing
     * arrived yet (`created`) or part did and the rest is awaited
     * (`partially_paid_waiting`), and the invoice has not expired.
     *
     * @param array{status: string, expiresAt: string} $invoice
     * @param int|null $now Unix time to compare with; the current time when null.
     */
    public static function isPayable(array $invoice, ?int $now = null): bool
    {
        if ($invoice['status'] !== self::CREATED && $invoice['status'] !== self::PARTIALLY_PAID_WAITING) {
            return false;
        }
        $expiresAt = \strtotime($invoice['expiresAt']);

        return $expiresAt !== false && $expiresAt > ($now ?? \time());
    }
}
