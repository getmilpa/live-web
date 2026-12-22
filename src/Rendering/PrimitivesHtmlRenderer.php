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

use Milpa\Interfaces\Event\MilpaEventDispatcherInterface;
use Milpa\Live\Contracts\Client\ClientRuntimeAdapterInterface;
use Milpa\Live\Contracts\Component\ComponentDefinitionInterface;
use Milpa\Live\Contracts\Rendering\ComponentRendererInterface;
use Milpa\Live\Contracts\Transport\StateTransferCodecInterface;
use Milpa\Live\Events\LiveEventEmitter;
use Milpa\Live\Support\Html;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\RenderResult;
use Milpa\Live\ValueObjects\RenderTarget;

/**
 * HTML {@see ComponentRendererInterface} for the orthogonal Dynamic UI v2 primitive family:
 * `stack`, `badge`, `callout`, `progress`, `tabs`, and `disclosure`.
 *
 * Every primitive emits semantic `.mui-*` markup from `milpa-components.css`, strict HTML
 * escaping via {@see Html::escape()}, accessible ARIA roles/states, and the signed
 * `application/milpa+xhtml` state envelope so interactive primitives (`progress`, `tabs`,
 * `disclosure`) operate directly over the live wire.
 */
final readonly class PrimitivesHtmlRenderer implements ComponentRendererInterface
{
    /** @var list<string> */
    public const SUPPORTED = [
        'stack',
        'badge',
        'callout',
        'progress',
        'tabs',
        'disclosure',
    ];

    public function __construct(
        private ClientRuntimeAdapterInterface $client,
        private StateTransferCodecInterface $codec,
        private ?MilpaEventDispatcherInterface $dispatcher = null,
    ) {
        LiveEventEmitter::declareTo($dispatcher);
    }

    /**
     * Reports whether this renderer serves the requested target format (`RenderTarget::HTML` only).
     */
    public function supportsTarget(RenderTarget $target): bool
    {
        return $target === RenderTarget::HTML;
    }

    /**
     * Renders one Dynamic UI v2 primitive (`stack`, `badge`, `callout`, `progress`, `tabs`, or
     * `disclosure`) into escaped semantic HTML plus its signed state envelope.
     *
     * @throws \InvalidArgumentException When the component contract name is outside {@see SUPPORTED}.
     */
    public function render(ComponentDefinitionInterface $component, RenderRequest $request): RenderResult
    {
        $contract = $component::contract();
        if (!\in_array($contract->name, self::SUPPORTED, true)) {
            throw new \InvalidArgumentException(sprintf(
                'PrimitivesHtmlRenderer only renders [%s], got "%s".',
                implode(', ', self::SUPPORTED),
                $contract->name,
            ));
        }

        return LiveEventEmitter::withRendering(
            $this->dispatcher,
            $contract->name,
            $request,
            function () use ($component, $request, $contract): RenderResult {
                $state = $request->state ?? $component->mount($request->props, $request->context);
                $envelope = $this->codec->encodeState($state);
                $baseRoot = $this->client->rootAttributes($contract, $state);

                $markup = match ($contract->name) {
                    'stack' => $this->renderStack($state->componentId, $state->meta, $request->props, $baseRoot),
                    'badge' => $this->renderBadge($state->componentId, $state->meta, $baseRoot),
                    'callout' => $this->renderCallout($state->componentId, $state->meta, $baseRoot),
                    'progress' => $this->renderProgress($state->componentId, $state->data, $state->meta, $baseRoot),
                    'tabs' => $this->renderTabs($state->componentId, $state->data, $state->meta, $baseRoot),
                    'disclosure' => $this->renderDisclosure($state->componentId, $state->data, $state->meta, $request->props, $baseRoot),
                };

                $output = $markup . "\n" . $this->envelopeScript($state->componentId, $envelope);

                return new RenderResult(
                    output: $output,
                    state: $state,
                    assets: $this->client->assets(),
                    format: RenderTarget::HTML,
                );
            },
        );
    }

    /**
     * @param array<string, mixed>  $meta
     * @param array<string, mixed>  $props
     * @param array<string, string> $baseRoot
     */
    private function renderStack(string $id, array $meta, array $props, array $baseRoot): string
    {
        $direction = (string) ($meta['direction'] ?? 'vertical');
        $gap = (string) ($meta['gap'] ?? 'md');
        $align = (string) ($meta['align'] ?? 'stretch');
        $justify = (string) ($meta['justify'] ?? 'start');
        $wrap = (bool) ($meta['wrap'] ?? false);
        $dividers = (bool) ($meta['dividers'] ?? false);

        $baseClass = $direction === 'horizontal' ? 'mui-cluster' : 'mui-stack';
        $classes = [$baseClass];
        if (\in_array($gap, ['none', 'xs', 'sm', 'lg', 'xl'], true)) {
            $classes[] = $baseClass . '--' . $gap;
        }

        $attrs = Html::attrs(array_merge($baseRoot, [
            'class' => implode(' ', $classes),
            'data-milpa-component-id' => $id,
            'data-direction' => $direction,
            'data-align' => $align,
            'data-justify' => $justify,
            'data-wrap' => $wrap ? 'true' : 'false',
            'data-dividers' => $dividers ? 'true' : 'false',
        ]));

        $children = trim((string) ($props['childrenHtml'] ?? ''));

        return '<div ' . $attrs . '>' . $children . '</div>';
    }

    /**
     * @param array<string, mixed>  $meta
     * @param array<string, string> $baseRoot
     */
    private function renderBadge(string $id, array $meta, array $baseRoot): string
    {
        $label = (string) ($meta['label'] ?? '');
        $tone = (string) ($meta['tone'] ?? 'neutral');
        $size = (string) ($meta['size'] ?? 'md');
        $dot = (bool) ($meta['dot'] ?? false);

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

        $attrs = Html::attrs(array_merge($baseRoot, [
            'class' => implode(' ', $classes),
            'data-milpa-component-id' => $id,
            'data-tone' => $tone,
        ]));

        return '<span ' . $attrs . '>' . Html::escape($label) . '</span>';
    }

    /**
     * @param array<string, mixed>  $meta
     * @param array<string, string> $baseRoot
     */
    private function renderCallout(string $id, array $meta, array $baseRoot): string
    {
        $title = (string) ($meta['title'] ?? '');
        $body = (string) ($meta['body'] ?? '');
        $tone = (string) ($meta['tone'] ?? 'note');
        $urgency = (string) ($meta['urgency'] ?? 'polite');

        $cssTone = match ($tone) {
            'tip' => 'tip',
            'success' => 'success',
            'info' => 'info',
            'warning' => 'warning',
            'danger' => 'danger',
            default => 'note',
        };

        $attrs = Html::attrs(array_merge($baseRoot, [
            'class' => 'mui-callout mui-callout--' . $cssTone,
            'role' => $urgency === 'assertive' ? 'alert' : 'status',
            'aria-live' => $urgency,
            'data-milpa-component-id' => $id,
            'data-tone' => $tone,
        ]));

        $inner = '<div class="mui-callout__content">';
        if ($title !== '') {
            $inner .= '<p class="mui-callout__title">' . Html::escape($title) . '</p>';
        }
        if ($body !== '') {
            $inner .= '<div class="mui-callout__body"><p>' . Html::escape($body) . '</p></div>';
        }
        $inner .= '</div>';

        return '<div ' . $attrs . '>' . $inner . '</div>';
    }

    /** Expand a finite, nonnegative progress number without rounding small fractions to zero. */
    private static function ariaDecimal(float $value): string
    {
        if ($value === 0.0) {
            return '0';
        }

        // JSON supplies locale-independent digits. Its exponent form has one digit before the point.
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

    /**
     * @param array<string, mixed>  $data
     * @param array<string, mixed>  $meta
     * @param array<string, string> $baseRoot
     */
    private function renderProgress(string $id, array $data, array $meta, array $baseRoot): string
    {
        $max = is_numeric($data['max'] ?? null) ? (float) $data['max'] : 100.0;
        $max = is_finite($max) && $max > 0.0 ? $max : 100.0;
        $value = is_numeric($data['value'] ?? null) ? (float) $data['value'] : 0.0;
        $value = is_finite($value) ? max(0.0, min($max, $value)) : 0.0;
        $indeterminate = (bool) ($data['indeterminate'] ?? false);
        $label = (string) ($meta['label'] ?? '');
        $tone = (string) ($meta['tone'] ?? 'accent');
        $size = (string) ($meta['size'] ?? 'md');
        $showValue = (bool) ($meta['showValue'] ?? true);

        $pct = (int) round(($value / $max) * 100.0);
        $barClasses = ['mui-progress'];
        if ($tone !== 'accent') {
            $barClasses[] = 'mui-progress--' . $tone;
        }
        if ($size === 'sm' || $size === 'lg') {
            $barClasses[] = 'mui-progress--' . $size;
        }

        $rootAttrs = Html::attrs(array_merge($baseRoot, [
            'class' => 'mui-progress-group',
            'data-milpa-component-id' => $id,
            'x-data' => $this->componentWireData($id),
        ]));

        $labelId = $id . '-label';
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
     * @param array<string, mixed>  $data
     * @param array<string, mixed>  $meta
     * @param array<string, string> $baseRoot
     *
     * @throws \InvalidArgumentException When a tab's `children` value is present and is not a list, or when a typed child tree is invalid.
     */
    private function renderTabs(string $id, array $data, array $meta, array $baseRoot): string
    {
        $activeTab = (string) ($data['activeTab'] ?? '');
        $tabs = \is_array($meta['tabs'] ?? null) ? $meta['tabs'] : [];
        $variant = (string) ($meta['variant'] ?? 'line');
        $size = (string) ($meta['size'] ?? 'md');
        $orientation = (string) ($meta['orientation'] ?? 'horizontal');
        $busy = (bool) ($meta['busy'] ?? false);

        $rootAttrs = Html::attrs(array_merge($baseRoot, [
            'class' => 'mui-stack mui-stack--sm',
            'data-milpa-component-id' => $id,
            'data-active-tab' => $activeTab,
            'x-data' => $this->componentWireData($id),
        ]));

        $listClasses = ['mui-tabs'];
        if ($variant === 'pill') {
            $listClasses[] = 'mui-tabs--pill';
        }
        if ($size === 'sm') {
            $listClasses[] = 'mui-tabs--sm';
        }

        $listAttrs = Html::attrs([
            'class' => implode(' ', $listClasses),
            'role' => 'tablist',
            'aria-orientation' => $orientation === 'vertical' ? 'vertical' : null,
            'aria-busy' => $busy ? 'true' : null,
            ':aria-busy' => $busy ? null : "busy ? 'true' : 'false'",
            '@keydown' => 'moveTabFocus($event)',
            '@focusin' => 'syncTabStop($event)',
            '@focusout' => 'syncTabStop($event)',
        ]);

        $buttons = [];
        $panels = [];

        foreach ($tabs as $tab) {
            if (!\is_array($tab)) {
                continue;
            }
            $tabId = (string) ($tab['id'] ?? '');
            if ($tabId === '') {
                continue;
            }
            $tabLabel = (string) ($tab['label'] ?? $tabId);
            $tabBadge = (string) ($tab['badge'] ?? '');
            $disabled = (bool) ($tab['disabled'] ?? false);
            $selected = $tabId === $activeTab;

            $btnId = $id . '-tab-' . $tabId;
            $panelId = $id . '-panel-' . $tabId;

            $btnAttrs = Html::attrs([
                'type' => 'button',
                'class' => 'mui-tabs__tab',
                'role' => 'tab',
                'id' => $btnId,
                'aria-controls' => $panelId,
                'aria-selected' => $selected ? 'true' : 'false',
                'tabindex' => $selected && !$disabled ? '0' : '-1',
                'disabled' => $disabled ? 'disabled' : null,
                'data-milpa-key' => 'tab-' . $tabId,
                'data-milpa-tab' => $tabId,
                '@click' => $disabled ? null : "act('select', { tab: \$el.dataset.milpaTab })",
                ':aria-disabled' => $disabled ? null : "busy ? 'true' : 'false'",
            ]);

            $badgeHtml = $tabBadge !== '' ? ' <span class="mui-badge">' . Html::escape($tabBadge) . '</span>' : '';
            $buttons[] = '<button ' . $btnAttrs . '>' . Html::escape($tabLabel) . $badgeHtml . '</button>';

            $panelAttrs = Html::attrs([
                'class' => 'mui-tabs__panel',
                'role' => 'tabpanel',
                'id' => $panelId,
                'aria-labelledby' => $btnId,
                'tabindex' => '0',
                'data-milpa-key' => 'panel-' . $tabId,
                'hidden' => $selected ? null : 'hidden',
            ]);
            $panels[] = '<div ' . $panelAttrs . '>' . TabChildrenRenderer::renderPanel($tab) . '</div>';
        }

        return '<div ' . $rootAttrs . '>'
            . '<div ' . $listAttrs . '>' . implode('', $buttons) . '</div>'
            . implode('', $panels)
            . '</div>';
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, mixed>  $meta
     * @param array<string, mixed>  $props
     * @param array<string, string> $baseRoot
     */
    private function renderDisclosure(string $id, array $data, array $meta, array $props, array $baseRoot): string
    {
        $open = (bool) ($data['open'] ?? false);
        $title = (string) ($meta['title'] ?? '');
        $summary = (string) ($meta['summary'] ?? '');
        $body = (string) ($meta['body'] ?? '');
        $name = (string) ($meta['name'] ?? '');
        $appearance = (string) ($meta['appearance'] ?? 'bordered');
        $children = trim((string) ($props['childrenHtml'] ?? ''));

        $classes = ['mui-disclosure'];
        if ($appearance === 'ghost' || $appearance === 'card') {
            $classes[] = 'mui-disclosure--' . $appearance;
        }

        $rootAttrs = Html::attrs(array_merge($baseRoot, [
            'class' => implode(' ', $classes),
            'name' => $name !== '' ? $name : null,
            'data-milpa-component-id' => $id,
            'data-milpa-controlled' => 'true',
            'open' => $open ? 'open' : null,
            'x-data' => $this->componentWireData($id),
        ]));

        $metaHtml = $summary !== ''
            ? '<span class="mui-disclosure__meta"><span class="mui-badge">' . Html::escape($summary) . '</span></span>'
            : '';
        // A named sibling may have closed this element since its state was signed.
        $summaryHtml = '<summary class="mui-disclosure__trigger" @click.prevent="act(\'toggle\', { open: !$el.closest(\'details\').open })">'
            . Html::escape($title)
            . $metaHtml
            . '<span class="mui-disclosure__chevron" aria-hidden="true"></span>'
            . '</summary>';

        $bodyHtml = '';
        if ($body !== '') {
            $bodyHtml .= '<p>' . Html::escape($body) . '</p>';
        }
        $bodyHtml .= $children;

        return '<details ' . $rootAttrs . '>'
            . $summaryHtml
            . '<div class="mui-disclosure__body">' . $bodyHtml . '</div>'
            . '</details>';
    }

    private function componentWireData(string $componentId): string
    {
        return 'milpaComponent(' . json_encode(
            ['componentId' => $componentId],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ) . ')';
    }

    private function envelopeScript(string $componentId, string $envelope): string
    {
        return '<script type="application/milpa+xhtml" data-milpa-state="'
            . Html::escape($componentId)
            . '">'
            . $envelope
            . '</script>';
    }
}
