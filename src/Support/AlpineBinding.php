<?php

/*
 * This file is part of milpa/live-web.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 * SPDX-License-Identifier: Apache-2.0
 */

declare(strict_types=1);

namespace Milpa\Live\Support;

/**
 * The attributes that bind markup to a registered client factory without writing code into it
 * (greenhouse decisions/0675).
 *
 * Under a strict policy only Alpine's CSP build runs: it reads an expression as a name and evaluates nothing.
 * So a renderer names the factory and the method, and everything else — configuration, action, payload — is
 * JSON in an attribute, which the client reads as data. The standard build reads the same markup. Pass the
 * result through {@see Html::attrs()}, which escapes it.
 */
final class AlpineBinding
{
    private const int JSON = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG;

    /**
     * An element's scope: `x-data="milpaDataTable" data-milpa-config="{…}"`. `MilpaLive.register()` hands the
     * JSON to the factory as its first argument, for a plugin's factory as for a built-in one.
     *
     * @param string               $factory the name the script registers, never a call
     * @param array<string, mixed> $config  what the factory starts from; nothing is declared when empty
     *
     * @return array<string, string>
     *
     * @throws \InvalidArgumentException when `$factory` is not a plain name
     * @throws \JsonException            when `$config` cannot be written as JSON
     */
    public static function scope(string $factory, array $config = []): array
    {
        if (preg_match('/^[A-Za-z_$][\w$]*$/D', $factory) !== 1) {
            throw new \InvalidArgumentException(\sprintf(
                'x-data takes the name a script gave to MilpaLive.register(), not an expression: %s',
                json_encode($factory, \JSON_INVALID_UTF8_SUBSTITUTE),
            ));
        }

        return ['x-data' => $factory] + self::json('data-milpa-config', $config);
    }

    /**
     * An element's declared action: `@click="dispatchAction" data-milpa-action="open"` plus its payload. On a
     * form use `submit.prevent`: its fields join the payload, and never overwrite what is declared here.
     *
     * @param string               $name    the contract action to send
     * @param array<string, mixed> $payload what the action receives; nothing is declared when empty
     * @param string               $on      the event, with its Alpine modifiers
     *
     * @return array<string, string>
     *
     * @throws \InvalidArgumentException when `$name` is empty or `$on` is not an event with its modifiers
     * @throws \JsonException            when `$payload` cannot be written as JSON
     */
    public static function action(string $name, array $payload = [], string $on = 'click'): array
    {
        if ($name === '') {
            throw new \InvalidArgumentException('An action has a name.');
        }
        // It ends in an attribute's name, where escaping does not stop a space, a slash or `=` from starting another one.
        if (preg_match('/^[A-Za-z][A-Za-z0-9:._-]*$/D', $on) !== 1) {
            throw new \InvalidArgumentException(\sprintf(
                'An action listens to an event with its modifiers, such as submit.prevent: %s',
                json_encode($on, \JSON_INVALID_UTF8_SUBSTITUTE),
            ));
        }

        return ['data-milpa-action' => $name] + self::json('data-milpa-payload', $payload) + ['@' . $on => 'dispatchAction'];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, string>
     */
    private static function json(string $attribute, array $data): array
    {
        return $data === [] ? [] : [$attribute => json_encode((object) $data, self::JSON)];
    }
}
