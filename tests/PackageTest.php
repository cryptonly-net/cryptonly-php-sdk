<?php

declare(strict_types=1);

namespace Cryptonly\Sdk\Tests;

use Cryptonly\Sdk\Version;
use PHPUnit\Framework\TestCase;

final class PackageTest extends TestCase
{
    private const ROOT = __DIR__ . '/..';

    /**
     * @return list<string> Paths below src/, sorted.
     */
    private static function sources(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[] = \substr($file->getPathname(), \strlen(self::ROOT . '/src/'));
        }
        \sort($files);

        return $files;
    }

    public function testNamesTheVersionOfTheLatestChangelogEntry(): void
    {
        $changelog = (string) \file_get_contents(self::ROOT . '/CHANGELOG.md');
        self::assertSame(1, \preg_match('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $m));
        self::assertSame($m[1], Version::VERSION);
    }

    public function testLeavesTheVersionToTheGitTag(): void
    {
        $composer = \json_decode((string) \file_get_contents(self::ROOT . '/composer.json'), true);

        self::assertArrayNotHasKey('version', $composer);
        self::assertSame('cryptonly/sdk', $composer['name']);
        self::assertSame('>=7.4', $composer['require']['php'], 'no upper bound: the SDK installs on every newer PHP');
        // No other package: a plugin can bundle the SDK under its own namespace.
        self::assertSame(['php', 'ext-hash', 'ext-json'], \array_keys($composer['require']));
    }

    public function testHasThePublicClassesItDocuments(): void
    {
        self::assertSame([
            'CryptonlyClient.php',
            'DepositStatus.php',
            'EventType.php',
            'Exception/ApiException.php',
            'Exception/CryptonlyException.php',
            'Exception/InvalidArgumentException.php',
            'Http/CurlHttpClient.php',
            'Http/HttpClientInterface.php',
            'Http/Request.php',
            'Http/Response.php',
            'Http/Transport.php',
            'Http/TransportException.php',
            'Http/WordPressHttpClient.php',
            'InvoiceStatus.php',
            'Resource/AbstractResource.php',
            'Resource/Account.php',
            'Resource/Assets.php',
            'Resource/Balances.php',
            'Resource/Currencies.php',
            'Resource/Deposits.php',
            'Resource/Events.php',
            'Resource/Invoices.php',
            'Resource/StaticWallets.php',
            'Resource/Withdrawals.php',
            'Resource/X402Settlements.php',
            'StaticWalletStatus.php',
            'Types.php',
            'Version.php',
            'Webhook.php',
            'WebhookVerification.php',
            'WithdrawalStatus.php',
        ], self::sources());
    }

    /**
     * bin/bundle rewrites `Cryptonly\Sdk`; a doubled backslash in a string would slip past it, and so
     * would a class name built from pieces.
     */
    public function testNamesItsNamespaceOnlyInAFormTheBundlerRewrites(): void
    {
        foreach (self::sources() as $file) {
            $code = (string) \file_get_contents(self::ROOT . '/src/' . $file);
            self::assertStringNotContainsString('Cryptonly\\\\Sdk', $code, $file);
            self::assertStringStartsWith("<?php\n\ndeclare(strict_types=1);\n\nnamespace Cryptonly\\Sdk", $code, $file);
        }
    }

    public function testLoadsEveryClassWithoutComposer(): void
    {
        $classes = \array_map(
            static fn (string $file): string => 'Cryptonly\\Sdk\\' . \str_replace(['/', '.php'], ['\\', ''], $file),
            self::sources()
        );
        $script = 'require ' . \var_export(\realpath(self::ROOT . '/autoload.php'), true) . ';'
            . 'foreach (' . \var_export($classes, true) . ' as $c) {'
            . ' if (!class_exists($c) && !interface_exists($c)) { echo "missing $c"; exit(1); } }'
            . 'echo "ok";';
        $process = \proc_open([\PHP_BINARY, '-d', 'error_reporting=-1', '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = \stream_get_contents($pipes[1]) . \stream_get_contents($pipes[2]);
        \fclose($pipes[1]);
        \fclose($pipes[2]);

        self::assertSame(0, \proc_close($process), (string) $output);
        self::assertSame('ok', $output);
    }

    public function testTheDistributionLeavesOutWhatOnlyDevelopmentNeeds(): void
    {
        $attributes = (string) \file_get_contents(self::ROOT . '/.gitattributes');
        foreach (['/tests', '/scripts', '/.github', '/phpunit.xml.dist', '/phpstan.neon.dist'] as $path) {
            self::assertStringContainsString($path . ' export-ignore', $attributes);
        }
        foreach (['/src', '/bin', '/autoload.php', '/LICENSE', '/README.md', '/CHANGELOG.md'] as $kept) {
            self::assertStringNotContainsString($kept . ' export-ignore', $attributes);
        }
    }
}
