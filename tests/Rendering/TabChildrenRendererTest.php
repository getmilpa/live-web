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

namespace Milpa\Live\Tests\Rendering;

use Milpa\Live\Adapters\Alpine\AlpineRuntimeAdapter;
use Milpa\Live\Components\Primitives\TabsComponent;
use Milpa\Live\Rendering\PrimitivesHtmlRenderer;
use Milpa\Live\Rendering\TabChildrenRenderer;
use Milpa\Live\Support\Html;
use Milpa\Live\Transport\XhtmlStateTransferCodec;
use Milpa\Live\ValueObjects\ComponentContext;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\StateSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TabChildrenRenderer::class)]
#[CoversClass(PrimitivesHtmlRenderer::class)]
final class TabChildrenRendererTest extends TestCase
{
    private function renderer(): PrimitivesHtmlRenderer
    {
        return new PrimitivesHtmlRenderer(
            new AlpineRuntimeAdapter(),
            new XhtmlStateTransferCodec(),
        );
    }

    /**
     * @param list<array<string, mixed>> $tabs
     */
    private function renderTabsSnapshot(array $tabs, string $activeTab = 'overview', string $id = 'tab-1'): string
    {
        return $this->renderer()->render(new TabsComponent(), new RenderRequest(
            new ComponentContext($id),
            state: new StateSnapshot(
                $id,
                'tabs',
                TabsComponent::contract()->contractVersion,
                ['activeTab' => $activeTab],
                [
                    'tabs' => $tabs,
                    'variant' => 'line',
                    'size' => 'md',
                    'orientation' => 'horizontal',
                    'busy' => false,
                ],
            ),
        ))->output;
    }

    /**
     * @param array<string, mixed> $props
     * @param list<mixed>          $children
     *
     * @return array{component: string, props: array<string, mixed>, children: list<mixed>}
     */
    private function node(string $component, array $props = [], array $children = []): array
    {
        return [
            'component' => $component,
            'props' => $props,
            'children' => $children,
        ];
    }

    public function testLegacyContentOnlyTabsRenderByteForByteIdentically(): void
    {
        $legacy = $this->renderer()->render(new TabsComponent(), new RenderRequest(
            new ComponentContext('tab-1'),
            [
                'variant' => 'pill',
                'size' => 'sm',
                'orientation' => 'vertical',
                'busy' => true,
                'activeTab' => 'prs',
                'tabs' => [
                    ['id' => 'overview', 'label' => 'Overview', 'content' => 'Summary text'],
                    ['id' => 'prs', 'label' => 'PRs', 'content' => '180 kg squat', 'badge' => '3'],
                    ['id' => 'locked', 'label' => 'Admin', 'disabled' => true],
                ],
            ],
        ))->output;

        self::assertStringContainsString(
            '<div class="mui-tabs__panel" role="tabpanel" id="tab-1-panel-overview" aria-labelledby="tab-1-tab-overview" tabindex="0" data-milpa-key="panel-overview" hidden="hidden">Summary text</div>',
            $legacy,
        );
        self::assertStringContainsString(
            '<div class="mui-tabs__panel" role="tabpanel" id="tab-1-panel-prs" aria-labelledby="tab-1-tab-prs" tabindex="0" data-milpa-key="panel-prs">180 kg squat</div>',
            $legacy,
        );
        self::assertStringContainsString(
            '<div class="mui-tabs__panel" role="tabpanel" id="tab-1-panel-locked" aria-labelledby="tab-1-tab-locked" tabindex="0" data-milpa-key="panel-locked" hidden="hidden"></div>',
            $legacy,
        );
        self::assertStringNotContainsString('<p>Summary text</p>', $legacy);

        $emptyChildren = $this->renderTabsSnapshot([
            [
                'id' => 'overview',
                'label' => 'Overview',
                'content' => 'Summary <b>text</b>',
                'badge' => '',
                'disabled' => false,
                'children' => [],
            ],
        ]);
        self::assertStringContainsString(
            '>' . Html::escape('Summary <b>text</b>') . '</div>',
            $emptyChildren,
        );
        self::assertStringNotContainsString('<p>' . Html::escape('Summary <b>text</b>') . '</p>', $emptyChildren);
    }

    public function testNestedTypedChildrenRenderSemanticMarkupInsideTabPanels(): void
    {
        $output = $this->renderTabsSnapshot([
            [
                'id' => 'overview',
                'label' => 'Overview',
                'content' => '',
                'badge' => '',
                'disabled' => false,
                'children' => [
                    $this->node('stack', [
                        'direction' => 'vertical',
                        'gap' => 'sm',
                        'align' => 'stretch',
                        'justify' => 'start',
                    ], [
                        $this->node('badge', ['label' => 'Ready', 'tone' => 'success', 'size' => 'sm', 'dot' => true]),
                        $this->node('callout', ['title' => 'Heads up', 'body' => 'Check the form.', 'tone' => 'warning']),
                        $this->node('progress', ['value' => 40, 'max' => 80, 'label' => 'Upload', 'tone' => 'success', 'size' => 'lg']),
                        $this->node('disclosure', [
                            'title' => 'Details',
                            'summary' => '2 items',
                            'body' => 'Hidden copy',
                            'open' => true,
                            'name' => 'notes',
                            'appearance' => 'card',
                        ], [
                            $this->node('text', ['value' => 'Nested note']),
                        ]),
                        $this->node('text', ['value' => 'Inline hint', 'inline' => true]),
                    ]),
                ],
            ],
            [
                'id' => 'later',
                'label' => 'Later',
                'content' => '',
                'badge' => '',
                'disabled' => false,
                'children' => [
                    $this->node('text', ['text' => 'Second panel']),
                ],
            ],
        ]);

        self::assertStringContainsString('role="tablist"', $output);
        self::assertStringContainsString('aria-selected="true"', $output);
        self::assertStringContainsString('id="tab-1-panel-later"', $output);
        self::assertStringContainsString('hidden="hidden"', $output);
        self::assertStringContainsString('data-milpa-state="tab-1"', $output);
        self::assertStringContainsString('application/milpa+xhtml', $output);

        self::assertStringContainsString('class="mui-tabs__panel"', $output);
        self::assertStringContainsString('mui-stack mui-stack--sm', $output);
        self::assertStringContainsString('mui-badge mui-badge--sm mui-badge--success mui-badge--dot', $output);
        self::assertStringContainsString('mui-callout mui-callout--warning', $output);
        self::assertStringContainsString('mui-callout__title', $output);
        self::assertStringContainsString('mui-progress-group', $output);
        self::assertStringContainsString('mui-progress--success mui-progress--lg', $output);
        self::assertStringContainsString('aria-valuenow="40"', $output);
        self::assertStringContainsString('<svg class="mui-progress__bar" width="50%" aria-hidden="true"></svg>', $output);
        self::assertStringContainsString('<details class="mui-disclosure mui-disclosure--card" name="notes" open="open">', $output);
        self::assertStringContainsString('mui-disclosure__body', $output);
        self::assertStringContainsString('<p>Nested note</p>', $output);
        self::assertStringContainsString('<span>Inline hint</span>', $output);
        self::assertStringContainsString('<p>Second panel</p>', $output);
        self::assertStringNotContainsString('toggleDisclosure', $output, 'a nested disclosure is the browser\'s own');
        self::assertSame(1, substr_count($output, 'x-data='), 'only the tabs themselves are a component');
    }

    public function testContentAndChildrenRenderTogetherWithEscapedParagraph(): void
    {
        $output = $this->renderTabsSnapshot([
            [
                'id' => 'overview',
                'label' => 'Overview',
                'content' => 'Intro <em>copy</em>',
                'badge' => '',
                'disabled' => false,
                'children' => [
                    $this->node('badge', ['label' => 'New', 'tone' => 'info']),
                ],
            ],
        ]);

        self::assertStringContainsString(
            '<p>' . Html::escape('Intro <em>copy</em>') . '</p><span class="mui-badge mui-badge--info" data-tone="info">New</span>',
            $output,
        );
        self::assertStringNotContainsString('<em>copy</em>', $output);
    }

    public function testStackCalloutProgressAndDisclosureCoverRemainingMarkupBranches(): void
    {
        $html = TabChildrenRenderer::render([
            $this->node('stack', [
                'direction' => 'horizontal',
                'gap' => 'xl',
                'align' => 'center',
                'justify' => 'between',
                'wrap' => true,
                'dividers' => true,
            ], [
                $this->node('stack', ['gap' => 'md'], [
                    $this->node('text', ['value' => 'Plain']),
                ]),
            ]),
            $this->node('callout', ['title' => 'Saved', 'tone' => 'success']),
            $this->node('callout', ['title' => 'Notice', 'tone' => 'info', 'urgency' => 'polite']),
            $this->node('callout', ['title' => 'Failed', 'tone' => 'danger', 'body' => 'Retry'], [
                $this->node('text', ['value' => 'Support']),
            ]),
            $this->node('callout', ['title' => 'Tip', 'tone' => 'tip']),
            $this->node('callout', ['title' => 'Neutral', 'tone' => 'neutral']),
            $this->node('progress', ['indeterminate' => true, 'size' => 'sm']),
            $this->node('progress', ['value' => 1.25e-7, 'max' => 1.0e-5, 'showValue' => false, 'label' => 'Tiny']),
            $this->node('progress', ['value' => '1e999', 'max' => '1e999']),
            $this->node('disclosure', ['title' => 'Ghost', 'appearance' => 'ghost', 'summary' => '']),
            $this->node('badge', ['label' => 'Plain']),
            $this->node('text', ['value' => 'Block copy']),
        ]);

        self::assertStringContainsString('mui-cluster mui-cluster--xl', $html);
        self::assertStringContainsString('data-wrap="true"', $html);
        self::assertStringContainsString('data-dividers="true"', $html);
        self::assertStringContainsString('class="mui-stack"', $html);
        self::assertStringContainsString('mui-callout mui-callout--success', $html);
        self::assertStringContainsString('role="status"', $html);
        self::assertStringContainsString('mui-callout mui-callout--danger', $html);
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('mui-callout mui-callout--tip', $html);
        self::assertStringContainsString('mui-callout mui-callout--note', $html);
        self::assertStringContainsString('data-indeterminate="true"', $html);
        self::assertStringContainsString('aria-label="Progress"', $html);
        self::assertMatchesRegularExpression(
            '/<div class="mui-progress mui-progress--sm" role="progressbar" aria-label="Progress" aria-valuemin="0" aria-valuemax="100" data-indeterminate="true">/',
            $html,
        );
        self::assertStringContainsString('aria-valuenow="0.000000125"', $html);
        self::assertStringContainsString('aria-valuemax="0.00001"', $html);
        self::assertStringContainsString('mui-disclosure mui-disclosure--ghost', $html);
        self::assertStringContainsString('<span class="mui-badge" data-tone="neutral">Plain</span>', $html);
        self::assertStringContainsString('<p>Block copy</p>', $html);
        self::assertStringContainsString('Support', $html);
    }

    public function testXssPayloadsAreEscapedAcrossEverySupportedNodeType(): void
    {
        $script = '<script>alert(1)</script>';
        $breakout = '" onclick="alert(1)';

        $html = TabChildrenRenderer::render([
            $this->node('badge', ['label' => $script, 'tone' => $breakout]),
            $this->node('callout', ['title' => $script, 'body' => $breakout, 'tone' => 'info']),
            $this->node('progress', ['label' => $script, 'value' => 10, 'max' => 100]),
            $this->node('disclosure', ['title' => $script, 'summary' => $breakout, 'body' => $script]),
            $this->node('text', ['value' => $script]),
            $this->node('text', ['text' => $breakout, 'inline' => true]),
            $this->node('stack', ['direction' => $breakout, 'align' => $script], [
                $this->node('text', ['value' => $script]),
            ]),
        ]);

        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringNotContainsString('onclick="alert(1)"', $html);
        self::assertStringContainsString(Html::escape($script), $html);
        self::assertStringContainsString(Html::escape($breakout), $html);
        self::assertGreaterThanOrEqual(6, substr_count($html, Html::escape($script)));
    }

    public function testUnknownComponentNamesAreRejected(): void
    {
        foreach (['script', 'raw', '../evil', 'Badge'] as $name) {
            try {
                TabChildrenRenderer::render([
                    $this->node($name, ['label' => 'x']),
                ]);
                self::fail('Expected unknown component "' . $name . '" to be rejected.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('Unsupported tab child component', $exception->getMessage());
            }
        }
    }

    public function testForbiddenRawHtmlPropKeysAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render([
            $this->node('stack', ['childrenHtml' => '<b>nope</b>'], [
                $this->node('text', ['value' => 'ok']),
            ]),
        ]);
    }

    public function testNestedForbiddenRawHtmlPropKeysAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render([
            $this->node('badge', ['label' => 'x', 'meta' => ['rawHtml' => '<img>']]),
        ]);
    }

    public function testExceedingMaxDepthIsRejected(): void
    {
        $node = $this->node('badge', ['label' => 'leaf']);
        for ($i = 0; $i < TabChildrenRenderer::MAX_DEPTH; ++$i) {
            $node = $this->node('stack', [], [$node]);
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum depth');
        TabChildrenRenderer::render([$node]);
    }

    public function testDepthAtTheLimitIsAccepted(): void
    {
        $node = $this->node('badge', ['label' => 'leaf']);
        for ($i = 0; $i < TabChildrenRenderer::MAX_DEPTH - 1; ++$i) {
            $node = $this->node('stack', [], [$node]);
        }

        $html = TabChildrenRenderer::render([$node]);
        self::assertStringContainsString('leaf', $html);
    }

    public function testExceedingMaxNodesIsRejected(): void
    {
        $children = [];
        for ($i = 0; $i < TabChildrenRenderer::MAX_NODES + 1; ++$i) {
            $children[] = $this->node('text', ['value' => (string) $i]);
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum of 64 nodes');
        TabChildrenRenderer::render($children);
    }

    public function testMaxNodesAtTheLimitIsAccepted(): void
    {
        $children = [];
        for ($i = 0; $i < TabChildrenRenderer::MAX_NODES; ++$i) {
            $children[] = $this->node('text', ['value' => (string) $i]);
        }

        $html = TabChildrenRenderer::render($children);
        self::assertSame(TabChildrenRenderer::MAX_NODES, substr_count($html, '<p>'));
    }

    public function testNonListTabChildrenAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->renderTabsSnapshot([
            [
                'id' => 'overview',
                'label' => 'Overview',
                'content' => 'Safe',
                'badge' => '',
                'disabled' => false,
                'children' => '<p>raw html</p>',
            ],
        ]);
    }

    public function testNonArrayNodeEntriesAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render(['not-a-node']);
    }

    public function testNonListNodeChildrenAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render([
            [
                'component' => 'stack',
                'props' => [],
                'children' => ['nested' => $this->node('text', ['value' => 'x'])],
            ],
        ]);
    }

    public function testMissingComponentIdentifierIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render([
            ['props' => [], 'children' => []],
        ]);
    }

    public function testNonArrayPropsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render([
            ['component' => 'text', 'props' => 'nope', 'children' => []],
        ]);
    }

    public function testLeafComponentsRejectNestedChildren(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render([
            $this->node('badge', ['label' => 'x'], [
                $this->node('text', ['value' => 'nope']),
            ]),
        ]);
    }

    public function testRenderRejectsANonListRoot(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::render(['child' => $this->node('text', ['value' => 'x'])]);
    }

    public function testAssociativeTabChildrenAreRejectedByRenderPanel(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TabChildrenRenderer::renderPanel([
            'content' => 'Safe',
            'children' => ['first' => $this->node('text', ['value' => 'x'])],
        ]);
    }

    public function testProgressDecimalHelpersCoverExponentAndZeroPaths(): void
    {
        $html = TabChildrenRenderer::render([
            $this->node('progress', ['value' => 0, 'max' => 10, 'label' => 'Zero']),
            $this->node('progress', ['value' => 5.0e-324, 'max' => 1.0]),
            $this->node('progress', ['value' => 1.2e17, 'max' => 1.0e20]),
            $this->node('progress', ['value' => 12.3, 'max' => 10.25]),
            $this->node('progress', ['value' => 1.0000000000000002, 'max' => 2.0]),
        ]);

        self::assertStringContainsString('aria-valuenow="0"', $html);
        self::assertStringContainsString('aria-valuenow="0.' . str_repeat('0', 323) . '5"', $html);
        self::assertStringContainsString('aria-valuemax="100000000000000000000"', $html);
        self::assertStringContainsString('aria-valuemax="10.25"', $html);
        self::assertStringContainsString('aria-valuenow="1.0000000000000002"', $html);
    }
}
