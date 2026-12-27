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

namespace Milpa\Live\Tests\Support;

use Milpa\Live\Support\StrictCspMarkup;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The migration guide shows markup that breaks and markup that works; each is judged as what it says it is.
 */
#[CoversNothing]
final class CspMigrationGuideTest extends TestCase
{
    public function testEveryExampleIsWhatItsLabelSays(): void
    {
        $guide = (string) file_get_contents(\dirname(__DIR__, 2) . '/docs/CSP-MIGRATION.md');
        preg_match_all('/^```html\n(?:<!-- (before|after) -->\n)?(.*?)^```$/ms', $guide, $blocks, \PREG_SET_ORDER);
        $seen = ['before' => 0, 'after' => 0];

        foreach ($blocks as [, $label, $markup]) {
            self::assertNotSame('', $label, "an example with no label:\n" . $markup);
            $found = StrictCspMarkup::violations($markup);
            $label === 'after'
                ? self::assertSame([], $found, $markup)
                : self::assertNotSame([], $found, $markup);
            ++$seen[$label];
        }
        self::assertGreaterThanOrEqual(8, $seen['before']);
        self::assertGreaterThan($seen['before'], $seen['after']);
    }
}
