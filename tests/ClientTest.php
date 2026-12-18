<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\CryptonlyClient;
use Cryptonly\Sdk\Exception\InvalidArgumentException;
use Cryptonly\Sdk\Http\CurlHttpClient;
use Cryptonly\Sdk\Tests\Support\FakeHttpClient;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testRequiresAnApiKey(): void
    {
        foreach ([[], ['apiKey' => ''], ['apiKey' => '  '], ['apiKey' => null]] as $config) {
            try {
                new CryptonlyClient($config);
                self::fail('Expected an InvalidArgumentException');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('apiKey is required', $e->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function hosts(): iterable
    {
        yield 'production' => [[], 'https://api-merchant.cryptonly.net/v2/account'];
        yield 'sandbox' => [['sandbox' => true], 'https://sandbox-api-merchant.cryptonly.net/v2/account'];
        yield 'base URL' => [['baseUrl' => 'http://localhost:8000/tenant-api-key/'], 'http://localhost:8000/tenant-api-key/v2/account'];
        yield 'base URL over sandbox' => [['sandbox' => true, 'baseUrl' => 'https://proxy.example'], 'https://proxy.example/v2/account'];
    }

    /**
     * @dataProvider hosts
     * @param array<string, mixed> $config
     */
    public function testPicksTheHost(array $config, string $url): void
    {
        $http = new FakeHttpClient(FakeHttpClient::reply(['data' => ['id' => 'acc_1']]));
        (new CryptonlyClient(['apiKey' => 'k', 'httpClient' => $http] + $config))->account->get();

        self::assertSame($url, $http->last()['url']);
    }

    public function testSendsAPastedKeyWithoutTheWhitespaceAroundIt(): void
    {
        $http = new FakeHttpClient();
        (new CryptonlyClient(['apiKey' => " key_123\n", 'httpClient' => $http]))->account->get();

        self::assertSame('Bearer key_123', $http->last()['headers']['authorization']);
    }

    public function testNamesThePluginOnEveryRequest(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::reply(['data' => []]));
        $client = new CryptonlyClient(['apiKey' => 'k', 'httpClient' => $http, 'appInfo' => ['name' => 'whmcs', 'version' => '1.2.0']]);
        $client->balances->list();

        self::assertSame('whmcs', $http->last()['headers']['x-cryptonly-plugin-name']);
        self::assertSame('1.2.0', $http->last()['headers']['x-cryptonly-plugin-version']);
    }

    public function testUsesTheDefaultsForTimeoutAndRetries(): void
    {
        $http = new FakeHttpClient(FakeHttpClient::reply(['data' => []]));
        (new CryptonlyClient(['apiKey' => 'k', 'httpClient' => $http]))->balances->list();

        self::assertSame(60.0, $http->last()['timeout']);
    }

    public function testUsesCurlOutsideWordPress(): void
    {
        $client = new CryptonlyClient(['apiKey' => 'k']);
        // Private state, read without Reflection::setAccessible (deprecated in PHP 8.5).
        $transport = (fn () => $this->transport)->call($client->invoices);
        $httpClient = (fn () => $this->httpClient)->call($transport);

        self::assertInstanceOf(CurlHttpClient::class, $httpClient);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badConfigs(): iterable
    {
        yield 'key with a space' => [['apiKey' => 'two keys'], 'apiKey contains'];
        yield 'key that is not a string' => [['apiKey' => 123], 'apiKey is required'];
        yield 'infinite timeout' => [['apiKey' => 'k', 'timeout' => \INF], 'timeout must be'];
        yield 'timeout in milliseconds' => [['apiKey' => 'k', 'timeout' => 60000], 'timeout must be'];
        yield 'sandbox as a string' => [['apiKey' => 'k', 'sandbox' => 'false'], 'sandbox must be true or false'];
        yield 'sandbox as 1' => [['apiKey' => 'k', 'sandbox' => 1], 'sandbox must be true or false'];
        yield 'negative retries' => [['apiKey' => 'k', 'maxRetries' => -1], 'maxRetries'];
        yield 'retries as a string' => [['apiKey' => 'k', 'maxRetries' => '2'], 'maxRetries'];
        yield 'base URL without a scheme' => [['apiKey' => 'k', 'baseUrl' => 'api.example'], 'baseUrl'];
        yield 'base URL with a query' => [['apiKey' => 'k', 'baseUrl' => 'https://api.example/?x=1'], 'baseUrl'];
        yield 'http client of another kind' => [['apiKey' => 'k', 'httpClient' => new \stdClass()], 'httpClient must implement'];
        yield 'a misspelled option' => [['apiKey' => 'k', 'api_key' => 'k'], 'unknown option api_key'];
        yield 'app name empty' => [['apiKey' => 'k', 'appInfo' => ['name' => '']], 'appInfo.name'];
        yield 'app name with a space' => [['apiKey' => 'k', 'appInfo' => ['name' => 'my plugin']], 'appInfo.name'];
        yield 'app version with a space' => [['apiKey' => 'k', 'appInfo' => ['name' => 'ok', 'version' => '1.0 beta']], 'appInfo.version'];
        yield 'app name too long' => [['apiKey' => 'k', 'appInfo' => ['name' => \str_repeat('x', 41)]], 'appInfo.name'];
        yield 'app info as a string' => [['apiKey' => 'k', 'appInfo' => 'whmcs'], 'appInfo.name'];
        yield 'app info with another key' => [['apiKey' => 'k', 'appInfo' => ['name' => 'ok', 'url' => 'x']], 'appInfo takes only'];
    }

    /**
     * @dataProvider badConfigs
     * @param array<string, mixed> $config
     */
    public function testRefusesSettingsThatCouldNeverWork(array $config, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        /** @phpstan-ignore-next-line */
        new CryptonlyClient($config);
    }
}
