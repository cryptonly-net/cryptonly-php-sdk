# Test fixtures

`webhook-vectors.json` holds webhooks signed with a test key, each with the verdict that `verifyWebhook` of `@cryptonly/sdk` 2.0.0 (the TypeScript SDK) gives on it. `WebhookVectorsTest` checks that `Webhook::verify` gives the same verdict, so the two SDKs accept and refuse the same webhooks.

The API v2 bodies are `invoice.statusChanged` webhooks exactly as a local Cryptonly API sent them during an end-to-end run of the Medusa plugin, one per payment case: paid, overpaid, underpaid, failed and expired, with the commission paid by the merchant or by the customer, in a stablecoin and in a native coin. Each body is checked signed, with a rotated key, with another key, changed, signed an hour ago, and with an API v1 signature. Bodies are base64, so bytes that are not valid UTF-8 survive.

The ids, addresses and `sim:` transaction hashes belong to that local run and to nothing real. The keys are test keys.

`server.php` is the router of the PHP built-in server that `CurlHttpClientTest` sends real requests to.
