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

namespace Milpa\Live\Rendering;

use Milpa\Live\Support\Html;

/**
 * Pure HTML walker for typed tab child trees stored in {@see \Milpa\Live\ValueObjects\StateSnapshot} meta.
 *
 * Each node is a render-target-agnostic plain array
 * `{component, props, children}`. Trees fail closed: unknown components, non-array
 * entries, forbidden raw-HTML prop keys, and trees that exceed {@see MAX_DEPTH} or
 * {@see MAX_NODES} raise {@see \InvalidArgumentException}. Every emitted text node and
 * attribute is escaped through {@see Html::escape()} or {@see Html::attrs()}. Nested
 * children are declarative fragments of the parent tabs instance, so they omit live-wire
 * hooks that would otherwise point at a missing signed envelope.
 */
final readonly class TabChildrenRenderer
{
    /** Maximum nesting depth of a child tree. Root nodes in a tab sit at depth 0. */
    public const int MAX_DEPTH = 4;

    /** Maximum number of nodes allowed in one tab's child tree. */
    public const int MAX_NODES = 64;

    /**
     * Prop keys that would smuggle raw HTML into signed state.
     *
     * @var list<string>
     */
    private const array FORBIDDEN_PROP_KEYS = ['childrenhtml', 'rawhtml', 'innerhtml', 'outerhtml', 'html'];

    /**
     * Declarative child components this walker knows how to paint.
     *
     * @var list<string>
     */
    private const array SUPPORTED = ['stack', 'badge', 'callout', 'progress', 'disclosure', 'text'];

    /**
     * Components that may carry nested children.
     *
     * @var list<string>
     */
    private const array NESTING = ['stack', 'callout', 'disclosure'];

    /**
     * Renders one tabs panel's inner HTML from legacy string content and typed children.
     *
     * Absent or empty `children` keeps the historical escaped-content output. Non-empty
     * children with empty content emit only the child tree. When both are present, the
     * escaped content is wrapped in a paragraph and followed by the child tree.
     *
     * @param array<mixed> $tab One tab record from `StateSnapshot::$meta['tabs']`.
     *
     * @throws \InvalidArgumentException When `children` is present and is not a list, or when the tree is invalid.
     */
    public static function renderPanel(array $tab): string
    {
        $content = (string) ($tab['content'] ?? '');
        if (!\array_key_exists('children', $tab) || $tab['children'] === []) {
            return Html::escape($content);
        }

        $children = $tab['children'];
        if (!\is_array($children) || !\array_is_list($children)) {
            throw new \InvalidArgumentException('Tab children must be provided as a list.');
        }

        $childrenHtml = self::render($children);
        if ($content === '') {
            return $childrenHtml;
        }

        return '<p>' . Html::escape($content) . '</p>' . $childrenHtml;
    }

    /**
     * Renders a typed child-node list to escaped semantic `.mui-*` HTML.
     *
     * @param array<mixed> $children Declarative child nodes in document order.
     *
     * @throws \InvalidArgumentException When the tree is malformed or exceeds resource bounds.
     */
    public static function render(array $children): string
    {
        if (!\array_is_list($children)) {
            throw new \InvalidArgumentException('Tab children must be provided as a list.');
        }

        $remainingNodes = self::MAX_NODES;

        return self::renderList($children, 0, $remainingNodes, '0');
    }

    /**
     * @param list<mixed> $nodes
     * @param int         $remainingNodes Shared remaining node budget for this tab.
     */
    private static function renderList(array $nodes, int $depth, int &$remainingNodes, string $path): string
    {
        $html = '';
        foreach ($nodes as $index => $node) {
            $html .= self::renderNode($node, $depth, $remainingNodes, $path . '-' . $index);
        }

        return $html;
    }

    /**
     * @param int $remainingNodes Shared remaining node budget for this tab.
     */
    private static function renderNode(mixed $node, int $depth, int &$remainingNodes, string $path): string
    {
        if ($depth >= self::MAX_DEPTH) {
            throw new \InvalidArgumentException(sprintf(
                'Tab child tree exceeds the maximum depth of %d.',
                self::MAX_DEPTH,
            ));
        }
        if ($remainingNodes < 1) {
            throw new \InvalidArgumentException(sprintf(
                'Tab child tree exceeds the maximum of %d nodes.',
                self::MAX_NODES,
            ));
        }
        --$remainingNodes;

        if (!\is_array($node)) {
            throw new \InvalidArgumentException('Each tab child node must be a declarative array.');
        }

        $component = $node['component'] ?? null;
        if (!\is_string($component) || $component === '') {
            throw new \InvalidArgumentException('Tab child node component must be a non-empty identifier.');
        }
        if (!\in_array($component, self::SUPPORTED, true)) {
            throw new \InvalidArgumentException(sprintf(
                'Unsupported tab child component "%s".',
                $component,
            ));
        }

        $props = $node['props'] ?? [];
        if (!\is_array($props)) {
            throw new \InvalidArgumentException('Tab child node props must be a plain array.');
        }
        self::assertNoForbiddenKeys($props);

        $children = $node['children'] ?? [];
        if (!\is_array($children) || !\array_is_list($children)) {
            throw new \InvalidArgumentException('Tab child node children must be a list.');
        }
        if ($children !== [] && !\in_array($component, self::NESTING, true)) {
            throw new \InvalidArgumentException(sprintf(
                'Tab child component "%s" cannot contain nested children.',
                $component,
            ));
        }

        return match ($component) {
            'stack' => self::renderStack($props, $children, $depth, $remainingNodes, $path),
            'badge' => self::renderBadge($props),
            'callout' => self::renderCallout($props, $children, $depth, $remainingNodes, $path),
            'progress' => self::renderProgress($props, $path),
            'disclosure' => self::renderDisclosure($props, $children, $depth, $remainingNodes, $path),
            'text' => self::renderText($props),
        };
    }

    /**
     * @param array<mixed> $value Props or a nested props value to scan.
     */
    private static function assertNoForbiddenKeys(array $value): void
    {
        foreach ($value as $key => $nested) {
            if (\is_string($key) && \in_array(strtolower($key), self::FORBIDDEN_PROP_KEYS, true)) {
                throw new \InvalidArgumentException(sprintf(
                    'Tab child props cannot include the raw HTML key "%s".',
                    $key,
                ));
            }
            if (\is_array($nested)) {
                self::assertNoForbiddenKeys($nested);
            }
        }
    }

    /**
     * @param array<mixed> $props
     * @param list<mixed>  $children
     * @param int          $remainingNodes Shared remaining node budget for this tab.
     */
    private static function renderStack(
        array $props,
        array $children,
        int $depth,
        int &$remainingNodes,
        string $path,
    ): string {
        $direction = (string) ($props['direction'] ?? 'vertical');
        $gap = (string) ($props['gap'] ?? 'md');
        $align = (string) ($props['align'] ?? 'stretch');
        $justify = (string) ($props['justify'] ?? 'start');
        $wrap = (bool) ($props['wrap'] ?? false);
        $dividers = (bool) ($props['dividers'] ?? false);

        $baseClass = $direction === 'horizontal' ? 'mui-cluster' : 'mui-stack';
        $classes = [$baseClass];
        if (\in_array($gap, ['none', 'xs', 'sm', 'lg', 'xl'], true)) {
            $classes[] = $baseClass . '--' . $gap;
        }

        $attrs = Html::attrs([
            'class' => implode(' ', $classes),
            'data-direction' => $direction,
            'data-align' => $align,
            'data-justify' => $justify,
            'data-wrap' => $wrap ? 'true' : 'false',
            'data-dividers' => $dividers ? 'true' : 'false',
        ]);

        return '<div ' . $attrs . '>' . self::renderList($children, $depth + 1, $remainingNodes, $path) . '</div>';
    }

    /**
     * @param array<mixed> $props
     */
    private static function renderBadge(array $props): string
    {
        $label = (string) ($props['label'] ?? '');
        $tone = (string) ($props['tone'] ?? 'neutral');
        $size = (string) ($props['size'] ?? 'md');
        $dot = (bool) ($props['dot'] ?? false);

        $classes = ['mui-badge'];
        if ($size === 'sm' || $size === 'lg') {
            $classes[] = 'mui-badge--' . $size;
        }
        if ($tone !== 'neutral') {
            $classes[] = 'mui-badge--' . $tone;
        }
        if ($dot) {
            $classes[] = 'mui-badge--dot';
        }

        $attrs = Html::attrs([
            'class' => implode(' ', $classes),
            'data-tone' => $tone,
        ]);

        return '<span ' . $attrs . '>' . Html::escape($label) . '</span>';
    }

    /**
     * @param array<mixed> $props
     * @param list<mixed>  $children
     * @param int          $remainingNodes Shared remaining node budget for this tab.
     */
    private static function renderCallout(
        array $props,
        array $children,
        int $depth,
        int &$remainingNodes,
        string $path,
    ): string {
        $title = (string) ($props['title'] ?? '');
        $body = (string) ($props['body'] ?? '');
        $tone = (string) ($props['tone'] ?? 'note');
        $urgency = (string) ($props['urgency'] ?? ($tone === 'danger' ? 'assertive' : 'polite'));

        $cssTone = match ($tone) {
            'tip' => 'tip',
            'success' => 'success',
            'info' => 'info',
            'warning' => 'warning',
            'danger' => 'danger',
            default => 'note',
        };

        $attrs = Html::attrs([
            'class' => 'mui-callout mui-callout--' . $cssTone,
            'role' => $urgency === 'assertive' ? 'alert' : 'status',
            'aria-live' => $urgency === 'assertive' ? 'assertive' : 'polite',
            'data-tone' => $tone,
        ]);

        $inner = '<div class="mui-callout__content">';
        if ($title !== '') {
            $inner .= '<p class="mui-callout__title">' . Html::escape($title) . '</p>';
        }
        if ($body !== '') {
            $inner .= '<div class="mui-callout__body"><p>' . Html::escape($body) . '</p></div>';
        }
        $inner .= self::renderList($children, $depth + 1, $remainingNodes, $path);
        $inner .= '</div>';

        return '<div ' . $attrs . '>' . $inner . '</div>';
    }

    /**
     * @param array<mixed> $props
     */
    private static function renderProgress(array $props, string $path): string
    {
        $max = is_numeric($props['max'] ?? null) ? (float) $props['max'] : 100.0;
        $max = is_finite($max) && $max > 0.0 ? $max : 100.0;
        $value = is_numeric($props['value'] ?? null) ? (float) $props['value'] : 0.0;
        $value = is_finite($value) ? max(0.0, min($max, $value)) : 0.0;
        $indeterminate = (bool) ($props['indeterminate'] ?? false);
        $label = (string) ($props['label'] ?? '');
        $tone = (string) ($props['tone'] ?? 'accent');
        $size = (string) ($props['size'] ?? 'md');
        $showValue = \array_key_exists('showValue', $props) ? (bool) $props['showValue'] : true;

        $pct = (int) round(($value / $max) * 100.0);
        $barClasses = ['mui-progress'];
        if ($tone !== 'accent') {
            $barClasses[] = 'mui-progress--' . $tone;
        }
        if ($size === 'sm' || $size === 'lg') {
            $barClasses[] = 'mui-progress--' . $size;
        }

        $rootAttrs = Html::attrs([
            'class' => 'mui-progress-group',
        ]);

        $labelId = 'mui-tab-progress-' . $path . '-label';
        $header = '';
        if ($label !== '') {
            $header .= '<span class="mui-progress-group__label" id="' . Html::escape($labelId) . '">' . Html::escape($label) . '</span>';
        }
        if ($showValue && !$indeterminate) {
            $header .= '<span class="mui-progress-group__value">' . $pct . '%</span>';
        }

        $trackAttrs = Html::attrs([
            'class' => implode(' ', $barClasses),
            'role' => 'progressbar',
            'aria-labelledby' => $label !== '' ? $labelId : null,
            'aria-label' => $label === '' ? 'Progress' : null,
            'aria-valuemin' => '0',
            'aria-valuemax' => self::ariaDecimal($max),
            'aria-valuenow' => $indeterminate ? null : self::ariaDecimal($value),
            'data-indeterminate' => $indeterminate ? 'true' : 'false',
        ]);

        $barHtml = $indeterminate
            ? '<span class="mui-progress__bar"></span>'
            : '<span class="mui-progress__bar" style="width:' . $pct . '%"></span>';

        return '<div ' . $rootAttrs . '>'
            . $header
            . '<div ' . $trackAttrs . '>' . $barHtml . '</div>'
            . '</div>';
    }

    /**
     * @param array<mixed> $props
     * @param list<mixed>  $children
     * @param int          $remainingNodes Shared remaining node budget for this tab.
     */
    private static function renderDisclosure(
        array $props,
        array $children,
        int $depth,
        int &$remainingNodes,
        string $path,
    ): string {
        $open = (bool) ($props['open'] ?? false);
        $title = (string) ($props['title'] ?? '');
        $summary = (string) ($props['summary'] ?? '');
        $body = (string) ($props['body'] ?? '');
        $name = (string) ($props['name'] ?? '');
        $appearance = (string) ($props['appearance'] ?? 'bordered');

        $classes = ['mui-disclosure'];
        if ($appearance === 'ghost' || $appearance === 'card') {
            $classes[] = 'mui-disclosure--' . $appearance;
        }

        $rootAttrs = Html::attrs([
            'class' => implode(' ', $classes),
            'name' => $name !== '' ? $name : null,
            'open' => $open ? 'open' : null,
        ]);

        $metaHtml = $summary !== ''
            ? '<span class="mui-disclosure__meta"><span class="mui-badge">' . Html::escape($summary) . '</span></span>'
            : '';
        $summaryHtml = '<summary class="mui-disclosure__trigger">'
            . Html::escape($title)
            . $metaHtml
            . '<span class="mui-disclosure__chevron" aria-hidden="true"></span>'
            . '</summary>';

        $bodyHtml = '';
        if ($body !== '') {
            $bodyHtml .= '<p>' . Html::escape($body) . '</p>';
        }
        $bodyHtml .= self::renderList($children, $depth + 1, $remainingNodes, $path);

        return '<details ' . $rootAttrs . '>'
            . $summaryHtml
            . '<div class="mui-disclosure__body">' . $bodyHtml . '</div>'
            . '</details>';
    }

    /**
     * @param array<mixed> $props
     */
    private static function renderText(array $props): string
    {
        $value = (string) ($props['value'] ?? $props['text'] ?? '');
        $inline = (bool) ($props['inline'] ?? false);
        $escaped = Html::escape($value);

        return $inline ? '<span>' . $escaped . '</span>' : '<p>' . $escaped . '</p>';
    }

    /** Expand a finite, nonnegative progress number without rounding small fractions to zero. */
    private static function ariaDecimal(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }

        $number = json_encode($value, \JSON_THROW_ON_ERROR);
        if (!str_contains($number, 'e')) {
            return $number;
        }

        [$mantissa, $exponent] = explode('e', $number);
        $digits = rtrim(str_replace('.', '', $mantissa), '0');
        $point = 1 + (int) $exponent;
        if ($point <= 0) {
            return '0.' . str_repeat('0', -$point) . $digits;
        }

        return $point >= strlen($digits)
            ? str_pad($digits, $point, '0')
            : substr($digits, 0, $point) . '.' . substr($digits, $point);
    }
}
