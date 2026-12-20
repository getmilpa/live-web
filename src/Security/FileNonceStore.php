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

namespace Milpa\Live\Security;

use Milpa\Live\Contracts\Security\NonceStoreInterface;

/**
 * A JSON object of nonce-to-expiry pairs. Use a trusted local directory on a filesystem
 * supporting directory locks and atomic same-directory rename. All writers must share
 * this locking protocol. The directory inode remains stable across journal replacements.
 *
 * Drain writers using the old per-file lock before switching protocols. A worker
 * holding the replaced file would otherwise be locking a different inode. The
 * directory lock also serializes unrelated journals in the same directory.
 *
 * Only a missing file starts an empty journal. An unreadable, malformed or unsafe
 * journal stops the request and stays in place for the operator to investigate.
 *
 * @phpstan-type Stat array{dev: int, ino: int, mode: int, nlink: int, size: int, mtime: int, ctime: int}
 */
final readonly class FileNonceStore implements NonceStoreInterface
{
    /**
     * @param string                 $path  Local JSON journal. Missing directories are created on first use.
     * @param (\Closure(): int)|null $clock Injectable clock for inline pruning. Defaults to `time()`.
     */
    public function __construct(
        private string $path,
        private ?\Closure $clock = null,
    ) {
    }

    /**
     * Spend a live nonce once. Prune expired entries even on a rejected replay.
     * The clock supplies the pruning boundary. A caller accepting clock skew
     * should account for that window in its clock. A nonce at or before the
     * boundary is refused and an empty journal is persisted as an object.
     *
     * @throws \RuntimeException if the journal cannot be safely read or replaced
     */
    public function consume(string $nonce, int $expiresAt): bool
    {
        self::requireSafe($expiresAt > 0 && !str_starts_with($nonce, "\0"));
        $dir = $this->directory();
        self::requireSafe(is_dir($dir) || @mkdir($dir, 0700, true) || is_dir($dir));
        $lock = @fopen($dir, 'rb') ?: throw self::unsafe();

        try {
            self::requireSafe(@flock($lock, LOCK_EX));
            $this->checkLock($lock);
            $before = self::journal($this->path);
            $now = $this->clock !== null ? ($this->clock)() : time();
            $entries = $before === null ? [] : $this->read($before, $now);
            $fresh = $expiresAt > $now && !isset($entries[$nonce]);
            if ($fresh) {
                $entries[$nonce] = $expiresAt;
            }

            $this->replace($lock, $before, json_encode($entries, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return $fresh;
        } catch (\JsonException $error) {
            throw new \RuntimeException('Invalid nonce journal data.', 0, $error);
        } finally {
            fclose($lock);
        }
    }

    /** Reject linked ancestors before creating missing directories and again before publishing. */
    private function directory(): string
    {
        self::requireSafe(!str_contains($this->path, '://'));
        clearstatcache(true);
        for ($dir = \dirname($this->path); $dir !== \dirname($dir); $dir = \dirname($dir)) {
            self::requireSafe(!is_link($dir));
        }

        return \dirname($this->path);
    }

    /** @param resource $lock */
    private function checkLock($lock): void
    {
        $dir = $this->directory();
        $stat = @lstat($dir);
        self::requireSafe($stat !== false && ($stat['mode'] & 0170000) === 0040000 && self::sameFile($lock, $stat));
    }

    /**
     * @param resource $handle
     * @param Stat     $named
     */
    private static function sameFile($handle, array $named): bool
    {
        $open = fstat($handle);

        return $open !== false && $open['dev'] === $named['dev'] && $open['ino'] === $named['ino'];
    }

    /**
     * Distinguish absence from a damaged or linked file before opening it.
     * The snapshot excludes access time so our own read leaves it comparable.
     *
     * @return Stat|null
     */
    private static function journal(string $path): ?array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false) {
            self::requireSafe(!file_exists($path) && !is_link($path));

            return null;
        }
        self::requireSafe(($stat['mode'] & 0170000) === 0100000 && ($stat['mode'] & 0444) !== 0 && $stat['nlink'] === 1);

        return array_intersect_key($stat, array_flip(['dev', 'ino', 'mode', 'nlink', 'size', 'mtime', 'ctime']));
    }

    /**
     * @param Stat $before
     *
     * @return array<int|string, int>
     */
    private function read(array $before, int $now): array
    {
        $handle = @fopen($this->path, 'rb') ?: throw self::unsafe();
        try {
            self::requireSafe(self::sameFile($handle, $before));
            $bytes = @stream_get_contents($handle);
            self::requireSafe($bytes !== false && \strlen($bytes) === $before['size']);
        } finally {
            fclose($handle);
        }

        $object = json_decode($bytes, false, flags: JSON_THROW_ON_ERROR);
        self::requireSafe($object instanceof \stdClass);
        $entries = (array) $object;
        // Every string in this format is a key. Reject duplicates that json_decode would collapse.
        self::requireSafe(substr_count(str_replace(['\\\\', '\\"'], '', $bytes), '"') === 2 * \count($entries));

        return array_filter($entries, static function (mixed $expiry) use ($now): bool {
            self::requireSafe(\is_int($expiry) && $expiry > 0);

            return $expiry > $now;
        });
    }

    /**
     * Sync an exclusive private file before checking both names under the lock.
     * A failed write leaves the original journal available to the next reader.
     *
     * @param resource  $lock
     * @param Stat|null $before
     */
    private function replace($lock, ?array $before, string $json): void
    {
        $temporary = \dirname($this->path) . '/.nonces-' . bin2hex(random_bytes(16));
        $mask = umask(0077);
        try {
            $handle = @fopen($temporary, 'xb') ?: throw self::unsafe();
        } finally {
            umask($mask);
        }

        try {
            self::checkStage($handle, $temporary, 0);
            self::requireSafe(@fwrite($handle, $json) === \strlen($json) && @fflush($handle) && @fsync($handle));
            $this->checkLock($lock);
            self::checkStage($handle, $temporary, \strlen($json));
            self::requireSafe(self::journal($this->path) === $before && @rename($temporary, $this->path));
        } catch (\Throwable $error) {
            @unlink($temporary);

            throw $error;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Verify the private inode before writing any bytes and again after syncing them.
     *
     * @param resource $handle
     */
    private static function checkStage($handle, string $temporary, int $size): void
    {
        $stat = self::journal($temporary);
        self::requireSafe($stat !== null && $stat['mode'] === 0100600
            && $stat['size'] === $size && self::sameFile($handle, $stat));
    }

    /** @phpstan-assert true $condition */
    private static function requireSafe(bool $condition): void
    {
        if (!$condition) {
            throw self::unsafe();
        }
    }

    private static function unsafe(): \RuntimeException
    {
        return new \RuntimeException('Cannot safely use the nonce journal. Check the directory, file integrity and permissions.');
    }
}
