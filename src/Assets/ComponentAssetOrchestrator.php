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

use Milpa\Live\ValueObjects\ComponentContract;
use Milpa\Live\ValueObjects\ComponentPresentation;

/**
 * Gathers what the components of one page declared, and emits it once.
 *
 * This is the seam a component previously did not have. Registering a component was always possible;
 * DRESSING one was not, because its stylesheet had to be patched into whichever package happened to
 * render it — so a plugin could contribute markup and behaviour but never a look, and the promise
 * that the component system was extensible by registry was false at exactly that point.
 *
 * Three payloads travel by this one seam — markup's styles, its script, and its words. Splitting
 * them would build the second system this was meant to end: today `milpa/admin` holds one component
 * system's look in a 4,849-line bundle and its words in a 414-string `private const`, and the two
 * have already drifted.
 *
 * The page hands over the contracts it is about to render — the same list
 * {@see \Milpa\Live\Contracts\Client\ClientRuntimeAdapterInterface::bootPayload()} already receives —
 * and gets back one `<style>` and one `<script>`. Emission is keyed by `name@version`, so a component
 * used fifty times costs its stylesheet once: the alternative, per-instance styling, was measured at
 * ~954 bytes an instance in a system that shipped it.
 *
 * Nothing here reaches the filesystem for anything a contract did not name, and nothing is written.
 */
final class ComponentAssetOrchestrator
{
    public function __construct(
        private readonly CssScoper $scoper = new CssScoper(),
        private readonly ComponentMessages $messages = new ComponentMessages(),
        private readonly ?PresentationOverrides $overrides = null,
    ) {
    }

    /**
     * Gathers what this page's components declared: read, scoped, deduplicated, ready to embed.
     *
     * @param array<int, ComponentContract> $contracts Every contract the page may render.
     * @param string                        $locale    The language this page is being read in.
     */
    public function collect(array $contracts, string $locale = ComponentMessages::DEFAULT_LOCALE): PageAssets
    {
        $styles = [];
        $scripts = [];
        $messages = [];
        $unreadable = [];
        $refused = [];
        $components = [];
        $seen = [];

        foreach ($contracts as $contract) {
            $key = $contract->name . '@' . $contract->contractVersion;
            if (isset($seen[$key])) {
                continue;
            }
            // Even an empty first declaration owns its version.
            $seen[$key] = true;
            $presentation = $contract->presentation();
            if (!$presentation->declaresAnything()) {
                continue;
            }

            $override = $this->overrides?->forComponent($contract->name);
            $css = $this->files($presentation->styles, $key, $unreadable);
            $js = $this->files($presentation->script, $key, $unreadable);
            $words = $this->words($contract, $override, $locale);

            // Scope both stylesheets to the component, with the authorized addition last.
            // Permission to restyle a component never authorizes a script on another page.
            array_push($css, ...$this->files($override?->styles, $key . ' (override)', $unreadable));
            if ($override?->script !== null) {
                $refused[$key] = 'an override may not carry a script';
            }
            if ($css === [] && $js === [] && $words === []) {
                continue;
            }

            $scoped = array_map(fn (string $style): string => $this->scoper->scope($style, $this->scopeFor($contract)), $css);
            $components[$key] = ['styles' => implode("\n", $scoped), 'scripts' => $js, 'messages' => $words];
            array_push($styles, ...$scoped);
            array_push($scripts, ...$js);
            foreach ($words as $name => $word) {
                $messages[$name] = $word;
            }
        }

        return new PageAssets(
            styles: implode("\n", $styles),
            scripts: $scripts,
            messages: $messages,
            emitted: array_keys($components),
            unreadable: $unreadable,
            refused: $refused,
            components: $components,
        );
    }

    /**
     * One declared path contributes at most one resource. An empty file is a
     * contribution too. Keep the last unreadable path under the original key.
     *
     * @param array<string, string> $unreadable
     *
     * @return list<string>
     */
    private function files(?string $path, string $key, array &$unreadable): array
    {
        if ($path === null) {
            return [];
        }
        $contents = $this->read($path);
        if ($contents === null) {
            $unreadable[$key] = $path;

            return [];
        }

        return [$contents];
    }

    /**
     * Components may share a word such as `label`. Preserve their namespace in
     * both the initial page and the live response. An override can translate
     * an existing key, but cannot add a new one.
     *
     * @return array<string, string>
     */
    private function words(ComponentContract $contract, ?ComponentPresentation $override, string $locale): array
    {
        $words = $this->messages->for($contract, $locale);
        if ($override?->messages !== null) {
            $overlay = new ComponentContract(
                name: $contract->name,
                contractVersion: $contract->contractVersion,
                presentation: $override,
            );
            $words = array_merge($words, array_intersect_key($this->messages->for($overlay, $locale), $words));
        }
        $result = [];
        foreach ($words as $key => $word) {
            $result[$contract->name . '.' . $key] = $word;
        }

        return $result;
    }

    /**
     * The selector every rule of this component is confined to.
     *
     * It is the marker the Alpine adapter already puts on every component root, so scoping costs no
     * renderer change and cannot drift from what is actually in the DOM.
     *
     * Private on purpose: a surface that wanted this would be about to write a rule for somebody
     * else's component, which is the thing this whole seam exists to make unnecessary.
     */
    private function scopeFor(ComponentContract $contract): string
    {
        return '[data-milpa-component="' . str_replace(['\\', '"'], ['\\\\', '\\"'], $contract->name) . '"]';
    }

    private function read(string $path): ?string
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }
}
