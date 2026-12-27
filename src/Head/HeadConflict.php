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

namespace Milpa\Live\Head;

/**
 * Record of a same-scope tie where two or more contributors proposed distinct values for one
 * `<head>` slot — surfaced to `coa doctor`, CI gates, and {@see HeadComposer::composeStrict()}.
 */
final readonly class HeadConflict
{
    /**
     * @param string       $slot    the contested metadata slot (e.g. `title`, `canonical`, `meta:og:title`)
     * @param HeadScope    $scope   the winning scope where the tie occurred
     * @param list<string> $sources canonically sorted source identifiers involved in the tie
     * @param list<string> $values  canonically sorted distinct values proposed
     */
    public function __construct(
        public string $slot,
        public HeadScope $scope,
        public array $sources,
        public array $values,
    ) {
    }
}
