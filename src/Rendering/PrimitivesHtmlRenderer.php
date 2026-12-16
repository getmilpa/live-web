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
        if ($gap === 'sm' || $gap === 'lg') {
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
        $dot = (bool) ($meta['dot'] ?? false);

        $classes = ['mui-badge'];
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
            'tip', 'success' => 'tip',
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

        return '<aside ' . $attrs . '>' . $inner . '</aside>';
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, mixed>  $meta
     * @param array<string, string> $baseRoot
     */
    private function renderProgress(string $id, array $data, array $meta, array $baseRoot): string
    {
        $max = is_numeric($data['max'] ?? null) && (float) $data['max'] > 0.0 ? (float) $data['max'] : 100.0;
        $value = is_numeric($data['value'] ?? null) ? max(0.0, min($max, (float) $data['value'])) : 0.0;
        $indeterminate = (bool) ($data['indeterminate'] ?? false);
        $label = (string) ($meta['label'] ?? '');
        $tone = (string) ($meta['tone'] ?? 'accent');
        $showValue = (bool) ($meta['showValue'] ?? true);

        $pct = (int) round(($value / $max) * 100.0);
        $barClasses = ['mui-progress'];
        if ($tone !== 'accent') {
            $barClasses[] = 'mui-progress--' . $tone;
        }

        $rootAttrs = Html::attrs(array_merge($baseRoot, [
            'class' => 'mui-stack mui-stack--sm',
            'data-milpa-component-id' => $id,
            'x-data' => $this->componentWireData($id),
        ]));

        $header = '';
        if ($label !== '' || ($showValue && !$indeterminate)) {
            $header .= '<div class="mui-cluster mui-cluster--sm">';
            if ($label !== '') {
                $header .= '<span>' . Html::escape($label) . '</span>';
            }
            if ($showValue && !$indeterminate) {
                $header .= '<span class="mui-badge">' . $pct . '%</span>';
            }
            $header .= '</div>';
        }

        $trackAttrs = Html::attrs([
            'class' => implode(' ', $barClasses),
            'role' => 'progressbar',
            'aria-label' => $label !== '' ? $label : 'Progress',
            'aria-valuemin' => '0',
            'aria-valuemax' => (string) $max,
            'aria-valuenow' => $indeterminate ? null : (string) $value,
            'data-indeterminate' => $indeterminate ? 'true' : 'false',
        ]);

        $barWidth = $indeterminate ? '100%' : ($pct . '%');

        return '<div ' . $rootAttrs . '>'
            . $header
            . '<div ' . $trackAttrs . '><span class="mui-progress__bar" style="width:' . $barWidth . '"></span></div>'
            . '</div>';
    }

    /**
     * @param array<string, mixed>  $data
     * @param array<string, mixed>  $meta
     * @param array<string, string> $baseRoot
     */
    private function renderTabs(string $id, array $data, array $meta, array $baseRoot): string
    {
        $activeTab = (string) ($data['activeTab'] ?? '');
        $tabs = \is_array($meta['tabs'] ?? null) ? $meta['tabs'] : [];
        $variant = (string) ($meta['variant'] ?? 'line');

        $rootAttrs = Html::attrs(array_merge($baseRoot, [
            'class' => 'mui-stack mui-stack--sm',
            'data-milpa-component-id' => $id,
            'data-active-tab' => $activeTab,
            'x-data' => $this->componentWireData($id),
        ]));

        $listClass = $variant === 'pill' ? 'mui-tabs mui-tabs--pill' : 'mui-tabs';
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
            $tabContent = (string) ($tab['content'] ?? '');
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
                'tabindex' => $selected ? '0' : '-1',
                'disabled' => $disabled ? 'disabled' : null,
                'data-milpa-key' => 'tab-' . $tabId,
                'data-milpa-tab' => $tabId,
                '@click' => $disabled ? null : "act('select', { tab: \$el.dataset.milpaTab })",
                ':disabled' => $disabled ? null : 'busy',
            ]);

            $badgeHtml = $tabBadge !== '' ? ' <span class="mui-badge">' . Html::escape($tabBadge) . '</span>' : '';
            $buttons[] = '<button ' . $btnAttrs . '>' . Html::escape($tabLabel) . $badgeHtml . '</button>';

            $panelAttrs = Html::attrs([
                'class' => 'mui-tabs__panel',
                'role' => 'tabpanel',
                'id' => $panelId,
                'aria-labelledby' => $btnId,
                'data-milpa-key' => 'panel-' . $tabId,
                'hidden' => $selected ? null : 'hidden',
            ]);
            $panels[] = '<div ' . $panelAttrs . '>' . Html::escape($tabContent) . '</div>';
        }

        return '<div ' . $rootAttrs . '>'
            . '<div class="' . $listClass . '" role="tablist">' . implode('', $buttons) . '</div>'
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
        $children = trim((string) ($props['childrenHtml'] ?? ''));

        $rootAttrs = Html::attrs(array_merge($baseRoot, [
            'class' => 'mui-faq__item',
            'data-milpa-component-id' => $id,
            'data-milpa-controlled' => 'true',
            'open' => $open ? 'open' : null,
            'x-data' => $this->componentWireData($id),
        ]));

        $summaryExtra = $summary !== '' ? ' <span class="mui-badge">' . Html::escape($summary) . '</span>' : '';
        $summaryHtml = '<summary class="mui-faq__q" @click.prevent="act(\'toggle\', {})"><span>'
            . Html::escape($title)
            . $summaryExtra
            . '</span></summary>';

        $bodyHtml = '';
        if ($body !== '') {
            $bodyHtml .= '<p>' . Html::escape($body) . '</p>';
        }
        $bodyHtml .= $children;

        return '<details ' . $rootAttrs . '>'
            . $summaryHtml
            . '<div class="mui-faq__a">' . $bodyHtml . '</div>'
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
