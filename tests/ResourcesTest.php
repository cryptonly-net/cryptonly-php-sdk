<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\CryptonlyClient;
use Cryptonly\Sdk\Exception\ApiException;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Http\Response;
use Cryptonly\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class ResourcesTest extends TestCase
{
    private FakeHttpClient $http;

    /**
     * @param Response|\Throwable|callable ...$replies
     */
    private function client(...$replies): CryptonlyClient
    {
        $this->http = new FakeHttpClient(...$replies);

        return new CryptonlyClient([
            'apiKey' => 'k',
            'baseUrl' => 'https://api.example',
            'httpClient' => $this->http,
            'maxRetries' => 0,
        ]);
    }

    /**
     * @return list<string>
     */
    private function calls(): array
    {
        return \array_map(static fn (array $r): string => $r['method'] . ' ' . $r['url'], $this->http->requests);
    }

    public function testCreatesAnInvoiceAndReturnsItUnwrapped(): void
    {
        $invoice = $this->client(FakeHttpClient::reply(['data' => ['id' => 'inv_1', 'status' => 'created']], 201))
            ->invoices->create([
                'amount' => '49.90',
                'currency' => 'USD',
                'reference' => 'order-1001',
                'commissionPaidBy' => 'customer',
                'metadata' => ['cart' => 'c_17'],
                'urls' => ['webhook' => 'https://shop.example/hook'],
            ], ['idempotencyKey' => 'create-order-1001']);

        self::assertSame(['id' => 'inv_1', 'status' => 'created'], $invoice);
        $last = $this->http->last();
        self::assertSame('POST', $last['method']);
        self::assertSame('https://api.example/v2/invoices', $last['url']);
        self::assertSame([
            'amount' => '49.90',
            'currency' => 'USD',
            'reference' => 'order-1001',
            'commissionPaidBy' => 'customer',
            'metadata' => ['cart' => 'c_17'],
            'urls' => ['webhook' => 'https://shop.example/hook'],
        ], $last['body']);
        self::assertSame('create-order-1001', $last['headers']['idempotency-key']);
    }

    public function testSendsEmptyMetadataAndUrlsAsObjects(): void
    {
        $this->client(FakeHttpClient::reply(['data' => ['id' => 'inv_1']], 201))->invoices->create([
            'amount' => '1.00',
            'currency' => 'USD',
            'metadata' => [],
            'urls' => [],
            'items' => [],
        ]);

        self::assertSame('{"amount":"1.00","currency":"USD","metadata":{},"urls":{},"items":[]}', $this->http->last()['rawBody']);
    }

    public function testGetsAndCancelsById(): void
    {
        $client = $this->client(FakeHttpClient::reply(['data' => ['id' => 'inv_1']]));
        $client->invoices->get('inv_1');
        $client->invoices->cancel('inv/1');

        self::assertSame([
            'GET https://api.example/v2/invoices/inv_1',
            'POST https://api.example/v2/invoices/inv%2F1/cancel',
        ], $this->calls());
        self::assertNull($this->http->requests[1]['rawBody']);
    }

    public function testRefusesAnEmptyIdBeforeAnyRequest(): void
    {
        $client = $this->client();
        try {
            $client->invoices->get('');
            self::fail('Expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testRefusesAnIdThatWouldChangeThePath(): void
    {
        $client = $this->client();
        foreach (['.', '..'] as $id) {
            try {
                $client->invoices->cancel($id);
                self::fail('Expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertSame([], $this->http->requests);
            }
        }
    }

    public function testListsOnePageWithItsFilters(): void
    {
        $page = $this->client(FakeHttpClient::page([['id' => 'inv_2'], ['id' => 'inv_1']], 'cur_1'))
            ->invoices->list(['status' => 'paid', 'limit' => 2]);

        self::assertSame('https://api.example/v2/invoices?status=paid&limit=2', $this->http->last()['url']);
        self::assertCount(2, $page['data']);
        self::assertSame(['nextCursor' => 'cur_1', 'hasMore' => true], $page['pagination']);
    }

    public function testWalksEveryPageWithListAll(): void
    {
        $client = $this->client(
            FakeHttpClient::page([['id' => 'a'], ['id' => 'b']], 'cur_1'),
            FakeHttpClient::page([['id' => 'c']], 'cur_2'),
            FakeHttpClient::page([])
        );
        $ids = [];
        foreach ($client->invoices->listAll(['status' => 'paid', 'limit' => 2]) as $invoice) {
            $ids[] = $invoice['id'];
        }

        self::assertSame(['a', 'b', 'c'], $ids);
        self::assertSame([
            'GET https://api.example/v2/invoices?status=paid&limit=2',
            'GET https://api.example/v2/invoices?status=paid&limit=2&cursor=cur_1',
            'GET https://api.example/v2/invoices?status=paid&limit=2&cursor=cur_2',
        ], $this->calls());
    }

    public function testStopsFetchingWhenTheLoopStops(): void
    {
        $client = $this->client(FakeHttpClient::page([['id' => 'a'], ['id' => 'b']], 'cur_1'));
        foreach ($client->invoices->listAll() as $invoice) {
            if ($invoice['id'] === 'a') {
                break;
            }
        }

        self::assertCount(1, $this->http->requests);
    }

    public function testListAllThrowsWhenAPagePointsToItself(): void
    {
        $client = $this->client(
            FakeHttpClient::page([['id' => 'a']], 'cur_1'),
            FakeHttpClient::page([['id' => 'b']], 'cur_1')
        );
        $ids = [];
        try {
            foreach ($client->invoices->listAll() as $invoice) {
                $ids[] = $invoice['id'];
            }
            self::fail('Expected an ApiException');
        } catch (ApiException $e) {
            self::assertSame('The list returned the same cursor twice', $e->getMessage());
            self::assertSame(200, $e->getStatus());
            self::assertSame('/v2/invoices', $e->getPath());
        }
        self::assertSame(['a', 'b'], $ids);
        self::assertCount(2, $this->http->requests);
    }

    public function testListAllSendsNothingUntilTheLoopStarts(): void
    {
        $client = $this->client(FakeHttpClient::page([]));
        $all = $client->deposits->listAll();
        self::assertSame([], $this->http->requests);

        self::assertSame([], \iterator_to_array($all));
        self::assertCount(1, $this->http->requests);
    }

    public function testFindsAnInvoiceByReferenceOrNull(): void
    {
        $found = $this->client(FakeHttpClient::page([['id' => 'inv_1', 'reference' => 'order-1001']]))
            ->invoices->findByReference('order-1001');
        self::assertSame('inv_1', $found['id'] ?? null);
        self::assertSame('https://api.example/v2/invoices?reference=order-1001&limit=1', $this->http->last()['url']);

        self::assertNull($this->client(FakeHttpClient::page([]))->invoices->findByReference('nope'));
    }

    public function testThrowsApiExceptionWithTheExistingIdForATakenReference(): void
    {
        $client = $this->client(FakeHttpClient::reply([
            'error' => [
                'code' => 'invoice.referenceTaken',
                'message' => 'An invoice with reference order-1001 already exists',
                'fields' => null,
                'details' => ['existingId' => 'inv_1'],
                'docUrl' => 'https://docs.cryptonly.net/api-reference/errors/#invoice-referencetaken',
                'requestId' => 'req_1',
            ],
        ], 409));
        try {
            $client->invoices->create(['amount' => '1.00', 'currency' => 'USD', 'reference' => 'order-1001']);
            self::fail('Expected an ApiException');
        } catch (ApiException $e) {
            self::assertSame(409, $e->getStatus());
            self::assertSame('invoice.referenceTaken', $e->getErrorCode());
            self::assertSame(['existingId' => 'inv_1'], $e->getDetails());
        }
    }

    public function testDepositsCreateGetAndList(): void
    {
        $client = $this->client(
            FakeHttpClient::reply(['data' => ['id' => 'dep_1']], 201),
            FakeHttpClient::reply(['data' => ['id' => 'dep_1']]),
            FakeHttpClient::page([['id' => 'dep_1']])
        );
        $client->deposits->create(['asset' => 'USDT', 'network' => 'tron', 'reference' => 'topup-1']);
        $client->deposits->get('dep_1');
        $client->deposits->list(['asset' => 'USDT', 'status' => 'completed']);

        self::assertSame([
            'POST https://api.example/v2/deposits',
            'GET https://api.example/v2/deposits/dep_1',
            'GET https://api.example/v2/deposits?asset=USDT&status=completed',
        ], $this->calls());
        self::assertSame(['asset' => 'USDT', 'network' => 'tron', 'reference' => 'topup-1'], $this->http->requests[0]['body']);
    }

    public function testListsTheDepositsOfAStaticWalletOrACustomer(): void
    {
        $this->client(FakeHttpClient::page([]))->deposits->list(['staticWalletId' => 'sw_1', 'customerId' => 'cus_58']);

        self::assertSame('https://api.example/v2/deposits?staticWalletId=sw_1&customerId=cus_58', $this->http->last()['url']);
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function createStatuses(): array
    {
        return ['a new wallet' => [201, true], 'the wallet in use' => [200, false]];
    }

    /**
     * @dataProvider createStatuses
     */
    public function testStaticWalletsCreateSaysWhetherTheWalletIsNew(int $status, bool $isNew): void
    {
        $wallet = $this->client(FakeHttpClient::reply(['data' => ['id' => 'sw_1', 'status' => 'active']], $status))
            ->staticWallets->create(['reference' => 'user_4821', 'network' => 'tron', 'metadata' => []]);

        self::assertSame(['id' => 'sw_1', 'status' => 'active', 'isNew' => $isNew], $wallet);
        $last = $this->http->last();
        self::assertSame('POST https://api.example/v2/static-wallets', $last['method'] . ' ' . $last['url']);
        self::assertSame('{"reference":"user_4821","network":"tron","metadata":{}}', $last['rawBody']);
        self::assertArrayNotHasKey('idempotency-key', $last['headers']);
    }

    public function testStaticWalletsCreateRefusesAnIdempotencyKey(): void
    {
        $client = $this->client();
        try {
            $client->staticWallets->create(['reference' => 'user_4821', 'network' => 'tron'], ['idempotencyKey' => 'k-1']);
            self::fail('Expected an InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testStaticWalletsGetUpdateDisableAndEnable(): void
    {
        $client = $this->client(FakeHttpClient::reply(['data' => ['id' => 'sw_1']]));
        $client->staticWallets->get('sw_1');
        $client->staticWallets->update('sw_1', ['webhookUrl' => null, 'metadata' => []]);
        $client->staticWallets->update('sw_1', []);
        $client->staticWallets->disable('sw_1');
        $client->staticWallets->enable('sw_1');

        self::assertSame([
            'GET https://api.example/v2/static-wallets/sw_1',
            'PATCH https://api.example/v2/static-wallets/sw_1',
            'PATCH https://api.example/v2/static-wallets/sw_1',
            'POST https://api.example/v2/static-wallets/sw_1/disable',
            'POST https://api.example/v2/static-wallets/sw_1/enable',
        ], $this->calls());
        self::assertSame('{"webhookUrl":null,"metadata":{}}', $this->http->requests[1]['rawBody']);
        self::assertSame('{}', $this->http->requests[2]['rawBody']);
        self::assertArrayNotHasKey('idempotency-key', $this->http->requests[1]['headers']);
    }

    public function testStaticWalletsListAndListAll(): void
    {
        $client = $this->client(FakeHttpClient::page([['id' => 'a']], 'cur_1'), FakeHttpClient::page([['id' => 'b']]));
        $wallets = \iterator_to_array($client->staticWallets->listAll(['network' => 'tron', 'status' => 'active']), false);
        $client->staticWallets->list(['reference' => 'user_4821']);

        self::assertSame(['a', 'b'], \array_column($wallets, 'id'));
        self::assertSame([
            'GET https://api.example/v2/static-wallets?network=tron&status=active',
            'GET https://api.example/v2/static-wallets?network=tron&status=active&cursor=cur_1',
            'GET https://api.example/v2/static-wallets?reference=user_4821',
        ], $this->calls());
    }

    public function testWithdrawalsQuoteThenCreateFromTheQuote(): void
    {
        $client = $this->client(
            FakeHttpClient::reply(['data' => ['id' => 'q_1', 'debits' => [['asset' => 'USDT', 'amount' => '102.15']]]], 201),
            FakeHttpClient::reply(['data' => ['id' => 'wd_1', 'status' => 'created', 'quoteId' => 'q_1']], 201)
        );
        $quote = $client->withdrawals->quote([
            'asset' => 'USDT',
            'network' => 'tron',
            'address' => 'TJn22ewJPN89yNtrnBkagsunbrLnPyQCgs',
            'amount' => '100',
            'reference' => 'payout-7',
        ]);
        $withdrawal = $client->withdrawals->create(['quoteId' => $quote['id']]);

        self::assertSame(['POST https://api.example/v2/withdrawal-quotes', 'POST https://api.example/v2/withdrawals'], $this->calls());
        self::assertSame('payout-7', $this->http->requests[0]['body']['reference']);
        self::assertSame(['quoteId' => 'q_1'], $this->http->requests[1]['body']);
        self::assertSame('created', $withdrawal['status']);
    }

    public function testWithdrawalsGetAndList(): void
    {
        $client = $this->client(FakeHttpClient::reply(['data' => ['id' => 'wd_1']]), FakeHttpClient::page([]));
        $client->withdrawals->get('wd_1');
        $client->withdrawals->list(['reference' => 'payout-7']);
        \iterator_to_array($client->withdrawals->listAll());

        self::assertSame([
            'GET https://api.example/v2/withdrawals/wd_1',
            'GET https://api.example/v2/withdrawals?reference=payout-7',
            'GET https://api.example/v2/withdrawals',
        ], $this->calls());
    }

    public function testReadsAccountBalancesAssetsAndCurrenciesFromTheirPaths(): void
    {
        $client = $this->client(FakeHttpClient::reply(['data' => []]));
        $client->account->get();
        $client->balances->list();
        $client->assets->list(['network' => 'tron']);
        $client->assets->list();
        $client->currencies->list();

        self::assertSame([
            'GET https://api.example/v2/account',
            'GET https://api.example/v2/balances',
            'GET https://api.example/v2/assets?network=tron',
            'GET https://api.example/v2/assets',
            'GET https://api.example/v2/currencies',
        ], $this->calls());
    }

    public function testRefusesAResponseWithoutData(): void
    {
        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('The response has no "data"');
        $this->client(FakeHttpClient::reply(['nope' => true]))->balances->list();
    }

    public function testEventsListGetAndResend(): void
    {
        $client = $this->client(
            FakeHttpClient::page([['id' => 'evt_1']]),
            FakeHttpClient::reply(['data' => ['id' => 'evt_1']]),
            FakeHttpClient::reply(['data' => ['id' => 'evt_1', 'delivery' => ['status' => 'succeeded', 'attempts' => 2]]])
        );
        $client->events->list(['status' => 'failed', 'includeTests' => true]);
        $client->events->get('evt_1');
        $resent = $client->events->resend('evt_1');

        self::assertSame([
            'GET https://api.example/v2/events?status=failed&includeTests=true',
            'GET https://api.example/v2/events/evt_1',
            'POST https://api.example/v2/events/evt_1/resend',
        ], $this->calls());
        self::assertSame('succeeded', $resent['delivery']['status']);
    }

    public function testX402SettlementsReadTheUnversionedRoutes(): void
    {
        $client = $this->client(
            FakeHttpClient::reply(['data' => [['id' => 's_1']], 'total' => 1, 'page' => 1, 'limit' => 5, 'hasMore' => false]),
            FakeHttpClient::reply(['data' => ['id' => 's_1']])
        );
        $list = $client->x402Settlements->list(['limit' => 5]);
        $one = $client->x402Settlements->get('s_1');

        self::assertSame([
            'GET https://api.example/x402/settlements?limit=5',
            'GET https://api.example/x402/settlements/s_1',
        ], $this->calls());
        self::assertCount(1, $list['data']);
        self::assertSame(1, $list['total']);
        self::assertSame('s_1', $one['id']);
    }
}
