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
 * Precedence ladder for deterministic `<head>` metadata composition:
 * `Page (40) > Content (30) > Extension (20) > House (10)`.
 */
enum HeadScope: int
{
    case House = 10;
    case Extension = 20;
    case Content = 30;
    case Page = 40;
}
