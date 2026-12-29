<img src="https://raw.githubusercontent.com/cryptonly-net/.github/main/profile/assets/header-banner.svg" alt="Cryptonly" width="100%" />

<div align="center">

# Cryptonly — PHP SDK

Official PHP SDK for the Cryptonly merchant API.

[Website](https://cryptonly.net) · [Documentation](https://docs.cryptonly.net/integration/sdk/) · [Contact](https://cryptonly.net/contact/)

</div>

---

## Install

```bash
composer require cryptonly/sdk
```

Requires PHP 7.4 or later, with no other package. It calls [API v2](https://docs.cryptonly.net/api-reference/).

Without Composer, download a release and `require 'cryptonly-sdk/autoload.php';`. Building a plugin? See [Bundling into a plugin](#bundling-into-a-plugin).

## Quick start

```php
use Cryptonly\Sdk\CryptonlyClient;

$cryptonly = new CryptonlyClient(['apiKey' => getenv('CRYPTONLY_API_KEY')]);

$invoice = $cryptonly->invoices->create([
    'amount' => '100.00',
    'currency' => 'USD',
    'reference' => 'order-123',
    'description' => 'Order #123',
]);

header('Location: ' . $invoice['urls']['payment']); // send your customer here
```

Calls return arrays decoded from the API's JSON, with its camelCase keys. Amounts are decimal strings, never floats: send `'49.90'`, not `49.9`. A crypto unit is an `asset` on a `network`: `USDT` on `tron`.

## Options

| Option | Default | |
| --- | --- | --- |
| `apiKey` | required | Your Cryptonly API key. It selects the account. |
| `sandbox` | `false` | Call the [sandbox](https://docs.cryptonly.net/guides/sandbox-environment/) API instead of production. Must be a boolean. |
| `baseUrl` | `https://api-merchant.cryptonly.net` | Another API origin. Takes precedence over `sandbox`. |
| `timeout` | `60` | Seconds one attempt may take. |
| `maxRetries` | `2` | How many times a failed request is sent again. `0` turns retries off. |
| `appInfo` | none | `['name' => …, 'version' => …]` of the plugin or app you build on the SDK. Sent with every request. |
| `httpClient` | see below | Sends the requests. |

Every method also takes per-call options as its last argument: `['idempotencyKey' => …, 'timeout' => …]`. An unknown option is refused, so a typo fails at once.

The SDK sends requests with cURL, or with the WordPress HTTP API when it runs inside WordPress. To use anything else, implement `Cryptonly\Sdk\Http\HttpClientInterface` (one method, `send(Request): Response`) and pass it as `httpClient`.

## Sandbox and production

Sandbox keys work right away. Production needs a verified business: complete business verification in the dashboard. Until it's approved, production calls throw an `ApiException` with status `403` and code `merchant.fullAccessRequired`.

## Resources

| Client | Methods | Guide |
| --- | --- | --- |
| `$cryptonly->invoices` | `create`, `get`, `list`, `listAll`, `findByReference`, `cancel` | [Invoices](https://docs.cryptonly.net/guides/invoices/) |
| `$cryptonly->deposits` | `create`, `get`, `list`, `listAll` | [Deposits](https://docs.cryptonly.net/guides/deposits/) |
| `$cryptonly->staticWallets` | `create`, `get`, `list`, `listAll`, `update`, `disable`, `enable` | [Static wallets](https://docs.cryptonly.net/guides/static-wallets/) |
| `$cryptonly->withdrawals` | `quote`, `create`, `get`, `list`, `listAll` | [Withdrawals](https://docs.cryptonly.net/guides/withdrawals/) |
| `$cryptonly->balances` | `list` | [Balances](https://docs.cryptonly.net/guides/balances-transfers-and-conversions/) |
| `$cryptonly->assets` | `list` | [Supported currencies](https://docs.cryptonly.net/guides/supported-currencies/) |
| `$cryptonly->currencies` | `list` (fiat) | [Supported currencies](https://docs.cryptonly.net/guides/supported-currencies/) |
| `$cryptonly->account` | `get` | [Fees and commissions](https://docs.cryptonly.net/guides/fees-and-commissions/) |
| `$cryptonly->events` | `list`, `listAll`, `get`, `resend` | [Webhooks](https://docs.cryptonly.net/api-reference/webhooks/) |
| `$cryptonly->x402Settlements` | `list`, `get` | [x402 payments](https://docs.cryptonly.net/guides/x402/) |

`get`, `update`, `cancel`, `disable` and `enable` take the id. The shapes of every request and response are written down for PHPStan and Psalm in [`src/Types.php`](src/Types.php): `@phpstan-import-type Invoice from \Cryptonly\Sdk\Types`. Statuses are constants: `InvoiceStatus::PAID`, `DepositStatus::COMPLETED`, `StaticWalletStatus::ACTIVE`, `WithdrawalStatus::FAILED`.

### What a payment cost

Every payment of an invoice says where the money went, in order: what arrived, the network fee, the commission, what is left, a conversion if your account converts, and what reached your balance. Each fee says who paid it.

```php
$invoice = $cryptonly->invoices->get($id);
$payment = $invoice['payments'][0];

$payment['received'];         // '0.00496880'  what arrived, in $payment['asset']
$payment['networkFee'];       // ['amount' => '0.00000620', 'value' => '0.28', 'paidBy' => 'customer']
$payment['commission'];       // ['amount' => '0.00002481', 'value' => '1.13', 'rate' => '0.005', 'paidBy' => 'merchant']
$payment['net'];              // ['amount' => '0.00493779', 'value' => '225.67']
$payment['conversion'];       // null, or ['from', 'commission', 'converted', 'rate', 'to']
$payment['credited'];         // ['asset' => 'BTC', 'amount' => '0.00493779']  what your balance received

$invoice['paid'];             // '226.80'  value received toward the invoice, in $invoice['currency']
$invoice['due'];              // '0.00'
$invoice['overpaid'];         // '0.00'
```

To have your customer pay the commission on one invoice, create it with `'commissionPaidBy' => 'customer'`.

### Lists

`list` returns one page, newest first, and a cursor for the next. `listAll` fetches page after page as you loop:

```php
$page = $cryptonly->invoices->list(['status' => 'paid', 'limit' => 50]);
$page['data'];                // invoices
$page['pagination'];          // ['nextCursor' => …, 'hasMore' => …]

foreach ($cryptonly->invoices->listAll(['status' => 'paid']) as $invoice) {
    // the next page is fetched when this one runs out; break to stop
}
```

`$cryptonly->invoices->findByReference('order-123')` returns the invoice with that reference, or `null`.

### Give a payer a permanent address

A static wallet is one address for one payer. It takes every asset of its network, and each payment to it becomes a deposit.

```php
use Cryptonly\Sdk\StaticWalletStatus;

$wallet = $cryptonly->staticWallets->create([
    'reference' => 'user_4821', // your identifier of the payer
    'network' => 'tron',
]);

if ($wallet['status'] === StaticWalletStatus::ACTIVE) {
    echo $wallet['address'];  // show it to the payer, with $wallet['assets']
}
$wallet['isNew'];             // false when the wallet existed already
```

`create` returns the wallet in use for this `reference` and `network`, or a new one, so it is safe to repeat and takes no `idempotencyKey`. Store the address instead of asking for it on every page view: writes are limited to 30 a minute. `customerId`, `metadata` and `webhookUrl` are ignored when the wallet exists already. An API key you already have needs the `staticWallets.create`, `staticWallets.list` and `staticWallets.manage` scopes added to it in the dashboard.

A payment arrives as a `deposit.statusChanged` webhook with the payer in `$deposit['staticWallet']['reference']`. Stop showing the address when `staticWallet.statusChanged` says `frozen`, `disabled` or `blocked`. Events can arrive late or out of order, so save `statusChangedAt` with the status and ignore an event with an older one. Otherwise a late `active` event can make you show an address that is closed:

```php
if ($event['event'] === EventType::STATIC_WALLET_STATUS_CHANGED) {
    $wallet = $event['data']['staticWallet'];
    $changedAt = $event['data']['statusChangedAt'];
    $db->prepare(
        'UPDATE static_wallets SET status = ?, status_changed_at = ?
         WHERE id = ? AND (status_changed_at IS NULL OR status_changed_at <= ?)'
    )->execute([$wallet['status'], $changedAt, $wallet['id'], $changedAt]);
}
```

## Retries and idempotency

Network failures, timeouts, `429` and `5xx` answers are sent again, up to `maxRetries` times, with a growing random wait. A `Retry-After` of up to a minute is honoured.

Every `POST` carries an `Idempotency-Key`, except `staticWallets->create`, which is safe to repeat without one. The API acts on a key once and answers a repeat within 24 hours with the stored response. The SDK generates the key. Pass your own when your process may crash and start the same operation again:

```php
$cryptonly->invoices->create($params, ['idempotencyKey' => 'create-invoice-' . $order->id]);
```

If a `POST` still fails without an answer (`getStatus() === 0`), the operation may have gone through. Send the same call again with the key the failed one carried, and the API acts once:

```php
use Cryptonly\Sdk\Exception\ApiException;

try {
    $cryptonly->withdrawals->create($params);
} catch (ApiException $e) {
    if ($e->getStatus() === 0) {
        $cryptonly->withdrawals->create($params, ['idempotencyKey' => $e->getIdempotencyKey()]);
    }
}
```

A `reference` is not a retry key. It is your identifier, unique within the account: a second invoice with the same `reference` is refused with `409 invoice.referenceTaken`, and `$e->getDetails()['existingId']` is the invoice that holds it. See [idempotency](https://docs.cryptonly.net/api-reference/idempotency/).

## Verify webhooks

Cryptonly signs each webhook with your account's signing key. Pass the raw request body, the `x-webhook-signature` header and the key to `Webhook::verify`:

```php
use Cryptonly\Sdk\EventType;
use Cryptonly\Sdk\Webhook;

$result = Webhook::verify(
    file_get_contents('php://input'),          // the raw body, not a decoded array
    $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? null,
    getenv('CRYPTONLY_WEBHOOK_SECRET')
);
if (!$result->ok) {
    http_response_code(401);
    exit;
}
if ($result->version !== 2) {
    exit; // see "Both formats" below
}

$event = $result->event;
if ($event['event'] === EventType::INVOICE_STATUS_CHANGED) {
    $invoice = $event['data']['invoice'];
    // $event['data']['previousStatus'] → $invoice['status'], $invoice['paid'], $invoice['currency']
}
http_response_code(200);
```

- `$event['id']` is the same on every retry of an event, and so is the body. Store the id and skip an event you already handled.
- The signature covers the time it was made. A webhook signed more than five minutes ago is refused with `timestamp_out_of_tolerance`; change the window with `['toleranceSeconds' => …]`.
- After you rotate the signing key in the dashboard, API v2 webhooks carry a signature of both keys for 24 hours. `Webhook::verify` accepts either, and takes an array when you want to accept several keys yourself.
- On failure, `$result->reason` is `missing_signature`, `invalid_signature`, `timestamp_out_of_tolerance` or `invalid_json` (constants on `WebhookVerification`).

The events are `invoice.statusChanged`, `deposit.statusChanged`, `staticWallet.statusChanged` and `withdrawal.statusChanged`. Their `data` holds `previousStatus` and the `invoice`, `deposit`, `staticWallet` or `withdrawal` exactly as the API returns it. `staticWallet.statusChanged` also has `statusChangedAt`. See [webhooks](https://docs.cryptonly.net/api-reference/webhooks/) for payloads and retries.

### Both formats

An invoice, deposit or withdrawal created through API v1 keeps sending API v1 webhooks for its whole life. `Webhook::verify` verifies those too and returns `version` 1 with the `envelope` (`event`, `data`, `timestamp`; amounts in it are numbers). While some of your resources were created through v1, handle both:

```php
if ($result->version === 2) {
    handleEvent($result->event);
} else {
    handleLegacy($result->envelope);
}
```

If a webhook did not reach you, `$cryptonly->events->list(['status' => 'failed'])` lists what was not delivered and `$cryptonly->events->resend($id)` sends one again.

## Errors

Every failed request throws a `Cryptonly\Sdk\Exception\ApiException`:

| Method | |
| --- | --- |
| `getStatus()` | HTTP status, or `0` when no response arrived (network failure, timeout). `getCode()` returns it too. |
| `getErrorCode()` | Stable error code, such as `withdrawal.insufficientBalance`. Branch on this. |
| `getMessage()` | Human-readable message. The wording can change. |
| `getFields()` | For `validation.failed`: the fields that failed, each `['field', 'code', 'message']`. |
| `getDetails()` | Data for handling the error, such as `['existingId' => …]` for a taken reference. |
| `getDocUrl()` | Where the error is documented. |
| `getRequestId()` | Include it when you contact support. |
| `getAttempts()` | How many times the request was sent. |
| `getIdempotencyKey()` | The `Idempotency-Key` a `POST` carried, yours or the generated one. |
| `getPath()`, `getBody()` | The request path and the parsed response body. |

```php
try {
    $cryptonly->withdrawals->create(['quoteId' => $quoteId]);
} catch (ApiException $e) {
    if ($e->getErrorCode() === 'withdrawal.insufficientBalance') {
        // top up, then quote again
    }
    throw $e;
}
```

A setting or argument that could never work (an empty API key, a timeout of `0`, an empty id) throws `Cryptonly\Sdk\Exception\InvalidArgumentException` before anything is sent. Both implement `Cryptonly\Sdk\Exception\CryptonlyException`. All codes are listed in the [error reference](https://docs.cryptonly.net/api-reference/errors/).

## Bundling into a plugin

A plugin for WordPress, WHMCS or another platform usually ships its dependencies inside its zip, and two plugins on one site may ship different versions of the SDK. `bin/bundle` copies the SDK into your plugin under your plugin's own namespace, so the copies never collide:

```bash
vendor/cryptonly/sdk/bin/bundle build/lib/cryptonly-sdk 'Acme\ShopPlugin\Vendor\CryptonlySdk'
```

```php
require __DIR__ . '/lib/cryptonly-sdk/autoload.php';

$cryptonly = new \Acme\ShopPlugin\Vendor\CryptonlySdk\CryptonlyClient([
    'apiKey' => $settings['api_key'],
    'appInfo' => ['name' => 'acme-shop', 'version' => ACME_SHOP_VERSION],
]);
```

For a WordPress plugin, add `--without-curl`: the copy then leaves out `CurlHttpClient`, which plugin reviews flag, and uses the WordPress HTTP API. The target directory must be new or empty.

## Contributing

Bug reports and pull requests are welcome on [GitHub](https://github.com/cryptonly-net/cryptonly-php-sdk). For larger changes, open an issue first. See [CONTRIBUTING.md](CONTRIBUTING.md) and, for vulnerabilities, [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE)
