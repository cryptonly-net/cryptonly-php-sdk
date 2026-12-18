# Live check

`LiveApiTest` runs the SDK against a real Cryptonly API: the account, currencies, assets and balances; an invoice created once under an idempotency key, its reference refused a second time, found, listed page by page and cancelled; its events listed and one resent; validation errors, a 404 and an unknown key. It is skipped unless `CRYPTONLY_IT_API_KEY` is set, and never runs in CI.

Use a sandbox key, or a key of a local API. The key needs every scope the dashboard offers.

```bash
export CRYPTONLY_IT_API_KEY=...
scripts/test.sh integration          # on PHP 7.4 and on the newest PHP
```

| Variable | |
| --- | --- |
| `CRYPTONLY_IT_API_KEY` | Required. |
| `CRYPTONLY_IT_BASE_URL` | Another API host. Defaults to the sandbox. Inside the container the host machine is `host.docker.internal`. |
| `CRYPTONLY_IT_CURRENCY` | Currency of the test invoices. Defaults to `EUR`. |
| `CRYPTONLY_IT_WEBHOOK_URL`, `CRYPTONLY_IT_WEBHOOK_KEY`, `CRYPTONLY_IT_RECEIVER_PORT` | Also check the webhooks: the invoices are created with this webhook address, a receiver listens on the port (published on the host), and every webhook it gets is verified with the account's signing key. The address must be HTTPS and reach the port, through a tunnel or a local proxy. |
| `CRYPTONLY_IT_PAY_URL`, `CRYPTONLY_IT_PAY_BODY` | Also pay an invoice: the test POSTs `{"invoiceId", "outcome": "paid"}`, merged into the JSON object in `CRYPTONLY_IT_PAY_BODY`, to a URL of a test environment that pays it, then checks the payment's fees and its webhook. |

The invoices carry the reference `php-sdk-it-<time>-<random>` and expire after 30 minutes.
