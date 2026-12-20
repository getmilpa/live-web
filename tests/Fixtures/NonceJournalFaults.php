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

namespace Milpa\Live\Tests\Fixtures;

/** Deterministic I/O failures for a single, isolated PHPUnit process. */
final class NonceJournalFaults
{
    public static string $fault = '';
    public static string $stage = '';
}

namespace Milpa\Live\Security;

use Milpa\Live\Tests\Fixtures\NonceJournalFaults as Fault;

/** @return resource|false */
function fopen(string $path, string $mode)
{
    if ($mode !== 'xb') {
        return \fopen($path, $mode);
    }
    Fault::$stage = $path;
    if (Fault::$fault === 'create') {
        return false;
    }
    $stream = \fopen($path, $mode);
    if (Fault::$fault === 'permissions') {
        chmod($path, 0644);
    }

    return $stream;
}

/** @param resource $stream */
function stream_get_contents($stream): string|false
{
    return match (Fault::$fault) {
        'read' => false,
        'short read' => '{}',
        default => \stream_get_contents($stream),
    };
}

/** @param resource $stream */
function fwrite($stream, string $data): int|false
{
    if (Fault::$fault === 'permissions') {
        throw new \LogicException('A non-private stage received journal data.');
    }

    return \fwrite($stream, Fault::$fault === 'short write' ? substr($data, 0, 1) : $data);
}

/** @param resource $stream */
function fflush($stream): bool
{
    return Fault::$fault !== 'flush' && \fflush($stream);
}

/** @param resource $stream */
function fsync($stream): bool
{
    if (Fault::$fault === 'replace stage') {
        unlink(Fault::$stage);
        file_put_contents(Fault::$stage, str_repeat(' ', (int) ftell($stream)));
        chmod(Fault::$stage, 0600);
    }

    return Fault::$fault !== 'sync' && \fsync($stream);
}

function rename(string $from, string $to): bool
{
    return Fault::$fault !== 'rename' && \rename($from, $to);
}
