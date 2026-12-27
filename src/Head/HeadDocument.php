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

use Milpa\Live\Support\Html;

/**
 * Deterministic resolved `<head>` metadata document ready to render into HTML without inline
 * executable scripts or styles.
 */
final readonly class HeadDocument
{
    /**
     * @param string|null                                                              $title       resolved document title
     * @param string|null                                                              $description resolved meta description
     * @param string|null                                                              $canonical   resolved canonical URL
     * @param string|null                                                              $robots      resolved robots directive
     * @param array<string, string>                                                    $meta        sorted meta map (`name` or Open Graph `property`)
     * @param list<array{rel: string, href: string, hreflang?: string, type?: string}> $links       deduplicated, sorted `<link>` entries
     * @param list<array<string, mixed>>                                               $jsonLd      deduplicated, sorted JSON-LD payloads
     * @param list<HeadConflict>                                                       $conflicts   same-scope ties detected during composition
     */
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $canonical = null,
        public ?string $robots = null,
        public array $meta = [],
        public array $links = [],
        public array $jsonLd = [],
        public array $conflicts = [],
    ) {
    }

    /**
     * True when two or more contributors at the same winning scope disagreed on a slot value.
     */
    public function hasConflicts(): bool
    {
        return $this->conflicts !== [];
    }

    /**
     * Renders the resolved metadata tags in a deterministic order with strict HTML/JSON escaping.
     */
    public function renderHtml(): string
    {
        $tags = [];

        if ($this->title !== null) {
            $tags[] = '<title>' . Html::escape($this->title) . '</title>';
        }

        if ($this->description !== null) {
            $tags[] = '<meta ' . Html::attrs(['name' => 'description', 'content' => $this->description]) . '>';
        }

        if ($this->robots !== null) {
            $tags[] = '<meta ' . Html::attrs(['name' => 'robots', 'content' => $this->robots]) . '>';
        }

        if ($this->canonical !== null) {
            $tags[] = '<link ' . Html::attrs(['rel' => 'canonical', 'href' => $this->canonical]) . '>';
        }

        foreach ($this->meta as $key => $value) {
            $attr = self::usesPropertyAttribute($key) ? 'property' : 'name';
            $tags[] = '<meta ' . Html::attrs([$attr => $key, 'content' => $value]) . '>';
        }

        foreach ($this->links as $link) {
            $attrs = ['rel' => $link['rel'], 'href' => $link['href']];
            if (isset($link['hreflang'])) {
                $attrs['hreflang'] = $link['hreflang'];
            }
            if (isset($link['type'])) {
                $attrs['type'] = $link['type'];
            }
            $tags[] = '<link ' . Html::attrs($attrs) . '>';
        }

        foreach ($this->jsonLd as $payload) {
            $json = json_encode(
                $payload,
                \JSON_THROW_ON_ERROR
                | \JSON_UNESCAPED_UNICODE
                | \JSON_UNESCAPED_SLASHES
                | \JSON_HEX_TAG
                | \JSON_HEX_AMP
                | \JSON_HEX_APOS
                | \JSON_HEX_QUOT,
            );
            $tags[] = '<script type="application/ld+json">' . $json . '</script>';
        }

        return implode("\n", $tags);
    }

    /**
     * True when `$key` belongs to Open Graph / RDFa property namespaces rather than HTML meta `name`.
     */
    private static function usesPropertyAttribute(string $key): bool
    {
        return str_starts_with($key, 'og:')
            || str_starts_with($key, 'article:')
            || str_starts_with($key, 'profile:');
    }
}
