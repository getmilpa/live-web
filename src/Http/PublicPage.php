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

namespace Milpa\Live\Http;

use Milpa\Live\Head\HeadContribution;
use Milpa\Live\Head\HeadDocument;
use Milpa\Live\Support\ComponentStyles;
use Milpa\Live\Support\DesignTokens;
use Milpa\Live\Support\Html;

/**
 * Deterministic, strict-CSP, public cacheable HTML page shell.
 *
 * Unlike interactive live pages powered by {@see LiveBoot}, a `PublicPage` emits:
 * - zero `milpa-live-boot` scripts or random per-request CSRF/session tokens;
 * - zero signed `application/milpa+xhtml` state envelopes;
 * - zero embedded `Authorization` headers or cookies;
 * - zero inline `<script>` or `<style>` elements (external `<link>` and `<script defer>` only).
 *
 * Attempting to embed interactive live-boot markup or embedded authorization payloads into a
 * `PublicPage` fails closed with a `\DomainException` so private state can never enter a shared cache.
 */
final readonly class PublicPage
{
    /** @var list<string> */
    public array $stylesheets;

    /** @var list<string> */
    public array $scripts;

    /** @var list<string> */
    public array $cacheTags;

    /**
     * @param HeadDocument $head                composed `<head>` metadata document
     * @param string       $bodyHtml            rendered static HTML placed inside `<body>`
     * @param string       $lang                BCP 47 `<html lang>` attribute
     * @param string       $assetPrefix         mount prefix where Milpa design stylesheets and icon live
     * @param list<string> $stylesheets         additional external stylesheet URLs
     * @param list<string> $scripts             additional external deferred script URLs (never inline)
     * @param string       $cacheControl        public `Cache-Control` header value
     * @param list<string> $cacheTags           invalidation tags emitted in `X-Milpa-Cache-Tags`
     * @param bool         $includeDesignBundle whether to link bundled Milpa fonts, tokens, icon, and component CSS
     *
     * @throws \InvalidArgumentException when any URL, lang, or header value fails validation
     * @throws \DomainException          when `$bodyHtml` contains live-boot, signed-state, or authorization payloads
     */
    public function __construct(
        public HeadDocument $head,
        public string $bodyHtml,
        public string $lang = 'en',
        public string $assetPrefix = '/ui/assets',
        array $stylesheets = [],
        array $scripts = [],
        public string $cacheControl = 'public, max-age=300',
        array $cacheTags = [],
        public bool $includeDesignBundle = true,
    ) {
        if (preg_match('/[\x00-\x1f\x7f]/', $lang) === 1 || trim($lang) === '') {
            throw new \InvalidArgumentException('PublicPage lang must be a non-empty printable string.');
        }

        if (preg_match('/[\r\n\x00]/', $cacheControl) === 1 || trim($cacheControl) === '') {
            throw new \InvalidArgumentException('PublicPage cacheControl must be a non-empty safe header value.');
        }

        self::assertPublicBodySafe($bodyHtml);

        $cleanStyles = [];
        foreach ($stylesheets as $href) {
            $cleanStyles[] = HeadContribution::validateSafeUrl($href, 'stylesheet');
        }
        $this->stylesheets = array_values(array_unique($cleanStyles));

        $cleanScripts = [];
        foreach ($scripts as $src) {
            $cleanScripts[] = HeadContribution::validateSafeUrl($src, 'script');
        }
        $this->scripts = array_values(array_unique($cleanScripts));

        $cleanTags = [];
        foreach ($cacheTags as $tag) {
            if (preg_match('/[\r\n,\x00-\x1f\x7f]/', $tag) === 1) {
                throw new \InvalidArgumentException('Cache tag cannot contain commas or control characters: ' . $tag);
            }
            $trimmed = trim($tag);
            if ($trimmed !== '') {
                $cleanTags[] = $trimmed;
            }
        }
        $cleanTags = array_values(array_unique($cleanTags));
        sort($cleanTags, \SORT_STRING);
        $this->cacheTags = $cleanTags;
    }

    /**
     * Renders the complete deterministic HTML5 document.
     */
    public function render(): string
    {
        $headLines = [
            '<meta charset="utf-8">',
            '<meta name="viewport" content="width=device-width, initial-scale=1">',
        ];

        $metaHtml = $this->head->renderHtml();
        if ($metaHtml !== '') {
            $headLines[] = $metaHtml;
        }

        if ($this->includeDesignBundle) {
            $design = DesignTokens::urls($this->assetPrefix);
            $headLines[] = DesignTokens::iconLink($design[DesignTokens::APP_ICON]);
            $headLines[] = '<link rel="stylesheet" href="' . Html::escape($design[DesignTokens::FONTS]) . '">';
            $headLines[] = '<link rel="stylesheet" href="' . Html::escape($design[DesignTokens::TOKENS]) . '">';
            $headLines[] = '<link rel="stylesheet" href="' . Html::escape(ComponentStyles::url($this->assetPrefix)) . '">';
        }

        foreach ($this->stylesheets as $href) {
            $headLines[] = '<link rel="stylesheet" href="' . Html::escape($href) . '">';
        }

        foreach ($this->scripts as $src) {
            $headLines[] = '<script src="' . Html::escape($src) . '" defer></script>';
        }

        return "<!DOCTYPE html>\n"
            . '<html ' . Html::attrs(['lang' => trim($this->lang)]) . ">\n"
            . "<head>\n"
            . implode("\n", $headLines) . "\n"
            . "</head>\n"
            . "<body>\n"
            . $this->bodyHtml . "\n"
            . "</body>\n"
            . "</html>\n";
    }

    /**
     * Computes the deterministic strong SHA-256 ETag of {@see self::render()}.
     */
    public function etag(): string
    {
        return '"' . hash('sha256', $this->render()) . '"';
    }

    /**
     * Returns cacheable HTTP headers for this document (never includes `Set-Cookie`).
     *
     * @return array<string, string>
     */
    public function headers(): array
    {
        $headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => $this->cacheControl,
            'ETag' => $this->etag(),
        ];

        if ($this->cacheTags !== []) {
            $headers['X-Milpa-Cache-Tags'] = implode(', ', $this->cacheTags);
        }

        return $headers;
    }

    /**
     * Refuses any live-boot script, signed state envelope, or embedded authorization payload on a
     * public cacheable page.
     */
    private static function assertPublicBodySafe(string $bodyHtml): void
    {
        if (
            str_contains($bodyHtml, 'id="milpa-live-boot"')
            || str_contains($bodyHtml, 'data-milpa-state=')
            || str_contains($bodyHtml, 'application/milpa+xhtml')
            || stripos($bodyHtml, '"authorization":') !== false
        ) {
            throw new \DomainException('PublicPage cannot embed live-boot tokens, signed state envelopes, or authorization payloads.');
        }
    }
}
