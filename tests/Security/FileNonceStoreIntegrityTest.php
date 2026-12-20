<?php

/**
 * This file is part of Milpa Live Web — the HTTP/HTML transport layer (security, transport, rendering) of the Milpa PHP framework live component system.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/live-web
 */

declare(strict_types=1);

namespace Milpa\Live\Tests\Security;

use Milpa\Live\Security\FileNonceStore;
use Milpa\Live\Tests\Fixtures\NonceJournalFaults;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/** A spent nonce can never become fresh because a read or a replacement failed. */
final class FileNonceStoreIntegrityTest extends TestCase
{
    private string $dir;
    private string $path;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/milpa-journal-' . bin2hex(random_bytes(8));
        mkdir($this->dir, 0700);
        $this->path = $this->dir . '/nonces.json';
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            /** @var \SplFileInfo $entry */
            $entry->isLink() || !$entry->isDir() ? unlink($entry->getPathname()) : rmdir($entry->getPathname());
        }
        rmdir($this->dir);
    }

    /** @return iterable<string, array{string}> */
    public static function damaged(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ["\n "];
        yield 'truncated' => ['{"spent":'];
        yield 'bad bytes' => ["{\"bad\xff\":300}"];
        yield 'scalar' => ['1'];
        yield 'null' => ['null'];
        yield 'list' => ['[]'];
        yield 'non-empty list' => ['[300]'];
        yield 'missing expiry' => ['{"spent":null}'];
        yield 'boolean' => ['{"spent":true}'];
        yield 'numeric string' => ['{"spent":"300"}'];
        yield 'float' => ['{"spent":300.0}'];
        yield 'overflow' => ['{"spent":9223372036854775808}'];
        yield 'zero' => ['{"spent":0}'];
        yield 'negative' => ['{"spent":-1}'];
        yield 'object' => ['{"spent":{}}'];
        yield 'duplicate key' => ['{"spent":300,"sp\u0065nt":1}'];
    }

    #[DataProvider('damaged')]
    public function testDamageIsNeverReinterpretedAsAnEmptyJournal(string $bytes): void
    {
        file_put_contents($this->path, $bytes);
        $this->assertPreservedAfterFailure($bytes);
    }

    public function testRejectsLinksDirectoriesAndUnreadableFilesWithoutWritingThroughThem(): void
    {
        $target = $this->dir . '/untouched';
        $bytes = '{"spent":300}';
        file_put_contents($target, $bytes);
        symlink($target, $this->path);
        $this->reject($this->path);
        self::assertSame($target, readlink($this->path));
        unlink($this->path);

        symlink($target . '.missing', $this->path);
        $this->reject($this->path);
        self::assertFileDoesNotExist($target . '.missing');
        unlink($this->path);

        link($target, $this->path);
        $this->assertPreservedAfterFailure($bytes);
        self::assertSame(fileinode($target), fileinode($this->path));
        unlink($this->path);
        self::assertSame($bytes, file_get_contents($target));

        mkdir($this->path);
        $this->reject($this->path);
        self::assertDirectoryExists($this->path);
        rmdir($this->path);

        file_put_contents($this->path, $bytes);
        chmod($this->path, 0000);
        $this->reject($this->path);
        chmod($this->path, 0600);
        self::assertSame($bytes, file_get_contents($this->path));
    }

    public function testRejectsLinkedAncestorsBeforeCreatingAnything(): void
    {
        mkdir($this->dir . '/real');
        symlink($this->dir . '/real', $this->dir . '/link');
        $this->reject($this->dir . '/link/nonces.json');
        $this->reject($this->dir . '/link/nested/nonces.json');
        self::assertSame(['.', '..'], scandir($this->dir . '/real'));
    }

    public function testAStaleRequestPrunesToAnObjectAndNeverSpendsANonce(): void
    {
        $path = $this->dir . '/new/nonces.json';
        $now = 100;
        $store = new FileNonceStore($path, static function () use (&$now): int {
            return $now;
        });

        $previous = umask(0000);
        try {
            self::assertTrue($store->consume('0', 200));
            self::assertSame(0000, umask());
            self::assertSame('{"0":200}', file_get_contents($path));
            self::assertSame(0600, fileperms($path) & 0777);
            self::assertSame(0700, fileperms(\dirname($path)) & 0777);
            self::assertTrue($store->consume('a/"\\b', 200));
            self::assertFalse($store->consume('a/"\\b', 200));
            $now = 200;
            self::assertFalse($store->consume('old', 200));
            self::assertSame('{}', file_get_contents($path));
            self::assertTrue($store->consume('0', 201));
            self::assertSame(['.', '..', 'nonces.json'], scandir(\dirname($path)));
        } finally {
            umask($previous);
        }
    }

    public function testAnUnexpectedJournalAppearingBeforePublicationIsNotOverwritten(): void
    {
        $store = new FileNonceStore($this->path, function (): int {
            file_put_contents($this->path, '{"prior":300}');

            return 100;
        });

        try {
            $store->consume('new', 300);
            self::fail('The journal changed while the directory was locked.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('nonce journal', $error->getMessage());
        }
        self::assertSame('{"prior":300}', file_get_contents($this->path));
        self::assertSame(['.', '..', 'nonces.json'], scandir($this->dir));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testFailedPublicationPreservesThePriorGenerationAndReleasesTheLock(): void
    {
        require \dirname(__DIR__) . '/Fixtures/NonceJournalFaults.php';
        $bytes = '{"spent":300}';
        file_put_contents($this->path, $bytes);
        $previous = umask(0022);
        try {
            foreach (['read', 'short read', 'create', 'permissions', 'short write', 'flush', 'sync', 'replace stage', 'rename'] as $fault) {
                NonceJournalFaults::$fault = $fault;
                $this->assertPreservedAfterFailure($bytes);
                self::assertSame(0022, umask(), $fault);
                self::assertSame(['.', '..', 'nonces.json'], scandir($this->dir), $fault);
            }
            NonceJournalFaults::$fault = '';
            $store = new FileNonceStore($this->path, static fn (): int => 100);
            self::assertFalse($store->consume('spent', 300));
            self::assertTrue($store->consume('next', 300));
        } finally {
            umask($previous);
        }
    }

    private function assertPreservedAfterFailure(string $bytes): void
    {
        $inode = fileinode($this->path);
        $this->reject($this->path);
        clearstatcache();
        self::assertSame($inode, fileinode($this->path));
        self::assertSame($bytes, file_get_contents($this->path));
    }

    private function reject(string $path): void
    {
        try {
            (new FileNonceStore($path, static fn (): int => 100))->consume('next', 300);
            self::fail('An unsafe journal must stop the request.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('nonce journal', $error->getMessage());
        }
    }
}
