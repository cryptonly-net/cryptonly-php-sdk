<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\EventType;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\StaticWalletStatus;
use Cryptonly\Sdk\Webhook;
use Cryptonly\Sdk\WebhookVerification;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const KEY = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const OLD_KEY = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';
    /** 2026-12-18T10:00:00Z */
    private const NOW = 1797588000;

    private static function v2Body(): string
    {
        return (string) \json_encode([
            'id' => '01a28800-0000-7000-8000-000000000001',
            'event' => 'invoice.statusChanged',
            'apiVersion' => 2,
            'test' => false,
            'createdAt' => '2026-12-18T09:59:58.000Z',
            'data' => ['previousStatus' => 'processing', 'invoice' => ['id' => 'inv_1', 'status' => 'paid', 'paid' => '49.90']],
        ]);
    }

    private static function v1Body(): string
    {
        return '{"event":"invoice.statusChanged","data":{"id":"inv_1","orderId":"order-1001","status":"paid","amount":49.9},"timestamp":"2026-12-18T10:00:00.000Z"}';
    }

    private static function v2Header(?string $body = null, int $t = self::NOW, string ...$keys): string
    {
        $body = $body ?? self::v2Body();
        $parts = ['t=' . $t];
        foreach ($keys === [] ? [self::KEY] : $keys as $key) {
            $parts[] = 'v1=' . \hash_hmac('sha256', $t . '.' . $body, $key);
        }

        return \implode(',', $parts);
    }

    public function testAcceptsASignedEventAndReturnsIt(): void
    {
        $out = Webhook::verify(self::v2Body(), self::v2Header(), self::KEY, ['now' => self::NOW]);

        self::assertTrue($out->ok);
        self::assertSame(2, $out->version);
        self::assertNull($out->reason);
        self::assertNull($out->envelope);
        self::assertNotNull($out->event);
        self::assertSame(EventType::INVOICE_STATUS_CHANGED, $out->event['event']);
        self::assertSame('01a28800-0000-7000-8000-000000000001', $out->event['id']);
        self::assertSame('paid', $out->event['data']['invoice']['status']);
        self::assertSame('processing', $out->event['data']['previousStatus']);
    }

    public function testReturnsAStaticWalletEventWithTheTimeOfTheChange(): void
    {
        $body = (string) \json_encode([
            'id' => '01a28800-0000-7000-8000-000000000002',
            'event' => 'staticWallet.statusChanged',
            'apiVersion' => 2,
            'test' => false,
            'createdAt' => '2026-12-18T09:59:58.000Z',
            'data' => [
                'previousStatus' => 'active',
                'statusChangedAt' => '2026-12-18T09:59:57.000Z',
                'staticWallet' => ['id' => 'sw_1', 'reference' => 'user_4821', 'status' => 'frozen', 'creditedUntil' => null],
            ],
        ]);

        $out = Webhook::verify($body, self::v2Header($body), self::KEY, ['now' => self::NOW]);

        self::assertNotNull($out->event);
        self::assertSame(EventType::STATIC_WALLET_STATUS_CHANGED, $out->event['event']);
        self::assertSame('2026-12-18T09:59:57.000Z', $out->event['data']['statusChangedAt']);
        self::assertSame(StaticWalletStatus::FROZEN, $out->event['data']['staticWallet']['status']);
    }

    public function testTakesTheTimeAsADate(): void
    {
        $now = new \DateTimeImmutable('@' . self::NOW);
        self::assertTrue(Webhook::verify(self::v2Body(), self::v2Header(), self::KEY, ['now' => $now])->ok);
    }

    public function testAcceptsEitherSignatureWhileAKeyIsBeingRotated(): void
    {
        $header = self::v2Header(null, self::NOW, self::KEY, self::OLD_KEY);

        self::assertTrue(Webhook::verify(self::v2Body(), $header, self::OLD_KEY, ['now' => self::NOW])->ok);
        self::assertTrue(Webhook::verify(self::v2Body(), $header, self::KEY, ['now' => self::NOW])->ok);
    }

    public function testAcceptsAnyOfSeveralKeys(): void
    {
        $header = self::v2Header(null, self::NOW, self::OLD_KEY);
        self::assertTrue(Webhook::verify(self::v2Body(), $header, [self::KEY, self::OLD_KEY], ['now' => self::NOW])->ok);
    }

    public function testRefusesABodyThatWasChanged(): void
    {
        $tampered = \str_replace('"49.90"', '"4990.00"', self::v2Body());
        $out = Webhook::verify($tampered, self::v2Header(), self::KEY, ['now' => self::NOW]);

        self::assertFalse($out->ok);
        self::assertSame(WebhookVerification::INVALID_SIGNATURE, $out->reason);
        self::assertNull($out->version);
        self::assertNull($out->event);
    }

    public function testRefusesAnotherKeyAMovedTimestampAndAMalformedHeader(): void
    {
        self::assertSame(
            'invalid_signature',
            Webhook::verify(self::v2Body(), self::v2Header(), self::OLD_KEY, ['now' => self::NOW])->reason
        );
        $moved = \str_replace('t=' . self::NOW, 't=' . (self::NOW + 1), self::v2Header());
        self::assertSame('invalid_signature', Webhook::verify(self::v2Body(), $moved, self::KEY, ['now' => self::NOW])->reason);

        foreach (['t=', 't=' . self::NOW, 't=' . self::NOW . ',v1=', 't=abc,v1=' . \str_repeat('0', 64), 't=' . self::NOW . ',v1=zz', "t=1\n,v1=" . \str_repeat('0', 64)] as $header) {
            $out = Webhook::verify(self::v2Body(), $header, self::KEY, ['now' => self::NOW]);
            self::assertFalse($out->ok, $header);
            self::assertSame('invalid_signature', $out->reason, $header);
        }
    }

    public function testRefusesASignatureOlderThanTheTolerance(): void
    {
        $old = self::NOW - 301;
        self::assertSame(
            'timestamp_out_of_tolerance',
            Webhook::verify(self::v2Body(), self::v2Header(null, $old), self::KEY, ['now' => self::NOW])->reason
        );
        self::assertTrue(
            Webhook::verify(self::v2Body(), self::v2Header(null, $old), self::KEY, ['now' => self::NOW, 'toleranceSeconds' => 600])->ok
        );
        self::assertTrue(Webhook::verify(self::v2Body(), self::v2Header(null, self::NOW - 300), self::KEY, ['now' => self::NOW])->ok);
        self::assertSame(
            'timestamp_out_of_tolerance',
            Webhook::verify(self::v2Body(), self::v2Header(null, self::NOW + 301), self::KEY, ['now' => self::NOW])->reason
        );
    }

    public function testThrowsForAnInvalidTolerance(): void
    {
        foreach ([\NAN, -1, 'abc', ''] as $tolerance) {
            try {
                // @phpstan-ignore-next-line The wrong type is the point.
                Webhook::verify(self::v2Body(), self::v2Header(null, self::NOW), self::KEY, ['now' => self::NOW, 'toleranceSeconds' => $tolerance]);
                self::fail('Expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('toleranceSeconds', $e->getMessage());
            }
        }
    }

    public function testChecksTheTimeAgainstTheClock(): void
    {
        $now = \time();
        self::assertTrue(Webhook::verify(self::v2Body(), self::v2Header(null, $now), self::KEY)->ok);
        self::assertFalse(Webhook::verify(self::v2Body(), self::v2Header(null, $now - 3600), self::KEY)->ok);
    }

    public function testRefusesASignedBodyThatIsNotAnEvent(): void
    {
        foreach (['[1,2]', 'not json', '{"event":"x"}', '{"id":"1","event":5}', '""', '{}'] as $body) {
            $out = Webhook::verify($body, self::v2Header($body), self::KEY, ['now' => self::NOW]);
            self::assertSame('invalid_json', $out->reason, $body);
        }
    }

    public function testAcceptsTheHexSignatureOfAV1BodyAndReturnsTheEnvelope(): void
    {
        $out = Webhook::verify(self::v1Body(), \hash_hmac('sha256', self::v1Body(), self::KEY), self::KEY);

        self::assertTrue($out->ok);
        self::assertSame(1, $out->version);
        self::assertNull($out->event);
        self::assertNotNull($out->envelope);
        self::assertSame('invoice.statusChanged', $out->envelope['event']);
        self::assertSame('order-1001', $out->envelope['data']['orderId']);
    }

    public function testChecksTheBytesAsTheyArrivedValidUtf8OrNot(): void
    {
        // A lone surrogate, as some systems emit it.
        $bytes = '{"event":"deposit.statusChanged","data":{"description":"' . "\xED\xA0\x80" . '"},"timestamp":"2026-12-18T10:00:00.000Z"}';
        $out = Webhook::verify($bytes, \hash_hmac('sha256', $bytes, self::KEY), self::KEY);

        self::assertTrue($out->ok);
        self::assertSame(1, $out->version);
    }

    public function testIgnoresTheCaseOfTheHeaderAndSpacesAroundIt(): void
    {
        $header = ' ' . \strtoupper(\hash_hmac('sha256', self::v1Body(), self::KEY)) . ' ';
        self::assertTrue(Webhook::verify(self::v1Body(), $header, self::KEY)->ok);
    }

    public function testRefusesAWrongV1Signature(): void
    {
        self::assertSame('invalid_signature', Webhook::verify(self::v1Body(), \hash_hmac('sha256', self::v1Body(), self::OLD_KEY), self::KEY)->reason);
        self::assertSame('invalid_signature', Webhook::verify(self::v1Body(), 'deadbeef', self::KEY)->reason);
    }

    public function testDoesNotTakeAV2SignatureForTheV1Format(): void
    {
        // The v2 signature covers `t.body`, never the body alone.
        $out = Webhook::verify(self::v2Body(), \hash_hmac('sha256', self::NOW . '.' . self::v2Body(), self::KEY), self::KEY);
        self::assertSame('invalid_signature', $out->reason);
    }

    public function testReportsAMissingSignature(): void
    {
        foreach ([null, '', '   '] as $header) {
            $out = Webhook::verify(self::v2Body(), $header, self::KEY);
            self::assertFalse($out->ok);
            self::assertSame(WebhookVerification::MISSING_SIGNATURE, $out->reason);
        }
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function noKeys(): iterable
    {
        yield 'empty string' => [''];
        yield 'empty list' => [[]];
        yield 'list of empty strings' => [['', '']];
    }

    /**
     * @dataProvider noKeys
     * @param mixed $keys
     */
    public function testThrowsWithoutASigningKeyWhichIsASetupMistake($keys): void
    {
        $this->expectException(InvalidArgumentException::class);
        Webhook::verify(self::v2Body(), self::v2Header(), $keys);
    }
}
