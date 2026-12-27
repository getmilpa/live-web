<?php

/** Apache-2.0 · (c) Rodrigo Vicente - TeamX Agency */
declare(strict_types=1);

namespace Milpa\Live\Tests\Support;

use Milpa\Live\Support\ComponentStyles;
use PHPUnit\Framework\TestCase;

final class ComponentStylesTest extends TestCase
{
    public function testTheShippedRendererStylesNeedNoPanelNpmOrExternalFonts(): void
    {
        $path = ComponentStyles::path();
        self::assertNotNull($path);
        self::assertFileExists($path);
        $css = file_get_contents($path);
        foreach (['.mui-input', '.mui-checkbox', '.mui-table', '.mui-card', '.mui-btn', 'prefers-reduced-motion', '@layer'] as $selector) {
            self::assertStringContainsString($selector, $css);
        }
        self::assertDoesNotMatchRegularExpression('/@import|url\s*\(/i', $css);
        self::assertSame('/ui/assets/milpa-components.css', ComponentStyles::url('/ui/assets/'));
        self::assertNull(ComponentStyles::path('../composer.json'));
        $source = json_decode(file_get_contents(dirname($path) . '/milpa-components.source.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('@milpa/design', $source['package']);
        self::assertCount(5, $source['sha256']);
    }

    /** What the renderers wrote in `style` attributes until a strict policy blocked them (greenhouse decisions/0675). */
    public function testTheRuntimeStylesAnswerEveryLayoutValueTheRenderersPrint(): void
    {
        $path = ComponentStyles::path(ComponentStyles::RUNTIME);
        self::assertNotNull($path);
        $css = (string) file_get_contents($path);

        self::assertStringContainsString('grid-template-columns: repeat(var(--mui-grid-columns), minmax(0, 1fr))', $css);
        self::assertStringContainsString('grid-column: span var(--mui-panel-span)', $css);
        foreach (range(1, 6) as $n) {
            self::assertStringContainsString("[data-milpa-columns=\"$n\"] { --mui-grid-columns: $n; }", $css);
            self::assertStringContainsString("[data-milpa-span=\"$n\"] { --mui-panel-span: $n; }", $css);
        }
        self::assertSame('/ui/milpa-live-web.css', ComponentStyles::url('/ui', ComponentStyles::RUNTIME));
    }

    /** A host that already serves the bundle needs no second stylesheet. */
    public function testTheBundleCarriesTheRuntimeStyles(): void
    {
        $runtime = (string) file_get_contents((string) ComponentStyles::path(ComponentStyles::RUNTIME));
        $rules = trim((string) preg_replace('~/\*.*?\*/~s', '', $runtime));

        self::assertNotSame('', $rules);
        self::assertStringEndsWith("\n" . $rules . "\n", (string) file_get_contents((string) ComponentStyles::path()));
    }
}
