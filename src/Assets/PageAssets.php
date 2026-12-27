<?php

/**
 * This file is part of Milpa Live Web — the HTTP/HTML transport layer of the Milpa PHP framework.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/live-web
 */

declare(strict_types=1);

namespace Milpa\Live\Assets;

use Milpa\Live\Support\ClientRuntime;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\ClientAssets;

/**
 * Everything the components on one page declared, gathered once and ready to embed.
 *
 * `unreadable` is the reason this is a value object and not two strings. A component that names a
 * stylesheet it does not ship is a packaging defect that otherwise shows up as "the thing renders
 * but looks wrong" — a symptom no page can tell apart from a styling mistake. Naming it here keeps
 * the page rendering (a missing look is not worth a 500) while leaving the defect machine-readable
 * for whoever asks.
 *
 * There are two ways to put it on a page. {@see self::styleTag()} and {@see self::scriptTag()} embed the
 * bytes, which needs `'unsafe-inline'`. {@see self::clientAssets()} names them by URL and
 * {@see self::files()} is what the host's route answers with, which a strict policy allows (greenhouse
 * decisions/0675). The words are JSON either way: the browser never runs them.
 */
final readonly class PageAssets
{
    /**
     * @param array<int, string>                                                                           $scripts    Client scripts, in declaration order.
     * @param array<string, string>                                                                        $messages   Resolved words, keyed `component.key`.
     * @param array<int, string>                                                                           $emitted    `name@version` of every component that contributed.
     * @param array<string, string>                                                                        $unreadable `name@version` => the path it declared and does not ship.
     * @param array<string, string>                                                                        $refused    `name@version` => why part of an override was not honoured.
     * @param array<string, array{styles: string, scripts: list<string>, messages: array<string, string>}> $components
     *                                                                                                                 each contract's contribution, kept separate so a live response can add a newly-rendered contract once
     */
    public function __construct(
        public string $styles = '',
        public array $scripts = [],
        public array $messages = [],
        public array $emitted = [],
        public array $unreadable = [],
        public array $refused = [],
        public array $components = [],
    ) {
    }

    /**
     * Every contributed stylesheet, already scoped, as one tag — or nothing at all when no component
     * on this page declared one, because an empty `<style>` is noise in the source of every page.
     *
     * A strict `style-src` blocks this tag: use {@see self::clientAssets()} there.
     */
    public function styleTag(): string
    {
        if (trim($this->styles) === '') {
            return '';
        }

        return '<style data-milpa-assets="components"' . $this->componentMarker() . '>' . $this->styles . '</style>';
    }

    /**
     * Every contributed script as one tag, in declaration order, or nothing when there is none.
     *
     * A strict `script-src` blocks this tag: use {@see self::clientAssets()} there.
     */
    public function scriptTag(): string
    {
        if ($this->scripts === []) {
            return '';
        }

        return '<script data-milpa-assets="components"' . $this->componentMarker() . '>' . implode("\n", $this->scripts) . '</script>';
    }

    /**
     * The page's words as a payload the client can read, or nothing when there are none.
     *
     * JSON in a `type="application/json"` script rather than a JS assignment: the browser will not
     * execute it, so a translation carrying an apostrophe or a `</script>` cannot become code.
     */
    public function messagesTag(): string
    {
        if ($this->messages === []) {
            return '';
        }

        $json = json_encode($this->messages, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT);

        return '<script type="application/json" id="milpa-messages"' . $this->componentMarker() . '>' . $json . '</script>';
    }

    /**
     * The files behind this page's URLs: name => MIME type and bytes.
     *
     * A name depends only on its component and its content. So the route that serves them collects EVERY
     * contract the host knows and answers `files()[$name] ?? null`, whatever page asked, and may let the
     * browser keep the answer for good.
     *
     * @return array<string, array{type: string, body: string}>
     */
    public function files(): array
    {
        $files = [];
        foreach ($this->components as $key => $component) {
            foreach (self::filesOf($key, $component) as $file) {
                $files += $file;
            }
        }

        return $files;
    }

    /**
     * This page's component files as URLs under `$prefix`. Merge them into the {@see ClientAssets} the page
     * hands to {@see \Milpa\Live\Http\LiveBoot::html()}, which puts every script after the runtime it
     * registers with and before Alpine starts.
     */
    public function clientAssets(string $prefix): ClientAssets
    {
        $assets = ClientAssets::empty();
        foreach ($this->componentUrls($prefix) as $component) {
            $assets = $assets->with($component['urls']['scripts'], $component['urls']['styles']);
        }

        return $assets;
    }

    /**
     * {@see self::$components} with URLs under `$prefix` in place of the bytes — what a live response
     * carries so the browser can load a component the page did not have.
     *
     * @return array<string, array{styles: string, scripts: list<string>, messages: array<string, string>, urls: array{styles: list<string>, scripts: list<string>}}>
     */
    public function componentUrls(string $prefix): array
    {
        $urls = static fn (array $files): array => array_map(
            static fn (string $name): string => rtrim($prefix, '/') . '/' . $name,
            array_keys($files),
        );
        $components = [];
        foreach ($this->components as $key => $component) {
            $components[$key] = [
                'styles' => '',
                'scripts' => [],
                'messages' => $component['messages'],
                'urls' => array_map($urls, self::filesOf($key, $component)),
            ];
        }

        return $components;
    }

    /**
     * @param array{styles: string, scripts: list<string>, messages: array<string, string>} $component
     *
     * @return array{styles: array<string, array{type: string, body: string}>, scripts: array<string, array{type: string, body: string}>}
     */
    private static function filesOf(string $key, array $component): array
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(explode('@', $key, 2)[0])), '-');
        $slug = $slug !== '' ? $slug : 'component';
        $file = static fn (string $body, string $extension, string $type): array => trim($body) === ''
            ? []
            : [$slug . '.' . substr(hash('sha256', $body), 0, 12) . '.' . $extension => ['type' => $type, 'body' => $body]];

        return [
            'styles' => $file($component['styles'], 'css', 'text/css; charset=utf-8'),
            'scripts' => $file(implode("\n", $component['scripts']), 'js', ClientRuntime::contentType()),
        ];
    }

    /**
     * Whether this page has nothing to embed — including the case where every component that
     * declared something declared a file it does not ship, which is a defect, not an absence.
     */
    public function isEmpty(): bool
    {
        return $this->styleTag() === '' && $this->scriptTag() === '' && $this->messagesTag() === '';
    }

    /** Marks the contracts already present in the initial document so live reconciliation never emits them twice. */
    private function componentMarker(): string
    {
        if ($this->emitted === []) {
            return '';
        }

        return ' ' . Html::attrs(['data-milpa-components' => implode(' ', $this->emitted)]);
    }
}
