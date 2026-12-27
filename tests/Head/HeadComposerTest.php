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

namespace Milpa\Live\Tests\Head;

use Milpa\Live\Head\HeadComposer;
use Milpa\Live\Head\HeadContribution;
use Milpa\Live\Head\HeadScope;
use PHPUnit\Framework\TestCase;

final class HeadComposerTest extends TestCase
{
    public function testPrecedenceLadderAnd24PermutationsEmitByteIdenticalHtml(): void
    {
        $house = new HeadContribution(
            source: 'house',
            scope: HeadScope::House,
            title: 'House Default',
            description: 'House description',
            robots: 'index, follow',
            meta: [
                'og:site_name' => 'Milpa House',
                'og:type' => 'website',
                'twitter:card' => 'summary',
            ],
        );

        $seoExtension = new HeadContribution(
            source: 'ext:seo',
            scope: HeadScope::Extension,
            title: 'SEO Extension Title',
            description: 'SEO description',
            canonical: 'https://example.test/es-mx/posts/hola',
            meta: [
                'og:type' => 'article',
                'article:section' => 'Engineering',
            ],
            links: [
                ['rel' => 'alternate', 'href' => 'https://example.test/en/posts/hello', 'hreflang' => 'en'],
                ['rel' => 'alternate', 'href' => 'https://example.test/es-mx/posts/hola', 'hreflang' => 'es-MX'],
                ['rel' => 'alternate', 'href' => 'https://example.test/rss.xml', 'type' => 'application/rss+xml'],
            ],
            jsonLd: [
                ['@type' => 'Article', '@context' => 'https://schema.org', 'headline' => 'Hola </script>'],
            ],
        );

        $content = new HeadContribution(
            source: 'content:post-42',
            scope: HeadScope::Content,
            title: 'Post 42 Title',
            description: 'Post 42 summary',
            meta: ['og:title' => 'Post 42 OG'],
        );

        $page = new HeadContribution(
            source: 'page:/es-mx/posts/hola',
            scope: HeadScope::Page,
            title: 'Explicit Page Title',
        );

        $contributions = [$house, $seoExtension, $content, $page];
        $reference = HeadComposer::composeStrict(...$contributions);
        $referenceHtml = $reference->renderHtml();

        self::assertFalse($reference->hasConflicts());
        self::assertSame('Explicit Page Title', $reference->title);
        self::assertSame('Post 42 summary', $reference->description);
        self::assertSame('https://example.test/es-mx/posts/hola', $reference->canonical);
        self::assertSame('index, follow', $reference->robots);
        self::assertSame('article', $reference->meta['og:type']);
        self::assertSame('Post 42 OG', $reference->meta['og:title']);
        self::assertStringContainsString('<meta property="og:title" content="Post 42 OG">', $referenceHtml);
        self::assertStringContainsString('<meta name="twitter:card" content="summary">', $referenceHtml);
        self::assertStringContainsString('<link rel="alternate" href="https://example.test/en/posts/hello" hreflang="en">', $referenceHtml);
        self::assertStringNotContainsString('</script><', $referenceHtml);
        self::assertStringContainsString('\u003C/script\u003E', $referenceHtml);

        $permutations = self::permutations($contributions);
        self::assertCount(24, $permutations);
        foreach ($permutations as $ordered) {
            $composed = HeadComposer::composeStrict(...$ordered);
            self::assertSame($referenceHtml, $composed->renderHtml());
            self::assertSame(hash('sha256', $referenceHtml), hash('sha256', $composed->renderHtml()));
        }
    }

    public function testSameScopeConflictIsReportedDeterministicallyRegardlessOfOrder(): void
    {
        $extA = new HeadContribution(
            source: 'ext:alpha',
            scope: HeadScope::Extension,
            description: 'Alpha description',
            meta: ['og:title' => 'Same OG', 'twitter:site' => '@alpha'],
        );

        $extB = new HeadContribution(
            source: 'ext:beta',
            scope: HeadScope::Extension,
            description: 'Beta description',
            meta: ['og:title' => 'Same OG', 'twitter:site' => '@beta'],
        );

        $ab = HeadComposer::compose($extA, $extB);
        $ba = HeadComposer::compose($extB, $extA);

        self::assertTrue($ab->hasConflicts());
        self::assertSame($ab->renderHtml(), $ba->renderHtml());
        self::assertEquals($ab->conflicts, $ba->conflicts);
        self::assertCount(2, $ab->conflicts);
        self::assertSame('description', $ab->conflicts[0]->slot);
        self::assertSame(HeadScope::Extension, $ab->conflicts[0]->scope);
        self::assertSame(['ext:alpha', 'ext:beta'], $ab->conflicts[0]->sources);
        self::assertSame(['Alpha description', 'Beta description'], $ab->conflicts[0]->values);
        self::assertSame('meta:twitter:site', $ab->conflicts[1]->slot);
        // Same value across two same-scope extensions is NOT a conflict
        self::assertSame('Same OG', $ab->meta['og:title']);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('description at Extension (ext:alpha, ext:beta)');
        HeadComposer::composeStrict($extA, $extB);
    }

    public function testRejectsUnsafeUrlsAndInvalidIdentifiers(): void
    {
        $invalid = [
            static fn () => new HeadContribution('', HeadScope::House),
            static fn () => new HeadContribution("house\n", HeadScope::House),
            static fn () => new HeadContribution('house', HeadScope::House, canonical: 'javascript:alert(1)'),
            static fn () => new HeadContribution('house', HeadScope::House, canonical: '//evil.test/x'),
            static fn () => new HeadContribution('house', HeadScope::House, canonical: ''),
            static fn () => new HeadContribution('house', HeadScope::House, canonical: "/ok\r\n"),
            static fn () => new HeadContribution('house', HeadScope::House, meta: ['' => 'x']),
            static fn () => new HeadContribution('house', HeadScope::House, links: [['rel' => '', 'href' => '/a']]),
            static fn () => new HeadContribution('house', HeadScope::House, links: [['rel' => 'alternate', 'href' => 'data:text/html,x']]),
        ];

        foreach ($invalid as $index => $call) {
            try {
                $call();
                self::fail('Expected InvalidArgumentException for invalid case #' . $index);
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /**
     * @template T
     *
     * @param list<T> $items
     *
     * @return list<list<T>>
     */
    private static function permutations(array $items): array
    {
        if (\count($items) <= 1) {
            return [$items];
        }

        $result = [];
        foreach ($items as $index => $item) {
            $rest = $items;
            array_splice($rest, $index, 1);
            foreach (self::permutations($rest) as $perm) {
                $result[] = [$item, ...$perm];
            }
        }

        return $result;
    }
}
