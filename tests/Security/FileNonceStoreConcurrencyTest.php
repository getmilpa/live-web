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

use PHPUnit\Framework\TestCase;

/** Independent PHP processes race one token and then add their own distinct tokens. */
final class FileNonceStoreConcurrencyTest extends TestCase
{
    public function testOneWinnerAndNoLostWritesAcrossAtomicReplacements(): void
    {
        $dir = sys_get_temp_dir() . '/milpa-nonce-race-' . bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $journal = $dir . '/nonces.json';
        $children = [];
        $worker = <<<'PHP'
            require $argv[1];
            $store = new \Milpa\Live\Security\FileNonceStore($argv[2], static fn (): int => 100);
            echo "ready\n";
            if (fgets(STDIN) !== "go\n") {
                exit(2);
            }
            $won = $store->consume('shared', 300);
            if (!$store->consume($argv[3], 300) || $store->consume('shared', 300)) {
                exit(3);
            }
            echo $won ? "first\n" : "replay\n";
            PHP;
        $expected = ['shared' => 300];
        try {
            for ($i = 0; $i < 8; ++$i) {
                $name = 'worker-' . $i;
                $expected[$name] = 300;
                $process = proc_open(
                    [PHP_BINARY, '-r', $worker, \dirname(__DIR__, 2) . '/vendor/autoload.php', $journal, $name],
                    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
                    $pipes,
                );
                self::assertIsResource($process);
                $children[] = [$process, $pipes];
                stream_set_timeout($pipes[1], 15);
                self::assertSame("ready\n", fgets($pipes[1]));
            }

            foreach ($children as [, $pipes]) {
                self::assertSame(3, fwrite($pipes[0], "go\n"));
                fclose($pipes[0]);
            }
            $won = 0;
            foreach ($children as [$process, $pipes]) {
                $result = fgets($pipes[1]);
                self::assertContains($result, ["first\n", "replay\n"]);
                $won += (int) ($result === "first\n");
                self::assertSame('', stream_get_contents($pipes[2]));
                fclose($pipes[1]);
                fclose($pipes[2]);
                self::assertSame(0, proc_close($process));
            }
            self::assertSame(1, $won);
            $actual = json_decode((string) file_get_contents($journal), true, flags: JSON_THROW_ON_ERROR);
            ksort($actual);
            self::assertSame($expected, $actual);
            self::assertSame(['.', '..', 'nonces.json'], scandir($dir));
        } finally {
            foreach ($children as [$process, $pipes]) {
                if (\is_resource($process)) {
                    proc_terminate($process);
                    foreach ($pipes as $pipe) {
                        if (\is_resource($pipe)) {
                            fclose($pipe);
                        }
                    }
                    proc_close($process);
                }
            }
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    unlink($dir . '/' . $entry);
                }
            }
            rmdir($dir);
        }
    }
}
