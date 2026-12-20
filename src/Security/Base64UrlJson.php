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

/**
 * Shared JSON wire format for signed claims and CSRF tokens.
 *
 * @internal
 */
final class Base64UrlJson
{
    /**
     * Encode JSON as unpadded base64url, preserving the original key order.
     *
     * @param array<string, mixed> $data
     */
    public static function encode(array $data): string
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /**
     * Decode a map or list. A scalar JSON value has no fields.
     *
     * @return array<string, mixed>|null
     */
    public static function decode(string $value): ?array
    {
        $padded = strtr($value, '-_', '+/') . str_repeat('=', (4 - \strlen($value) % 4) % 4);
        $json = base64_decode($padded, true);
        if ($json === false) {
            throw new \RuntimeException('Invalid base64url signature claims.');
        }
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        return \is_array($data) ? $data : null;
    }
}
