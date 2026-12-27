<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

/** Statuses of a static wallet. Show its address only while it is active. */
final class StaticWalletStatus
{
    /** Payments are credited. */
    public const ACTIVE = 'active';

    /** Payments are on hold. Stop showing the address until it is active again. */
    public const FROZEN = 'frozen';

    /** You turned it off. Payments are credited until `creditedUntil`. */
    public const DISABLED = 'disabled';

    /** Permanently closed. Create the wallet again to get a new address. */
    public const BLOCKED = 'blocked';

    private function __construct()
    {
    }
}
