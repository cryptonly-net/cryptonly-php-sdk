<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\Webhook;
use PHPUnit\Framework\TestCase;

/** The PHP SDK accepts and refuses the same webhooks as the TypeScript SDK (see tests/Fixtures/README.md). */
final class WebhookVectorsTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function vectors(): iterable
    {
        $file = \json_decode((string) \file_get_contents(__DIR__ . '/Fixtures/webhook-vectors.json'), true);
        foreach ($file['vectors'] as $vector) {
            yield $vector['name'] => [$vector];
        }
    }

    public function testThereAreVectorsForEveryPaymentCase(): void
    {
        $names = \array_keys(\iterator_to_array(self::vectors()));
        foreach (['paid-merchant-pays-usdt_trc20', 'paid-customer-pays-trx', 'overpaid-customer-pays-usdt_trc20', 'partially_paid', 'failed', 'expired'] as $case) {
            self::assertContains($case . ': signed', $names);
        }
    }

    /**
     * @dataProvider vectors
     * @param array<string, mixed> $vector
     */
    public function testGivesTheVerdictOfTheTypeScriptSdk(array $vector): void
    {
        $options = ['now' => $vector['now']];
        if (isset($vector['toleranceSeconds'])) {
            $options['toleranceSeconds'] = $vector['toleranceSeconds'];
        }
        $out = Webhook::verify((string) \base64_decode($vector['bodyBase64'], true), $vector['header'], $vector['keys'], $options);
        $expected = $vector['expected'];

        self::assertSame($expected['ok'], $out->ok);
        if (!$expected['ok']) {
            self::assertSame($expected['reason'], $out->reason);

            return;
        }
        self::assertSame($expected['version'], $out->version);
        if ($expected['version'] === 2) {
            self::assertNotNull($out->event);
            self::assertSame($expected['id'], $out->event['id']);
            self::assertSame($expected['event'], $out->event['event']);
        } else {
            self::assertNotNull($out->envelope);
            self::assertSame($expected['event'], $out->envelope['event']);
        }
    }
}
