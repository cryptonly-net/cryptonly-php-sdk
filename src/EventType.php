<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Names of the API v2 webhook events, in `$event['event']`. Ignore names you do not handle. */
final class EventType
{
    /** Sent when an invoice is created and each time its status changes. `data`: `previousStatus`, `invoice`. */
    public const INVOICE_STATUS_CHANGED = 'invoice.statusChanged';

    /**
     * `data`: `previousStatus`, `deposit`. `previousStatus` is null in the first event of a payment
     * to a static wallet.
     */
    public const DEPOSIT_STATUS_CHANGED = 'deposit.statusChanged';

    /**
     * Sent each time the status of a static wallet changes, whoever changed it. `data`: `previousStatus`,
     * `statusChangedAt`, `staticWallet` (with its `status` and `creditedUntil` of that moment).
     *
     * Events can arrive late or out of order: save `statusChangedAt` with the status and ignore an event with
     * an older one, or you may show an address that is closed.
     */
    public const STATIC_WALLET_STATUS_CHANGED = 'staticWallet.statusChanged';

    /** `data`: `previousStatus`, `withdrawal`. */
    public const WITHDRAWAL_STATUS_CHANGED = 'withdrawal.statusChanged';

    private function __construct()
    {
    }
}
