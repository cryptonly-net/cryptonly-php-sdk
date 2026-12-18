<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests\Integration;

use Cryptonly\Sdk\CryptonlyClient;
use Cryptonly\Sdk\EventType;
use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\InvoiceStatus;
use Cryptonly\Sdk\Webhook;
use PHPUnit\Framework\TestCase;

/**
 * The SDK against a real Cryptonly API. Skipped unless CRYPTONLY_IT_API_KEY is set; see README.md.
 * The tests run in order and share the invoices they create.
 */
final class LiveApiTest extends TestCase
{
    private static ?CryptonlyClient $client = null;

    /** @var resource|null */
    private static $receiver;

    private static string $runId = '';

    /** @var array<string, mixed>|null */
    private static ?array $invoice = null;

    private static function env(string $name): ?string
    {
        $value = \getenv($name);

        return $value === false || $value === '' ? null : $value;
    }

    public static function setUpBeforeClass(): void
    {
        $apiKey = self::env('CRYPTONLY_IT_API_KEY');
        if ($apiKey === null) {
            return;
        }
        $baseUrl = self::env('CRYPTONLY_IT_BASE_URL');
        self::$client = new CryptonlyClient(['apiKey' => $apiKey, 'sandbox' => true, 'baseUrl' => $baseUrl, 'timeout' => 20]);
        self::$runId = 'php-sdk-it-' . \gmdate('YmdHis') . '-' . \bin2hex(\random_bytes(3));

        $port = self::env('CRYPTONLY_IT_RECEIVER_PORT');
        $inbox = self::env('CRYPTONLY_IT_INBOX');
        if ($port !== null && $inbox !== null) {
            if (!\is_dir($inbox)) {
                \mkdir($inbox, 0777, true);
            }
            $process = \proc_open(
                [\PHP_BINARY, '-S', '0.0.0.0:' . $port, __DIR__ . '/receiver.php'],
                [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
                $pipes,
                null,
                ['CRYPTONLY_IT_INBOX' => $inbox]
            );
            self::$receiver = \is_resource($process) ? $process : null;
            \usleep(300000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$receiver !== null) {
            \proc_terminate(self::$receiver);
            \proc_close(self::$receiver);
            self::$receiver = null;
        }
    }

    protected function setUp(): void
    {
        if (self::$client === null) {
            self::markTestSkipped('Set CRYPTONLY_IT_API_KEY to run the live check');
        }
    }

    private static function client(): CryptonlyClient
    {
        self::assertNotNull(self::$client);

        return self::$client;
    }

    private static function currency(): string
    {
        return self::env('CRYPTONLY_IT_CURRENCY') ?? 'EUR';
    }

    /**
     * @return array<string, mixed>
     */
    private static function createInvoice(string $reference, string $amount): array
    {
        $params = [
            'amount' => $amount,
            'currency' => self::currency(),
            'reference' => $reference,
            'description' => 'PHP SDK live check',
            'metadata' => ['run' => self::$runId],
            'expiresInMinutes' => 30,
        ];
        $webhookUrl = self::env('CRYPTONLY_IT_WEBHOOK_URL');
        if ($webhookUrl !== null) {
            $params['urls'] = ['webhook' => $webhookUrl];
        }

        return self::client()->invoices->create($params, ['idempotencyKey' => 'create-' . $reference]);
    }

    /**
     * Webhooks the receiver stored for this invoice, verified, waiting until `$until` holds.
     *
     * @param callable(list<array<string, mixed>>): bool $until
     * @return list<array<string, mixed>> The verified events.
     */
    private static function webhooksFor(string $invoiceId, callable $until): array
    {
        $inbox = (string) self::env('CRYPTONLY_IT_INBOX');
        $key = (string) self::env('CRYPTONLY_IT_WEBHOOK_KEY');
        $events = [];
        for ($i = 0; $i < 60; $i++) {
            $events = [];
            foreach (\glob($inbox . '/*.json') ?: [] as $file) {
                $request = \json_decode((string) \file_get_contents($file), true);
                $body = (string) \base64_decode($request['bodyBase64'], true);
                $result = Webhook::verify($body, $request['headers'][Webhook::SIGNATURE_HEADER] ?? null, $key);
                if (!$result->ok || $result->event === null) {
                    continue;
                }
                $data = $result->event['data'];
                if (($data['invoice']['id'] ?? null) === $invoiceId) {
                    self::assertSame($result->event['id'], $request['headers'][Webhook::ID_HEADER] ?? null);
                    $events[] = $result->event;
                }
            }
            if ($until($events)) {
                return $events;
            }
            \usleep(500000);
        }
        self::fail('The webhooks of invoice ' . $invoiceId . ' did not arrive; got ' . \count($events));
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return list<string>
     */
    private static function statuses(array $events): array
    {
        $statuses = \array_map(static fn (array $e): string => $e['data']['invoice']['status'], $events);
        \sort($statuses);

        return \array_values(\array_unique($statuses));
    }

    public function testReadsTheAccountAndWhatItCanBePaidIn(): void
    {
        $client = self::client();

        $account = $client->account->get();
        self::assertIsString($account['id']);
        self::assertContains($account['fees']['commission']['paidBy'], ['merchant', 'customer']);

        $currencies = \array_column($client->currencies->list(), null, 'currency');
        self::assertArrayHasKey(self::currency(), $currencies);
        self::assertIsString($currencies[self::currency()]['minimumInvoiceAmount']);

        $assets = $client->assets->list();
        self::assertNotSame([], $assets);
        self::assertNotSame([], $assets[0]['networks']);
        $tron = $client->assets->list(['network' => 'tron']);
        foreach ($tron as $asset) {
            self::assertSame(['tron'], \array_values(\array_unique(\array_column($asset['networks'], 'network'))));
        }

        foreach ($client->balances->list() as $balance) {
            self::assertIsString($balance['asset']);
            self::assertIsString($balance['amount']);
        }
    }

    public function testCreatesAnInvoiceOnceAndRefusesItsReferenceTwice(): void
    {
        $reference = self::$runId . '-a';
        $invoice = self::createInvoice($reference, '12.34');

        self::assertSame(InvoiceStatus::CREATED, $invoice['status']);
        self::assertSame('12.34', $invoice['amount']);
        self::assertSame(self::currency(), $invoice['currency']);
        self::assertSame($reference, $invoice['reference']);
        self::assertSame(['run' => self::$runId], $invoice['metadata']);
        self::assertSame(2, $invoice['apiVersion']);
        self::assertStringStartsWith('http', $invoice['urls']['payment']);
        self::$invoice = $invoice;

        // The same call with the same idempotency key gets the first answer.
        self::assertSame($invoice['id'], self::createInvoice($reference, '12.34')['id']);

        try {
            self::client()->invoices->create(['amount' => '12.34', 'currency' => self::currency(), 'reference' => $reference]);
            self::fail('Expected invoice.referenceTaken');
        } catch (ApiException $e) {
            self::assertSame(409, $e->getStatus());
            self::assertSame('invoice.referenceTaken', $e->getErrorCode());
            self::assertSame(['existingId' => $invoice['id']], $e->getDetails());
            self::assertNotNull($e->getRequestId());
        }
    }

    /**
     * @depends testCreatesAnInvoiceOnceAndRefusesItsReferenceTwice
     */
    public function testFindsTheInvoice(): void
    {
        self::assertNotNull(self::$invoice);
        $client = self::client();
        $id = self::$invoice['id'];

        self::assertSame($id, $client->invoices->get($id)['id']);
        self::assertSame($id, $client->invoices->findByReference(self::$invoice['reference'])['id'] ?? null);
        self::assertNull($client->invoices->findByReference(self::$runId . '-nobody'));

        $page = $client->invoices->list(['reference' => self::$invoice['reference']]);
        self::assertCount(1, $page['data']);
        self::assertFalse($page['pagination']['hasMore']);

        // Pages of one: listAll follows the cursor.
        $seen = [];
        foreach ($client->invoices->listAll(['limit' => 1]) as $invoice) {
            $seen[] = $invoice['id'];
            if (\count($seen) === 3) {
                break;
            }
        }
        self::assertSame($id, $seen[0]);
        self::assertSame(\count($seen), \count(\array_unique($seen)));
    }

    public function testReportsWhatFailedValidation(): void
    {
        try {
            self::client()->invoices->create(['amount' => '12,34', 'currency' => self::currency()]);
            self::fail('Expected validation.failed');
        } catch (ApiException $e) {
            self::assertSame('validation.failed', $e->getErrorCode());
            self::assertContains('amount', \array_column($e->getFields() ?? [], 'field'));
        }

        try {
            self::client()->invoices->get('00000000-0000-7000-8000-000000000000');
            self::fail('Expected a 404');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatus());
            self::assertNotNull($e->getErrorCode());
        }
    }

    public function testRefusesAnUnknownKey(): void
    {
        $client = new CryptonlyClient(['apiKey' => 'not-a-key', 'sandbox' => true, 'baseUrl' => self::env('CRYPTONLY_IT_BASE_URL')]);
        try {
            $client->account->get();
            self::fail('Expected a 401');
        } catch (ApiException $e) {
            self::assertSame(401, $e->getStatus());
            self::assertSame(1, $e->getAttempts());
        }
    }

    /**
     * @depends testFindsTheInvoice
     */
    public function testCancelsTheInvoiceAndListsItsEvents(): void
    {
        self::assertNotNull(self::$invoice);
        $client = self::client();
        $id = self::$invoice['id'];

        self::assertSame(InvoiceStatus::CANCELLED, $client->invoices->cancel($id)['status']);
        self::assertSame(InvoiceStatus::CANCELLED, $client->invoices->cancel($id)['status']);

        $events = [];
        for ($i = 0; $i < 40 && \count($events) < 2; $i++) {
            $events = $client->events->list(['resourceId' => $id])['data'];
            \usleep(250000);
        }
        self::assertGreaterThanOrEqual(2, \count($events));
        foreach ($events as $event) {
            self::assertSame(EventType::INVOICE_STATUS_CHANGED, $event['event']);
            self::assertSame($id, $client->events->get($event['id'])['data']['invoice']['id']);
        }

        if (self::env('CRYPTONLY_IT_INBOX') === null) {
            return;
        }
        $received = self::webhooksFor($id, static fn (array $e): bool => \in_array(InvoiceStatus::CANCELLED, self::statuses($e), true));
        self::assertSame([InvoiceStatus::CANCELLED, InvoiceStatus::CREATED], self::statuses($received));

        // A resend is one more attempt of the same event. Whether it arrives is up to the API's
        // outbound rules (a local API may refuse a loopback address), not the SDK.
        $created = \array_values(\array_filter($received, static fn (array $e): bool => $e['data']['invoice']['status'] === InvoiceStatus::CREATED))[0];
        $before = $client->events->get($created['id'])['delivery']['attempts'];
        $resent = $client->events->resend($created['id']);
        self::assertSame($created['id'], $resent['id']);
        self::assertSame($before + 1, $resent['delivery']['attempts']);
        self::assertNotNull($resent['delivery']['lastAttemptAt']);
    }

    public function testFollowsAPaymentToItsFees(): void
    {
        $payUrl = self::env('CRYPTONLY_IT_PAY_URL');
        if ($payUrl === null) {
            self::markTestSkipped('Set CRYPTONLY_IT_PAY_URL to pay an invoice');
        }
        $invoice = self::createInvoice(self::$runId . '-paid', '20.00');

        $body = (array) \json_decode(self::env('CRYPTONLY_IT_PAY_BODY') ?? '{}', true);
        $context = \stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => \json_encode($body + ['invoiceId' => $invoice['id'], 'outcome' => 'paid']),
            'ignore_errors' => true,
        ]]);
        $answer = \file_get_contents($payUrl, false, $context);
        self::assertNotFalse($answer);

        $paid = $invoice;
        for ($i = 0; $i < 60 && $paid['status'] !== InvoiceStatus::PAID; $i++) {
            \usleep(500000);
            $paid = self::client()->invoices->get($invoice['id']);
        }
        self::assertSame(InvoiceStatus::PAID, $paid['status'], (string) $answer);
        self::assertSame('20.00', $paid['paid']);
        self::assertSame('0.00', $paid['due']);

        $payment = $paid['payments'][0];
        self::assertSame('completed', $payment['status']);
        self::assertIsString($payment['received']);
        self::assertContains($payment['networkFee']['paidBy'], ['merchant', 'customer']);
        self::assertNotNull($payment['commission']);
        self::assertSame($paid['commissionPaidBy'], $payment['commission']['paidBy']);
        self::assertNotNull($payment['credited']);
        self::assertSame($paid['currency'], $payment['valueCurrency']);

        if (self::env('CRYPTONLY_IT_INBOX') !== null) {
            $events = self::webhooksFor($invoice['id'], static fn (array $e): bool => \in_array(InvoiceStatus::PAID, self::statuses($e), true));
            $last = \array_values(\array_filter($events, static fn (array $e): bool => $e['data']['invoice']['status'] === InvoiceStatus::PAID))[0];
            self::assertSame($payment['credited'], $last['data']['invoice']['payments'][0]['credited']);
        }
    }

    public function testListsDepositsWithdrawalsAndX402Settlements(): void
    {
        $client = self::client();

        $deposits = $client->deposits->list(['limit' => 2]);
        self::assertArrayHasKey('nextCursor', $deposits['pagination']);
        $withdrawals = $client->withdrawals->list(['limit' => 2]);
        self::assertArrayHasKey('hasMore', $withdrawals['pagination']);
        $settlements = $client->x402Settlements->list(['limit' => 2]);
        self::assertIsArray($settlements['data']);

        try {
            $client->withdrawals->get('00000000-0000-7000-8000-000000000000');
            self::fail('Expected a 404');
        } catch (ApiException $e) {
            self::assertSame(404, $e->getStatus());
        }
    }
}
