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
use Milpa\Live\Components\Dashboard\MetricCardComponent;
use Milpa\Live\Components\Primitives\BadgeComponent;
use Milpa\Live\Components\Primitives\CalloutComponent;
use Milpa\Live\Components\Primitives\DisclosureComponent;
use Milpa\Live\Components\Primitives\ProgressComponent;
use Milpa\Live\Components\Primitives\StackComponent;
use Milpa\Live\Components\Primitives\TabsComponent;
use Milpa\Live\Rendering\PrimitivesHtmlRenderer;
use Milpa\Live\Transport\XhtmlStateTransferCodec;
use Milpa\Live\ValueObjects\ComponentContext;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\RenderTarget;
use Milpa\Live\ValueObjects\StateSnapshot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrimitivesHtmlRenderer::class)]
final class PrimitivesHtmlRendererTest extends TestCase
{
    private function renderer(): PrimitivesHtmlRenderer
    {
        return new PrimitivesHtmlRenderer(
            new AlpineRuntimeAdapter(),
            new XhtmlStateTransferCodec(),
        );
    }

    public function testSupportsOnlyHtmlAndRefusesUnsupportedComponents(): void
    {
        $renderer = $this->renderer();
        self::assertTrue($renderer->supportsTarget(RenderTarget::HTML));
        self::assertFalse($renderer->supportsTarget(RenderTarget::TUI));

        $this->expectException(\InvalidArgumentException::class);
        $renderer->render(new MetricCardComponent(), new RenderRequest(new ComponentContext('m-1'), ['title' => 'x', 'value' => '1']));
    }

    public function testRendersStackBadgeAndCalloutWithEscapedContentAndMuiClasses(): void
    {
        $renderer = $this->renderer();

        $stack = $renderer->render(new StackComponent(), new RenderRequest(
            new ComponentContext('stk-1'),
            ['direction' => 'horizontal', 'gap' => 'xl', 'align' => 'baseline', 'justify' => 'evenly', 'childrenHtml' => '<p>Child</p>'],
        ));
        self::assertStringContainsString('mui-cluster mui-cluster--xl', $stack->output);
        self::assertStringContainsString('data-align="baseline"', $stack->output);
        self::assertStringContainsString('data-justify="evenly"', $stack->output);
        self::assertStringContainsString('<p>Child</p>', $stack->output);
        self::assertStringContainsString('data-milpa-state="stk-1"', $stack->output);

        $badge = $renderer->render(new BadgeComponent(), new RenderRequest(
            new ComponentContext('bdg-1'),
            ['label' => '<script>xss</script>', 'tone' => 'success', 'size' => 'sm', 'dot' => true],
        ));
        self::assertStringContainsString('mui-badge mui-badge--sm mui-badge--success mui-badge--dot', $badge->output);
        self::assertStringContainsString('&lt;script&gt;xss&lt;/script&gt;', $badge->output);
        self::assertStringNotContainsString('<script>xss</script>', $badge->output);

        $callout = $renderer->render(new CalloutComponent(), new RenderRequest(
            new ComponentContext('cal-1'),
            ['title' => 'Payment failed', 'body' => 'Update card.', 'tone' => 'danger'],
        ));
        self::assertStringContainsString('mui-callout mui-callout--danger', $callout->output);
        self::assertStringStartsWith('<div ', $callout->output);
        self::assertStringContainsString('role="alert"', $callout->output);
        self::assertStringContainsString('aria-live="assertive"', $callout->output);

        $successCallout = $renderer->render(new CalloutComponent(), new RenderRequest(
            new ComponentContext('cal-2'),
            ['title' => 'Saved', 'tone' => 'success'],
        ));
        self::assertStringContainsString('mui-callout mui-callout--success', $successCallout->output);
        self::assertStringStartsWith('<div ', $successCallout->output);
        self::assertStringContainsString('role="status"', $successCallout->output);

        $infoCallout = $renderer->render(new CalloutComponent(), new RenderRequest(
            new ComponentContext('cal-3'),
            ['title' => 'Notice', 'tone' => 'info'],
        ));
        self::assertStringContainsString('mui-callout mui-callout--info', $infoCallout->output);
    }

    public function testProgressUsesPlainDecimalAriaValuesAcrossTheFloatRange(): void
    {
        $renderer = $this->renderer();
        foreach ([
            [100000000000000, 100000000000000, '100000000000000', '100000000000000'],
            [12.375, 25.5, '12.375', '25.5'],
            [1.25e-7, 1.0e-5, '0.000000125', '0.00001'],
            [1.2e17, 1.0e20, '120000000000000000', '100000000000000000000'],
            [5.0e-324, 1.0, '0.' . str_repeat('0', 323) . '5', '1'],
            [-0.0, 1.0, '0', '1'],
            [1.0000000000000002, 2.0, '1.0000000000000002', '2'],
            [12.3, 10.25, '10.25', '10.25'],
        ] as [$value, $max, $nowText, $maxText]) {
            $output = $renderer->render(new ProgressComponent(), new RenderRequest(
                new ComponentContext('decimal'),
                ['value' => $value, 'max' => $max],
            ))->output;
            self::assertStringContainsString('aria-valuemin="0"', $output);
            self::assertStringContainsString('aria-valuemax="' . $maxText . '"', $output);
            self::assertStringContainsString('aria-valuenow="' . $nowText . '"', $output);
        }
    }

    public function testRestoredNumericStringsThatOverflowCannotEmitInfiniteAriaBounds(): void
    {
        $output = $this->renderer()->render(new ProgressComponent(), new RenderRequest(
            new ComponentContext('restored'),
            state: new StateSnapshot('restored', 'progress', ProgressComponent::contract()->contractVersion, [
                'value' => '1e999',
                'max' => '1e999',
            ]),
        ))->output;
        self::assertStringContainsString('aria-valuemax="100"', $output);
        self::assertStringContainsString('aria-valuenow="0"', $output);
        self::assertStringContainsString('<svg class="mui-progress__bar" width="0%" aria-hidden="true"></svg>', $output);
    }

    public function testRendersProgressTabsAndDisclosureWithAriaAndLiveWireHooks(): void
    {
        $renderer = $this->renderer();

        $progress = $renderer->render(new ProgressComponent(), new RenderRequest(
            new ComponentContext('prg-1'),
            ['label' => 'Program completion', 'value' => 75, 'max' => 100, 'tone' => 'success', 'size' => 'lg'],
        ));
        self::assertStringContainsString('mui-progress-group', $progress->output);
        self::assertStringContainsString('mui-progress-group__label', $progress->output);
        self::assertStringContainsString('mui-progress-group__value', $progress->output);
        self::assertStringContainsString('role="progressbar"', $progress->output);
        self::assertStringContainsString('aria-labelledby="prg-1-label"', $progress->output);
        self::assertStringContainsString('aria-valuenow="75"', $progress->output);
        self::assertStringContainsString('mui-progress--success mui-progress--lg', $progress->output);
        self::assertStringContainsString('<svg class="mui-progress__bar" width="75%" aria-hidden="true"></svg>', $progress->output);

        $indeterminate = $renderer->render(new ProgressComponent(), new RenderRequest(
            new ComponentContext('prg-2'),
            ['indeterminate' => true, 'size' => 'sm'],
        ));
        self::assertStringContainsString('mui-progress--sm', $indeterminate->output);
        self::assertStringContainsString('data-indeterminate="true"', $indeterminate->output);
        self::assertStringNotContainsString('aria-valuenow', $indeterminate->output);

        $tabs = $renderer->render(new TabsComponent(), new RenderRequest(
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
        ));
        self::assertStringContainsString('mui-tabs mui-tabs--pill mui-tabs--sm', $tabs->output);
        self::assertStringContainsString('role="tablist"', $tabs->output);
        self::assertStringContainsString('aria-orientation="vertical"', $tabs->output);
        self::assertStringContainsString('aria-busy="true"', $tabs->output);
        self::assertStringContainsString('id="tab-1-tab-prs"', $tabs->output);
        self::assertStringContainsString('data-milpa-action="select" data-milpa-payload="{&quot;tab&quot;:&quot;prs&quot;}" @click="dispatchAction"', $tabs->output);
        self::assertSame(2, substr_count($tabs->output, '@click='), 'a disabled tab dispatches nothing');
        self::assertStringContainsString('aria-selected="true"', $tabs->output);
        self::assertStringContainsString('tabindex="0"', $tabs->output);
        self::assertStringContainsString('180 kg squat', $tabs->output);
        self::assertStringContainsString('x-data="milpaComponent"', $tabs->output);

        $disclosure = $renderer->render(new DisclosureComponent(), new RenderRequest(
            new ComponentContext('dsc-1'),
            ['title' => 'Training notes', 'summary' => '2 sets', 'body' => 'RPE 8', 'open' => true, 'name' => 'sessions', 'appearance' => 'card'],
        ));
        self::assertStringContainsString('<details ', $disclosure->output);
        self::assertStringContainsString('mui-disclosure mui-disclosure--card', $disclosure->output);
        self::assertStringContainsString('name="sessions"', $disclosure->output);
        self::assertStringContainsString('mui-disclosure__trigger', $disclosure->output);
        self::assertStringContainsString('mui-disclosure__meta', $disclosure->output);
        self::assertStringContainsString('mui-disclosure__chevron', $disclosure->output);
        self::assertStringContainsString('mui-disclosure__body', $disclosure->output);
        self::assertStringContainsString('data-milpa-controlled="true"', $disclosure->output);
        self::assertStringContainsString('open="open"', $disclosure->output);
        self::assertStringContainsString('Training notes', $disclosure->output);
        self::assertStringContainsString('@click.prevent="toggleDisclosure"', $disclosure->output);
    }

    public function testTabsKeepOneEnabledTabStopAndExposePendingStateWithoutDisablingFocus(): void
    {
        $tabs = $this->renderer()->render(new TabsComponent(), new RenderRequest(
            new ComponentContext('tabs'),
            ['tabs' => [
                ['id' => 'locked', 'label' => 'Admin', 'disabled' => true],
                ['id' => 'first', 'label' => 'First'],
                ['id' => 'second', 'label' => 'Second'],
            ]],
        ))->output;

        self::assertStringContainsString('@keydown="moveTabFocus"', $tabs);
        self::assertStringContainsString('@focusin="syncTabStop"', $tabs);
        self::assertStringContainsString('@focusout="syncTabStop"', $tabs);
        self::assertStringContainsString(':aria-busy=', $tabs);
        self::assertSame(2, substr_count($tabs, ':aria-disabled='));
        self::assertStringNotContainsString(':disabled=', $tabs);
        self::assertSame(1, substr_count($tabs, ' disabled="disabled"'));
        self::assertSame(1, substr_count($tabs, 'aria-selected="true" tabindex="0"'));
        self::assertSame(2, substr_count($tabs, 'aria-selected="false" tabindex="-1"'));
    }
}
