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
 * Typed metadata contribution submitted by a house, extension, content item, or page for
 * commutative composition by {@see HeadComposer}.
 */
final readonly class HeadContribution
{
    public string $source;
    public ?string $title;
    public ?string $description;
    public ?string $canonical;
    public ?string $robots;

    /** @var array<string, string> */
    public array $meta;

    /** @var list<array{rel: string, href: string, hreflang?: string, type?: string}> */
    public array $links;

    /** @var list<array<string, mixed>> */
    public array $jsonLd;

    /**
     * @param string                                                                   $source      non-empty printable contributor identifier (e.g. `ext:seo`, `house`)
     * @param HeadScope                                                                $scope       precedence tier of this contribution
     * @param string|null                                                              $title       document `<title>` candidate
     * @param string|null                                                              $description `<meta name="description">` candidate
     * @param string|null                                                              $canonical   `<link rel="canonical">` URL candidate (relative `/` or `http(s)://`)
     * @param string|null                                                              $robots      `<meta name="robots">` candidate
     * @param array<string, string>                                                    $meta        additional `<meta>` tags keyed by `name` or Open Graph `property`
     * @param list<array{rel: string, href: string, hreflang?: string, type?: string}> $links       `<link>` entries (e.g. `alternate` with `hreflang`)
     * @param list<array<string, mixed>>                                               $jsonLd      structured JSON-LD objects rendered as `application/ld+json`
     *
     * @throws \InvalidArgumentException when any identifier, meta key, or URL fails safety validation
     */
    public function __construct(
        string $source,
        public HeadScope $scope,
        ?string $title = null,
        ?string $description = null,
        ?string $canonical = null,
        ?string $robots = null,
        array $meta = [],
        array $links = [],
        array $jsonLd = [],
    ) {
        if (preg_match('/[\x00-\x1f\x7f]/', $source) === 1 || trim($source) === '') {
            throw new \InvalidArgumentException('Head contribution source must be a non-empty printable string.');
        }
        $this->source = trim($source);
        $this->title = self::normalizeOptionalText($title);
        $this->description = self::normalizeOptionalText($description);
        $this->canonical = $canonical !== null ? self::validateSafeUrl($canonical, 'canonical') : null;
        $this->robots = self::normalizeOptionalText($robots);

        $normalizedMeta = [];
        foreach ($meta as $key => $value) {
            if (preg_match('/[\x00-\x1f\x7f]/', $key) === 1 || trim($key) === '') {
                throw new \InvalidArgumentException('Head meta key must be a non-empty printable string.');
            }
            $normalizedMeta[strtolower(trim($key))] = trim($value);
        }
        ksort($normalizedMeta, \SORT_STRING);
        $this->meta = $normalizedMeta;

        $normalizedLinks = [];
        foreach ($links as $link) {
            $rel = trim($link['rel']);
            if ($rel === '' || preg_match('/[\x00-\x1f\x7f]/', $link['rel']) === 1) {
                throw new \InvalidArgumentException('Head link rel must be a non-empty printable string.');
            }
            $entry = [
                'rel' => strtolower($rel),
                'href' => self::validateSafeUrl($link['href'], 'link href'),
            ];
            if (isset($link['hreflang']) && trim($link['hreflang']) !== '') {
                $entry['hreflang'] = trim($link['hreflang']);
            }
            if (isset($link['type']) && trim($link['type']) !== '') {
                $entry['type'] = trim($link['type']);
            }
            $normalizedLinks[] = $entry;
        }
        $this->links = $normalizedLinks;
        $this->jsonLd = $jsonLd;
    }

    /**
     * Validates that a `<head>` URL is relative (`/...`) or `http(s)://` and free of control chars.
     *
     * @internal
     */
    public static function validateSafeUrl(string $url, string $label): string
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $url) === 1) {
            throw new \InvalidArgumentException(\sprintf('Head %s cannot contain control characters.', $label));
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            throw new \InvalidArgumentException(\sprintf('Head %s cannot be empty.', $label));
        }

        if (str_starts_with($trimmed, '//')) {
            throw new \InvalidArgumentException(\sprintf('Head %s cannot use a protocol-relative URL: %s', $label, $trimmed));
        }

        if (
            str_starts_with($trimmed, '/')
            || preg_match('#^https?://#i', $trimmed) === 1
        ) {
            return $trimmed;
        }

        throw new \InvalidArgumentException(\sprintf('Head %s must be a root-relative path or http(s) URL: %s', $label, $trimmed));
    }

    private static function normalizeOptionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
