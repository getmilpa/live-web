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

namespace Milpa\Live\Tests\Assets;

use Milpa\Live\Assets\ComponentAssetOrchestrator;
use Milpa\Live\Assets\PageAssets;
use Milpa\Live\Http\LiveBoot;
use Milpa\Live\Support\StrictCspMarkup;
use Milpa\Live\ValueObjects\ClientAssets;
use Milpa\Live\ValueObjects\ComponentContract;
use Milpa\Live\ValueObjects\ComponentPresentation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What the components of a page declared, served as files — the only form a policy with no
 * `'unsafe-inline'` lets run and apply (greenhouse decisions/0675).
 */
#[CoversClass(PageAssets::class)]
final class PageAssetsServedByUrlTest extends TestCase
{
    private const string FOREIGN = __DIR__ . '/../Fixtures/ForeignPackage';

    private static function contract(string $name, bool $script = false): ComponentContract
    {
        return new ComponentContract(
            name: $name,
            contractVersion: '1',
            presentation: new ComponentPresentation(
                styles: self::FOREIGN . '/badge.css',
                script: $script ? self::FOREIGN . '/rating.js' : null,
            ),
        );
    }

    private static function assets(ComponentContract ...$contracts): PageAssets
    {
        return (new ComponentAssetOrchestrator())->collect(array_values($contracts));
    }

    public function testEveryUrlOfAPageNamesAFileTheHostCanAnswerWithTheSameBytes(): void
    {
        $assets = self::assets(self::contract('rating', true), self::contract('badge'));
        $client = $assets->clientAssets('/live/components/');
        $files = $assets->files();

        self::assertCount(2, $client->styles);
        self::assertCount(1, $client->scripts);
        self::assertCount(3, $files);
        foreach ([...$client->styles, ...$client->scripts] as $url) {
            self::assertMatchesRegularExpression('~^/live/components/(?:rating|badge)\.[0-9a-f]{12}\.(?:css|js)$~', $url);
            self::assertArrayHasKey(basename($url), $files);
        }
        self::assertSame(
            ['type' => 'text/css; charset=utf-8', 'body' => $assets->components['rating@1']['styles']],
            $files[basename($client->styles[0])],
        );
        self::assertSame(
            ['type' => 'application/javascript; charset=utf-8', 'body' => $assets->components['rating@1']['scripts'][0]],
            $files[basename($client->scripts[0])],
        );
    }

    /** A page renders some components; the route that answers its URLs collects all of them. */
    public function testTheNameOfAFileDependsOnlyOnItsComponent(): void
    {
        $page = self::assets(self::contract('badge'));
        $host = self::assets(self::contract('rating', true), self::contract('badge'));

        self::assertSame($page->files(), array_intersect_key($host->files(), $page->files()));
        self::assertCount(1, $page->files());
    }

    /** The name carries the content, so a file may be cached for good and a release never meets an old copy. */
    public function testOtherBytesHaveAnotherName(): void
    {
        $of = static fn (string $css): string => (string) array_key_first(
            (new PageAssets(components: ['a@1' => ['styles' => $css, 'scripts' => [], 'messages' => []]]))->files(),
        );

        self::assertSame($of('a{}'), $of('a{}'));
        self::assertNotSame($of('a{}'), $of('b{}'));
    }

    public function testAComponentWithOnlyWordsHasNoFile(): void
    {
        $assets = new PageAssets(components: ['a@1' => ['styles' => "\n", 'scripts' => [], 'messages' => ['a.b' => 'c']]]);

        self::assertSame([], $assets->files());
        self::assertTrue($assets->clientAssets('/x')->isEmpty());
    }

    /** A contract name is free text; a file name is not. */
    public function testANameIsSafeInAPath(): void
    {
        $assets = new PageAssets(components: ['../Vendor\\Mi Tabla"@1' => ['styles' => 'a{}', 'scripts' => [], 'messages' => []]]);

        self::assertMatchesRegularExpression('~^[a-z0-9-]+\.[0-9a-f]{12}\.css$~', (string) array_key_first($assets->files()));
    }

    /** Without a letter or a digit of its own it would be `.hash.css`, a hidden file many servers do not serve. */
    public function testAComponentNamedInAnotherAlphabetStillHasAFileName(): void
    {
        $assets = new PageAssets(components: ['таблица@1' => ['styles' => 'a{}', 'scripts' => [], 'messages' => []]]);

        self::assertMatchesRegularExpression('~^component\.[0-9a-f]{12}\.css$~', (string) array_key_first($assets->files()));
    }

    public function testALiveResponseCarriesUrlsInsteadOfBytesAndKeepsTheWords(): void
    {
        $assets = new PageAssets(components: [
            'a@1' => ['styles' => 'a{}', 'scripts' => ['x()', 'y()'], 'messages' => ['a.b' => 'c']],
        ]);
        $names = array_keys($assets->files());

        self::assertSame(['a@1' => [
            'styles' => '',
            'scripts' => [],
            'messages' => ['a.b' => 'c'],
            'urls' => ['styles' => ['/p/' . $names[0]], 'scripts' => ['/p/' . $names[1]]],
        ]], $assets->componentUrls('/p'));
        self::assertSame("x()\ny()", $assets->files()[$names[1]]['body']);
    }

    /** The whole head of a live page, with components that bring styles, a script and words. */
    public function testAPageBuiltFromTheUrlsHasNothingInline(): void
    {
        $assets = self::assets(self::contract('rating', true), self::contract('badge'));
        $boot = new LiveBoot('/live', 's', 't');
        $html = $boot->html(clientAssets: (new ClientAssets(['/plugin.js']))->merge($assets->clientAssets('/c'))) . $assets->messagesTag();

        self::assertSame([], StrictCspMarkup::violations($html));
        self::assertGreaterThan(strpos($html, 'milpa-live-remote.js'), strpos($html, 'src="/c/rating.'), 'a component script finds the runtime it registers with');
        self::assertLessThan(strpos($html, 'alpine.min.js'), strpos($html, 'src="/c/rating.'), 'and runs before Alpine starts');
        self::assertCount(2, StrictCspMarkup::violations($assets->styleTag() . $assets->scriptTag()), 'the inline tags are what the policy blocks');
    }
}
