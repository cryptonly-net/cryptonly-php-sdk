<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\InvoiceStatus;
use PHPUnit\Framework\TestCase;

final class InvoiceStatusTest extends TestCase
{
    /** 2026-12-18T10:00:00Z */
    private const NOW = 1797588000;
    private const LATER = '2026-12-18T11:00:00.000Z';
    private const EARLIER = '2026-12-18T09:00:00.000Z';

    public function testPayableBeforeTheFirstPaymentAndWhileTheRestIsAwaited(): void
    {
        self::assertTrue(InvoiceStatus::isPayable(['status' => InvoiceStatus::CREATED, 'expiresAt' => self::LATER], self::NOW));
        self::assertTrue(InvoiceStatus::isPayable(['status' => InvoiceStatus::PARTIALLY_PAID_WAITING, 'expiresAt' => self::LATER], self::NOW));
    }

    public function testNotPayableOnceExpired(): void
    {
        self::assertFalse(InvoiceStatus::isPayable(['status' => InvoiceStatus::PARTIALLY_PAID_WAITING, 'expiresAt' => self::EARLIER], self::NOW));
        self::assertFalse(InvoiceStatus::isPayable(['status' => InvoiceStatus::CREATED, 'expiresAt' => 'not a date'], self::NOW));
    }

    public function testNotPayableInAnyOtherStatus(): void
    {
        foreach ([
            InvoiceStatus::PROCESSING,
            InvoiceStatus::PAID,
            InvoiceStatus::PARTIALLY_PAID,
            InvoiceStatus::OVERPAID,
            InvoiceStatus::EXPIRED,
            InvoiceStatus::CANCELLED,
            InvoiceStatus::FAILED,
            InvoiceStatus::SUSPENDED,
        ] as $status) {
            self::assertFalse(InvoiceStatus::isPayable(['status' => $status, 'expiresAt' => self::LATER], self::NOW), $status);
        }
    }

    public function testAnInvoiceWaitingForTheRestIsNotSettled(): void
    {
        self::assertFalse(InvoiceStatus::isPaymentSettled(InvoiceStatus::PARTIALLY_PAID_WAITING));
        self::assertTrue(InvoiceStatus::isPaymentSettled(InvoiceStatus::PARTIALLY_PAID));
    }
}
