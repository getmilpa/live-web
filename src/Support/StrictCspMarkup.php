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

namespace Milpa\Live\Support;

/**
 * Judges rendered HTML against a strict Content-Security-Policy — `default-src 'self'`, with no
 * `'unsafe-inline'` and no `'unsafe-eval'` — before a browser does.
 *
 * Two different things break there and neither raises an error in PHP: what the browser refuses to run or
 * apply (inline script, inline style, `on*` attributes), and what the CSP build of Alpine cannot interpret
 * (any expression that is not a property path), which it only warns about in the console. A house points
 * its page tests at {@see self::violations()} to find both while migrating.
 *
 * What it cannot see: whether a named method exists, and whether the value under `x-model` is the
 * getter/setter pair writing needs. A browser under the header answers those (docs/CSP-MIGRATION.md).
 */
final class StrictCspMarkup
{
    private const string TAG = '~<!--.*?-->|<([a-zA-Z][^\s/>]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>~s';

    private const string ATTRIBUTE = '~([^\s"\'<>/=]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~';

    private const string PATH = '(?!(?:true|false|null|undefined|this)\b)[A-Za-z_$][\w$]*(?:\.[\w$]+)*';

    /** Types the browser runs, or that steer what it runs. Every other type is a data block. */
    private const string EXECUTABLE = '~^(?:module|importmap|speculationrules|(?:text|application)/(?:x-)?(?:java|ecma|live|j)script[\d.]*)?$~i';

    /**
     * What a strict policy would block or leave dead in `$html`, in document order. Empty when nothing would.
     *
     * @return list<string>
     */
    public static function violations(string $html): array
    {
        $found = [];
        $offset = 0;
        while (preg_match(self::TAG, $html, $match, \PREG_OFFSET_CAPTURE, $offset) === 1) {
            $offset = $match[0][1] + \strlen($match[0][0]);
            if (!isset($match[1])) {
                continue; // a comment
            }
            $tag = strtolower($match[1][0]);
            $attributes = self::attributes($match[2][0]);

            if ($tag === 'style') {
                $found[] = '<style>: an inline stylesheet';
            }
            if ($tag === 'script' && !isset($attributes['src']) && self::runs($attributes['type'] ?? '')) {
                $found[] = '<script>: inline code';
            }
            foreach ($attributes as $name => $value) {
                $reason = self::reason((string) $name, $value);
                if ($reason !== null) {
                    $found[] = \sprintf('<%s> %s="%s": %s', $tag, $name, $value, $reason);
                }
            }

            // The content of these is text, not markup, whatever it looks like.
            if (\in_array($tag, ['script', 'style', 'textarea', 'title'], true)) {
                $end = stripos($html, '</' . $tag, $offset);
                $offset = $end === false ? \strlen($html) : $end;
            }
        }

        return $found;
    }

    /** @return array<string, string> */
    private static function attributes(string $source): array
    {
        preg_match_all(self::ATTRIBUTE, $source, $matches, \PREG_SET_ORDER);
        $attributes = [];
        foreach ($matches as $match) {
            $value = ($match[2] ?? '') . ($match[3] ?? '') . ($match[4] ?? '');
            $attributes[strtolower($match[1])] ??= html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    }

    private static function runs(string $type): bool
    {
        return preg_match(self::EXECUTABLE, trim(explode(';', $type, 2)[0])) === 1;
    }

    private static function reason(string $name, string $value): ?string
    {
        return match (true) {
            $name === 'style' => 'an inline style',
            str_starts_with($name, 'on') => 'an inline event handler',
            \in_array($name, ['href', 'src', 'action', 'formaction', 'xlink:href'], true)
                && preg_match('~^[\s\x00-\x1f]*javascript:~i', $value) === 1 => 'a script URL',
            preg_match('~^(?:x-|@|:)~', $name) === 1 && !self::interpretable($name, $value) => 'not a property path, so the CSP build of Alpine cannot interpret it',
            default => null,
        };
    }

    private static function interpretable(string $name, string $value): bool
    {
        if (preg_match('~^x-(?:cloak|ignore|ref|transition|teleport)\b~', $name) === 1) {
            return true; // these take a name or a selector, never an expression
        }
        $value = trim($value);
        if ($value === '') {
            return preg_match('~^(?:@|x-on:)~', $name) === 1; // a bare listener is only its modifiers; the rest read a value
        }
        $pattern = $name === 'x-for' ? '(?:\w+|\(\s*\w+(?:\s*,\s*\w+)*\s*\))\s+(?:in|of)\s+' . self::PATH : self::PATH;

        return preg_match('~^' . $pattern . '$~D', $value) === 1;
    }
}
