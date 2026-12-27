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

namespace Milpa\Live\Tests\Http;

use Milpa\Live\Head\HeadComposer;
use Milpa\Live\Head\HeadContribution;
use Milpa\Live\Head\HeadDocument;
use Milpa\Live\Head\HeadScope;
use Milpa\Live\Http\PublicPage;
use Milpa\Live\Support\ComponentStyles;
use PHPUnit\Framework\TestCase;

final class PublicPageTest extends TestCase
{
    public function testPublicPageIsDeterministicCacheableStrictCspAndFreeOfLiveBootOrAuth(): void
    {
        $head = HeadComposer::composeStrict(
            new HeadContribution('house', HeadScope::House, title: 'Blog', description: 'Public articles'),
            new HeadContribution('content:1', HeadScope::Content, title: 'Hello Milpa', canonical: '/es-mx/posts/hello'),
        );

        $page = new PublicPage(
            head: $head,
            bodyHtml: '<main class="mui-stack"><span class="mui-badge">v1</span><h1>Hello Milpa</h1></main>',
            lang: 'es-MX',
            assetPrefix: '/ui/assets',
            stylesheets: ['/assets/blog.css'],
            scripts: ['/assets/search.js'],
            cacheControl: 'public, max-age=600',
            cacheTags: ['list:posts', 'post:1', 'post:1'],
        );

        $html1 = $page->render();
        $html2 = $page->render();

        self::assertSame($html1, $html2);
        self::assertStringContainsString('<html lang="es-MX">', $html1);
        self::assertStringContainsString('<title>Hello Milpa</title>', $html1);
        self::assertStringContainsString('<link rel="stylesheet" href="/ui/assets/milpa-components.css">', $html1);
        self::assertStringContainsString('<link rel="stylesheet" href="/assets/blog.css">', $html1);
        self::assertStringContainsString('<script src="/assets/search.js" defer></script>', $html1);
        self::assertStringNotContainsString('milpa-live-boot', $html1);
        self::assertStringNotContainsString('application/milpa+xhtml', $html1);
        self::assertStringNotContainsString('<style', $html1);
        self::assertStringNotContainsString('<script>', $html1);

        $headers = $page->headers();
        self::assertSame('text/html; charset=utf-8', $headers['Content-Type']);
        self::assertSame('public, max-age=600', $headers['Cache-Control']);
        self::assertSame('"' . hash('sha256', $html1) . '"', $headers['ETag']);
        self::assertSame('list:posts, post:1', $headers['X-Milpa-Cache-Tags']);
        self::assertArrayNotHasKey('Set-Cookie', $headers);
    }

    public function testPublicPageFailsClosedOnLiveBootSignedStateOrAuthorizationLeak(): void
    {
        $forbiddenBodies = [
            '<script id="milpa-live-boot" type="application/json">{"endpoint":"/live"}</script>',
            '<div data-milpa-state="counter-1">0</div>',
            '<script type="application/milpa+xhtml">{}</script>',
            '<pre>{"authorization":"Bearer secret"}</pre>',
        ];

        foreach ($forbiddenBodies as $index => $body) {
            try {
                new PublicPage(new HeadDocument(title: 'Test'), $body);
                self::fail('Expected DomainException for forbidden body #' . $index);
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPublicPageValidatesInputsAndBundledDesignIncludesBadgeFix(): void
    {
        $invalid = [
            static fn () => new PublicPage(new HeadDocument(), '<p>ok</p>', lang: ''),
            static fn () => new PublicPage(new HeadDocument(), '<p>ok</p>', cacheControl: "public\r\nX-Bad: 1"),
            static fn () => new PublicPage(new HeadDocument(), '<p>ok</p>', stylesheets: ['javascript:alert(1)']),
            static fn () => new PublicPage(new HeadDocument(), '<p>ok</p>', scripts: ['data:text/javascript,1']),
            static fn () => new PublicPage(new HeadDocument(), '<p>ok</p>', cacheTags: ['bad,tag']),
        ];

        foreach ($invalid as $index => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for invalid case #' . $index);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $bare = new PublicPage(new HeadDocument(), '<p>minimal</p>', includeDesignBundle: false);
        self::assertStringNotContainsString('milpa-components.css', $bare->render());
        self::assertArrayNotHasKey('X-Milpa-Cache-Tags', $bare->headers());

        $cssPath = ComponentStyles::path();
        self::assertNotNull($cssPath);
        $css = (string) file_get_contents($cssPath);
        self::assertStringContainsString("width: fit-content; max-width: 100%;", $css);
    }
}
