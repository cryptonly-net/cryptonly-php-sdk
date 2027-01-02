# Changelog

All notable changes to `cryptonly/sdk` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.8.1] - 2027-01-02

### Fixed

- `listAll` throws `ApiException` when the API returns the same cursor twice in a row. Before, the loop never ended.
- `Webhook::verify` throws `InvalidArgumentException` when `toleranceSeconds` is not a number, `NAN` or negative. Before, `NAN` turned off the check of the webhook's age; the signature was still checked.
- `.` and `..` are refused as an id. Before, they changed the path of the request.

## [1.8.0] - 2027-01-02

### Added

- `suspended` status of a withdrawal: it is held for a compliance review before it is sent, and ends in `processing` or `failed`.
- `statusReason` on a withdrawal: `complianceReview` while it is `suspended`, `complianceRejected` when the review rejected it.

### Changed

- Documentation only: a `suspended` deposit is being reviewed and is **not final**. It ends in `completed`, or in `failed` with `statusReason` `complianceRejected`. The API works this way with every version of the SDK. If your code treats a `suspended` deposit as final, update it.

## [1.7.2] - 2026-12-30

### Changed

- No code changes. The package is published again from a new repository, so versions 1.0.0 to 1.7.1 can no longer be installed. If your `composer.lock` has one of them, run `composer update cryptonly/sdk`.

## [1.7.1] - 2026-12-29

### Changed

- README: the error code before business verification is approved is now `merchant.fullAccessRequired` (was `tenant.fullAccessRequired`), and a blocked organization gets `merchant.blocked` (was `tenant.blocked`). The API returns the new codes to every version of the SDK. If your code compares these codes, update it.

## [1.7.0] - 2026-12-27

### Added

- `staticWallets`: permanent addresses that take every payment of one payer. `create`, `get`, `list`, `listAll`, `update`, `disable` and `enable`, with the `StaticWallet` type and the constants of `StaticWalletStatus`.
- `staticWallets->create` returns the wallet in use for the `reference` and `network`, or a new one, and says which in `isNew`. It sends no `Idempotency-Key`, because the call is safe to repeat, and refuses the `idempotencyKey` option.
- The `staticWallet.statusChanged` webhook (`EventType::STATIC_WALLET_STATUS_CHANGED`). Its `data` has `previousStatus`, `statusChangedAt` and `staticWallet`. Events can arrive out of order: ignore one with an older `statusChangedAt` than you saved.
- `staticWallet` in the `Deposit` type: the `id` and `reference` of the wallet the payment arrived on, or `null`. The first event of such a deposit has `previousStatus` `null`. One below the minimum is `failed` with the `statusReason` `belowMinimum`; a `suspended` one has the `statusReason` `null`.
- `staticWalletId` and `customerId` as filters of `deposits->list` and `deposits->listAll`.

## [1.6.0] - 2026-12-26

### Added

- `'avalanche'` in the `Network` type: AVAX, USDT and USDC on the Avalanche C-Chain. USDT and USDC are the native tokens; transfers of bridged USDT.e or USDC.e are not credited.

## [1.5.0] - 2026-12-24

### Added

- `requestedNetwork` in the `Deposit` type: the network you requested, when the customer sent the asset on another EVM network and the payment was credited there. `network` is then where it arrived. `null` on every other deposit.

## [1.4.0] - 2026-12-20

### Added

- `'polygon'` in the `Network` type: USDT and USDC on Polygon PoS. USDC is Circle's native token; a transfer of bridged USDC.e is not credited.
- `'arbitrum'` in the `Network` type, ahead of Arbitrum support. The API does not return it yet; the type has it so code built on this version handles Arbitrum when it arrives.

## [1.3.0] - 2026-12-19

### Added

- `underpaymentTolerance` in the `Invoice` and `Account` types: how much less than its amount an invoice may receive and still be `paid`, as a fraction (`"0.001"` is 0.1%). The merchant sets it for the account in the dashboard, from 0 to 5%; each invoice keeps the value it was created with. Until now it was 0.1% for everyone, and that stays the default.

## [1.2.0] - 2026-12-19

### Added

- Invoice status `partially_paid_waiting` (`InvoiceStatus::PARTIALLY_PAID_WAITING`): less than the amount arrived and the customer can pay the rest on the same payment page until `expiresAt`. An invoice paid that way lists every payment in `payments`. `partially_paid` stays final: the invoice expired with part of it paid.
- `InvoiceStatus::isPayable($invoice)`: whether the customer can still pay, for the first time or the rest.

### Changed

- `payments` of an invoice lists the payments that were received (`completed`, and `suspended` while held for review). Payments the customer started and did not send are no longer listed.
- `InvoiceStatus::isPaymentSettled()` is false for `partially_paid_waiting`: handle that status before you treat an underpayment as final.

## [1.1.0] - 2026-12-18

### Added

- `paidBy` on a payment's `conversion.commission` (in the `Conversion` type): `customer` when the customer paid the auto-conversion commission on top of the invoice, `merchant` otherwise. A customer who pays the commission (`commissionPaidBy`, or the account setting) now pays the auto-conversion commission too, so the invoice amount is converted in full.
- `expectedBreakdown.conversionCommission` on a payment: the part of `expected` added for that commission, `"0"` when there is none.

### Removed

- `fees.commission.stablecoinRate` in the `Account` type. The API no longer has a separate rate for USDT and USDC: one commission rate applies to every asset.

## [1.0.0] - 2026-12-18

First release. It calls [API v2](https://docs.cryptonly.net/api-reference/) and covers what the TypeScript SDK `@cryptonly/sdk` 2.0.0 covers.

### Added

- `CryptonlyClient` with `invoices`, `deposits`, `withdrawals`, `balances`, `assets`, `currencies`, `account`, `events` and `x402Settlements`.
- `listAll()` on every list, a generator that fetches page after page as you loop, and `invoices->findByReference()`.
- Retries: network failures, timeouts, `429` and `5xx` are sent again, up to `maxRetries` (default 2). Every POST carries an `Idempotency-Key`, yours through `['idempotencyKey' => …]` or a generated one; a failed call reports it in `ApiException::getIdempotencyKey()`, so it can be repeated safely.
- `ApiException` with the error `code`, `fields`, `details`, `docUrl`, `requestId`, `attempts` and `idempotencyKey`.
- `Webhook::verify()`: verifies API v2 webhooks (`t=…,v1=…`, with a five-minute tolerance and several keys) and API v1 webhooks, and says which format it was.
- `appInfo` (`name`, `version`): names the plugin or app built on the SDK. It is sent as `x-cryptonly-plugin-name` and `x-cryptonly-plugin-version`, and the SDK's own version as `x-cryptonly-php-sdk-version`.
- Two HTTP clients: `CurlHttpClient`, and `WordPressHttpClient` (the WordPress HTTP API), used by default inside WordPress. Implement `HttpClientInterface` to use another.
- `bin/bundle`: copies the SDK into a plugin under the plugin's own namespace.
- PHP 7.4 and later, with no other package required.
