<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Names of the API v2 webhook events, in `$event['event']`. Ignore names you do not handle. */
final class EventType
{
    /** Sent when an invoice is created and each time its status changes. `data`: `previousStatus`, `invoice`. */
    public const INVOICE_STATUS_CHANGED = 'invoice.statusChanged';

    /** `data`: `previousStatus`, `deposit`. */
    public const DEPOSIT_STATUS_CHANGED = 'deposit.statusChanged';

    /** `data`: `previousStatus`, `withdrawal`. */
    public const WITHDRAWAL_STATUS_CHANGED = 'withdrawal.statusChanged';

    private function __construct()
    {
    }
}
