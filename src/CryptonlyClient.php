<?php

declare(strict_types=1);

namespace Cryptonly\Sdk;

use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Http\CurlHttpClient;
use Cryptonly\Sdk\Http\HttpClientInterface;
use Cryptonly\Sdk\Http\Transport;
use Cryptonly\Sdk\Http\WordPressHttpClient;
use Cryptonly\Sdk\Resource\Account;
use Cryptonly\Sdk\Resource\Assets;
use Cryptonly\Sdk\Resource\Balances;
use Cryptonly\Sdk\Resource\Currencies;
use Cryptonly\Sdk\Resource\Deposits;
use Cryptonly\Sdk\Resource\Events;
use Cryptonly\Sdk\Resource\Invoices;
use Cryptonly\Sdk\Resource\StaticWallets;
use Cryptonly\Sdk\Resource\Withdrawals;
use Cryptonly\Sdk\Resource\X402Settlements;

/**
 * Client of the Cryptonly merchant API v2.
 *
 * ```php
 * $cryptonly = new \Cryptonly\Sdk\CryptonlyClient(['apiKey' => getenv('CRYPTONLY_API_KEY')]);
 * $invoice = $cryptonly->invoices->create([
 *     'amount' => '49.90',
 *     'currency' => 'USD',
 *     'reference' => 'order-1001',
 * ]);
 * ```
 *
 * @phpstan-type ClientConfig array{
 *     apiKey: string,
 *     sandbox?: bool,
 *     baseUrl?: string|null,
 *     timeout?: int|float,
 *     maxRetries?: int,
 *     appInfo?: array{name: string, version?: string}|null,
 *     httpClient?: HttpClientInterface|null
 * }
 */
final class CryptonlyClient
{
    /** Production merchant API host. */
    public const MERCHANT_API_BASE_URL = 'https://api-merchant.cryptonly.net';

    /** Sandbox merchant API host: test networks, no real funds. */
    public const SANDBOX_MERCHANT_API_BASE_URL = 'https://sandbox-api-merchant.cryptonly.net';

    /** Seconds one attempt may take. */
    public const DEFAULT_TIMEOUT = 60;

    public const DEFAULT_MAX_RETRIES = 2;

    private const OPTIONS = ['apiKey', 'sandbox', 'baseUrl', 'timeout', 'maxRetries', 'appInfo', 'httpClient'];

    public Invoices $invoices;

    public Deposits $deposits;

    public StaticWallets $staticWallets;

    public Withdrawals $withdrawals;

    public Balances $balances;

    public Assets $assets;

    public Currencies $currencies;

    public Account $account;

    public Events $events;

    public X402Settlements $x402Settlements;

    /**
     * @param ClientConfig $config
     *   - `apiKey`: API key of one account, from Accounts → Settings → Security in the dashboard.
     *   - `sandbox`: use the sandbox host (test networks, no real funds). Ignored when `baseUrl` is set.
     *   - `baseUrl`: another API host, without a trailing path.
     *   - `timeout`: seconds one attempt may take. Defaults to 60.
     *   - `maxRetries`: how many times a failed request is sent again: network failures,
     *     timeouts, 429 and 5xx. Defaults to 2; 0 turns retries off.
     *   - `appInfo`: `['name' => …, 'version' => …]` of the plugin or app you build on the SDK. It is
     *     sent with every request and lets Cryptonly support see which integration made a call.
     *   - `httpClient`: sends the requests. Defaults to WordPressHttpClient inside WordPress and to
     *     CurlHttpClient elsewhere.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(array $config)
    {
        $unknown = \array_diff(\array_keys($config), self::OPTIONS);
        if ($unknown !== []) {
            throw new InvalidArgumentException('Cryptonly: unknown option ' . \implode(', ', $unknown));
        }

        $apiKey = Transport::normalizeApiKey($config['apiKey'] ?? null);

        $sandbox = $config['sandbox'] ?? false;
        if (!\is_bool($sandbox)) {
            throw new InvalidArgumentException('Cryptonly: sandbox must be true or false');
        }

        $baseUrl = $config['baseUrl'] ?? null;
        if ($baseUrl === null) {
            $baseUrl = $sandbox ? self::SANDBOX_MERCHANT_API_BASE_URL : self::MERCHANT_API_BASE_URL;
        } elseif (!\is_string($baseUrl) || \preg_match('#^https?://[^/?\#\s]+(/[^?\#\s]*)?\z#i', \trim($baseUrl)) !== 1) {
            throw new InvalidArgumentException('Cryptonly: baseUrl must be an http(s) URL without a query');
        }

        $timeout = $config['timeout'] ?? self::DEFAULT_TIMEOUT;
        Transport::assertTimeout($timeout);

        $maxRetries = $config['maxRetries'] ?? self::DEFAULT_MAX_RETRIES;
        if (!\is_int($maxRetries) || $maxRetries < 0) {
            throw new InvalidArgumentException('Cryptonly: maxRetries must be 0 or a positive integer');
        }

        $httpClient = $config['httpClient'] ?? null;
        if ($httpClient !== null && !$httpClient instanceof HttpClientInterface) {
            throw new InvalidArgumentException('Cryptonly: httpClient must implement ' . HttpClientInterface::class);
        }

        $transport = new Transport(
            \trim($baseUrl),
            $apiKey,
            (float) $timeout,
            $maxRetries,
            $httpClient ?? self::defaultHttpClient(),
            Transport::normalizeAppInfo($config['appInfo'] ?? null)
        );

        $this->invoices = new Invoices($transport);
        $this->deposits = new Deposits($transport);
        $this->staticWallets = new StaticWallets($transport);
        $this->withdrawals = new Withdrawals($transport);
        $this->balances = new Balances($transport);
        $this->assets = new Assets($transport);
        $this->currencies = new Currencies($transport);
        $this->account = new Account($transport);
        $this->events = new Events($transport);
        $this->x402Settlements = new X402Settlements($transport);
    }

    private static function defaultHttpClient(): HttpClientInterface
    {
        // Inside WordPress its HTTP API honours the site's proxy and certificate settings.
        if (\function_exists('wp_remote_request')) {
            return new WordPressHttpClient();
        }

        return new CurlHttpClient();
    }
}
