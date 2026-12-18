<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use PHPUnit\Framework\TestCase;

/**
 * bin/bundle makes a copy that works under the plugin's namespace, next to the original.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class BundleTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = \sys_get_temp_dir() . '/cryptonly-bundle-' . \bin2hex(\random_bytes(4));
    }

    protected function tearDown(): void
    {
        if (!\is_dir($this->dir)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? \rmdir($file->getPathname()) : \unlink($file->getPathname());
        }
        \rmdir($this->dir);
    }

    /**
     * @return array{int, string}
     */
    private function bundle(string ...$args): array
    {
        $command = \array_merge(['bash', \dirname(__DIR__) . '/bin/bundle'], $args);
        $process = \proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = \stream_get_contents($pipes[1]) . \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        return [\proc_close($process), (string) $output];
    }

    /**
     * @return list<string>
     */
    private function files(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = \substr($file->getPathname(), \strlen($root) + 1);
        }
        \sort($files);

        return $files;
    }

    public function testTheCopyWorksUnderThePluginNamespaceNextToTheOriginal(): void
    {
        [$code, $output] = $this->bundle($this->dir, 'Acme\Shop\Vendor\CryptonlySdk');
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('as Acme\Shop\Vendor\CryptonlySdk', $output);

        foreach ($this->files($this->dir) as $file) {
            self::assertStringNotContainsString('Cryptonly\Sdk', (string) \file_get_contents($this->dir . '/' . $file), $file);
        }
        self::assertContains('LICENSE', $this->files($this->dir));
        self::assertContains('src/Http/CurlHttpClient.php', $this->files($this->dir));

        require $this->dir . '/autoload.php';
        $prefix = 'Acme\Shop\Vendor\CryptonlySdk';

        eval('namespace Acme\Shop\Test; class Fake implements \\' . $prefix . '\Http\HttpClientInterface {
            public array $urls = [];
            public function send(\\' . $prefix . '\Http\Request $request): \\' . $prefix . '\Http\Response {
                $this->urls[] = $request->getUrl();
                return new \\' . $prefix . '\Http\Response(200, [], \'{"data":{"id":"inv_1","status":"paid"}}\');
            }
        }');
        $fakeClass = 'Acme\Shop\Test\Fake';
        $fake = new $fakeClass();
        $clientClass = $prefix . '\CryptonlyClient';
        $client = new $clientClass(['apiKey' => 'k', 'httpClient' => $fake, 'baseUrl' => 'https://api.example']);
        self::assertSame(['id' => 'inv_1', 'status' => 'paid'], $client->invoices->get('inv_1'));
        self::assertSame(['https://api.example/v2/invoices/inv_1'], $fake->urls);

        $webhookClass = $prefix . '\Webhook';
        $body = '{"id":"evt_1","event":"invoice.statusChanged","apiVersion":2,"test":false,"createdAt":"x","data":{}}';
        $t = \time();
        $result = $webhookClass::verify($body, 't=' . $t . ',v1=' . \hash_hmac('sha256', $t . '.' . $body, 'key'), 'key');
        self::assertTrue($result->ok);
        self::assertInstanceOf($prefix . '\WebhookVerification', $result);

        // The original, loaded by Composer, is a different class.
        self::assertNotSame(\get_class($client), \Cryptonly\Sdk\CryptonlyClient::class);
        self::assertTrue(\Cryptonly\Sdk\Webhook::verify($body, 't=' . $t . ',v1=' . \hash_hmac('sha256', $t . '.' . $body, 'key'), 'key')->ok);
    }

    public function testLeavesCurlOutForWordPress(): void
    {
        [$code, $output] = $this->bundle('--without-curl', $this->dir, 'Acme\WpPlugin\Sdk');
        self::assertSame(0, $code, $output);

        $files = $this->files($this->dir);
        self::assertNotContains('src/Http/CurlHttpClient.php', $files);
        self::assertContains('src/Http/WordPressHttpClient.php', $files);
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('/\bcurl_[a-z_]+\s*\(/', (string) \file_get_contents($this->dir . '/' . $file), $file);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPrefixes(): iterable
    {
        yield 'the SDK namespace' => ['Cryptonly\Sdk'];
        yield 'inside the SDK namespace' => ['Cryptonly\Sdk\Copy'];
        yield 'not a namespace' => ['Acme Shop'];
        yield 'leading backslash' => ['\Acme\Sdk'];
        yield 'trailing backslash' => ['Acme\Sdk\\'];
        yield 'starts with a digit' => ['1Acme'];
    }

    /**
     * @dataProvider badPrefixes
     */
    public function testRefusesAPrefixThatCannotWork(string $prefix): void
    {
        [$code] = $this->bundle($this->dir, $prefix);

        self::assertSame(2, $code);
        self::assertDirectoryDoesNotExist($this->dir);
    }

    public function testRefusesATargetThatIsNotEmpty(): void
    {
        \mkdir($this->dir);
        \file_put_contents($this->dir . '/old.php', '<?php');
        [$code, $output] = $this->bundle($this->dir, 'Acme\Sdk');

        self::assertSame(1, $code);
        self::assertStringContainsString('is not empty', $output);
    }
}
