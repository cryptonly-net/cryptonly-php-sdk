# Changelog

All notable changes to `cryptonly/sdk` are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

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
