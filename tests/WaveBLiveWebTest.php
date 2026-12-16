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

namespace Milpa\Live\Tests;

use Milpa\Live\Adapters\Alpine\AlpineRuntimeAdapter;
use Milpa\Live\Components\Dashboard\DashboardActionButtonComponent;
use Milpa\Live\Components\Dashboard\DashboardAlertListComponent;
use Milpa\Live\Components\Dashboard\DashboardGridComponent;
use Milpa\Live\Components\Dashboard\DashboardPageHeaderComponent;
use Milpa\Live\Components\Dashboard\DashboardPanelComponent;
use Milpa\Live\Components\Dashboard\DataTableComponent;
use Milpa\Live\Components\Dashboard\MetricCardComponent;
use Milpa\Live\Components\Form\CheckboxComponent;
use Milpa\Live\Components\StateMachineComponent;
use Milpa\Live\Contracts\Actions\ActionOperationInvokerInterface;
use Milpa\Live\Contracts\Component\ComponentDefinitionInterface;
use Milpa\Live\Http\LiveEndpoint;
use Milpa\Live\Http\LiveHttpRequest;
use Milpa\Live\Runtime\InMemoryComponentRegistry;
use Milpa\Live\Rendering\DashboardHtmlRenderer;
use Milpa\Live\Rendering\FormPrimitiveHtmlRenderer;
use Milpa\Live\Rendering\StateMachineHtmlRenderer;
use Milpa\Live\Security\ContractInteractionAuthorizer;
use Milpa\Live\Security\HmacCsrfGuard;
use Milpa\Live\Security\HmacStateSigner;
use Milpa\Live\Security\SignedXhtmlStateTransferCodec;
use Milpa\Live\Transport\XhtmlStateTransferCodec;
use Milpa\Live\ValueObjects\ActionContract;
use Milpa\Live\ValueObjects\ComponentContext;
use Milpa\Live\ValueObjects\ComponentContract;
use Milpa\Live\ValueObjects\InteractionRequest;
use Milpa\Live\ValueObjects\InteractionResult;
use Milpa\Live\ValueObjects\OperationInvocationResult;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\SecurityPrincipal;
use Milpa\Live\ValueObjects\StateSnapshot;
use PHPUnit\Framework\TestCase;

/**
 * Verifies Wave B fixes in `milpa/live-web` (greenhouse decisions/0650):
 * - All dashboard components & StateMachine emit `data-milpa-component` & `data-milpa-runtime` (unbreaking CssScoper).
 * - Dead `mcl-*` classes, `mui-page-header__description`, hardcoded Spanish `Seleccion`, and actionButton clamps are fixed.
 * - StateMachine wires `milpaComponent` + `@click="act(...)"`.
 * - Remote checkboxes emit `milpaCheckboxRemote(`.
 * - `LiveEndpoint` enforces `ActionContract::$invokes` (fail-closed without invoker; delegates & returns `operationResult` with one).
 */
final class WaveBLiveWebTest extends TestCase
{
    public function testDashboardAndStateMachineRenderersEmitComponentScopingAttributesAndCleanClasses(): void
    {
        $client = new AlpineRuntimeAdapter();
        $codec = new SignedXhtmlStateTransferCodec(new XhtmlStateTransferCodec(), new HmacStateSigner('secret-key-at-least-32-bytes-long!'));
        $dashboard = new DashboardHtmlRenderer($client, $codec, locale: 'en');

        $grid = $dashboard->render(new DashboardGridComponent(), new RenderRequest(
            context: new ComponentContext('grid-1'),
            props: ['columns' => 2],
        ));
        self::assertStringContainsString('data-milpa-component="dashboard-grid"', $grid->output);
        self::assertStringContainsString('data-milpa-runtime="alpine"', $grid->output);
        self::assertStringNotContainsString('mcl-dashboard-grid', $grid->output);

        $panel = $dashboard->render(new DashboardPanelComponent(), new RenderRequest(
            context: new ComponentContext('panel-1'),
            props: ['title' => 'Sales', 'description' => 'Monthly'],
        ));
        self::assertStringContainsString('data-milpa-component="dashboard-panel"', $panel->output);
        self::assertStringContainsString('mui-card__desc', $panel->output);
        self::assertStringNotContainsString('mcl-panel', $panel->output);

        $header = $dashboard->render(new DashboardPageHeaderComponent(), new RenderRequest(
            context: new ComponentContext('hdr-1'),
            props: ['eyebrow' => 'Admin', 'title' => 'Orders', 'description' => 'All orders'],
        ));
        self::assertStringContainsString('data-milpa-component="dashboard-page-header"', $header->output);
        self::assertStringContainsString('mui-page-header__desc', $header->output);
        self::assertStringNotContainsString('mui-page-header__description', $header->output);

        $btn = $dashboard->render(new DashboardActionButtonComponent(), new RenderRequest(
            context: new ComponentContext('btn-1'),
            props: ['label' => 'Delete', 'variant' => 'danger', 'size' => 'md'],
        ));
        self::assertStringContainsString('data-milpa-component="dashboard-action-button"', $btn->output);
        self::assertStringContainsString('mui-btn--danger mui-btn--md', $btn->output);

        $alerts = $dashboard->render(new DashboardAlertListComponent(), new RenderRequest(
            context: new ComponentContext('alerts-1'),
            props: ['items' => [['count' => 2, 'text' => 'Warnings']]],
        ));
        self::assertStringContainsString('data-milpa-component="dashboard-alert-list"', $alerts->output);
        self::assertStringContainsString('class="mui-alert"', $alerts->output);
        self::assertStringNotContainsString('mcl-alert-list', $alerts->output);

        $table = $dashboard->render(new DataTableComponent(), new RenderRequest(
            context: new ComponentContext('tbl-1'),
            props: ['selectable' => true, 'columns' => [['key' => 'name', 'label' => 'Name']], 'rows' => []],
        ));
        self::assertStringContainsString('data-milpa-component="data-table"', $table->output);
        self::assertStringContainsString('<span class="mui-sr-only">Selection</span>', $table->output);

        $metric = $dashboard->render(new MetricCardComponent(), new RenderRequest(
            context: new ComponentContext('kpi-1'),
            props: ['title' => 'MRR', 'value' => '$12k'],
        ));
        self::assertStringContainsString('data-milpa-component="metric-card"', $metric->output);

        $smRenderer = new StateMachineHtmlRenderer($client, $codec);
        $sm = $smRenderer->render(new StateMachineComponent(), new RenderRequest(
            context: new ComponentContext('sm-1'),
            props: ['machine' => ['initial' => 'draft', 'transitions' => ['draft' => ['publish' => ['to' => 'live']], 'live' => []]]],
        ));
        self::assertStringContainsString('data-milpa-component="state-machine"', $sm->output);
        self::assertStringContainsString('x-data="milpaComponent(', $sm->output);
        self::assertStringContainsString('data-milpa-action="publish"', $sm->output);
        self::assertStringContainsString('@click="act(\'fire\', { event: $el.dataset.milpaAction })"', $sm->output);
    }

    public function testRemoteCheckboxEmitsMilpaCheckboxRemoteFactory(): void
    {
        $client = new AlpineRuntimeAdapter();
        $codec = new SignedXhtmlStateTransferCodec(new XhtmlStateTransferCodec(), new HmacStateSigner('secret-key-at-least-32-bytes-long!'));
        $renderer = new FormPrimitiveHtmlRenderer($client, $codec);

        $rendered = $renderer->render(new CheckboxComponent(), new RenderRequest(
            context: new ComponentContext('chk-1'),
            props: ['name' => 'accept', 'label' => 'Accept', 'remote' => true],
        ));

        self::assertStringContainsString('milpaCheckboxRemote(', $rendered->output);
    }

    public function testLiveEndpointFailsClosedWithoutInvokerAndDelegatesActionInvokesWhenWired(): void
    {
        $component = new class () implements ComponentDefinitionInterface {
            public static function contract(): ComponentContract
            {
                return new ComponentContract(
                    name: 'approve-widget',
                    contractVersion: '1.0.0',
                    actions: [
                        'approve' => new ActionContract(
                            summary: 'Approve order',
                            mutating: true,
                            invokes: 'orders:approve',
                            payload: ['orderId' => 'string'],
                        ),
                    ],
                );
            }

            public function mount(array $props, ComponentContext $context): StateSnapshot
            {
                return new StateSnapshot($context->componentId, 'approve-widget', '1.0.0', ['approved' => false]);
            }

            public function handle(InteractionRequest $request): InteractionResult
            {
                return new InteractionResult(
                    new StateSnapshot($request->componentId, 'approve-widget', '1.0.0', ['approved' => true]),
                );
            }
        };

        $registry = new InMemoryComponentRegistry();
        $registry->register('approve-widget', $component);
        $secret = 'wave-b-endpoint-secret-key-32bytes!';
        $codec = new SignedXhtmlStateTransferCodec(new XhtmlStateTransferCodec(), new HmacStateSigner($secret));
        $csrf = new HmacCsrfGuard($secret);
        $authorizer = new ContractInteractionAuthorizer($registry);
        $state = $component->mount([], new ComponentContext('w-1', route: '/live'));
        $token = $csrf->issueToken('sess-1', '/live');

        // 1. Without invoker -> fail closed 501
        $unwired = new LiveEndpoint($registry, $codec, $authorizer, $csrf, '/live');
        $res501 = $unwired->handle(new LiveHttpRequest(
            method: 'POST',
            action: 'approve',
            payload: ['orderId' => 'ORD-1'],
            stateEnvelope: $codec->encodeState($state),
            csrfToken: $token,
            sessionId: 'sess-1',
        ));
        self::assertSame(501, $res501->status);
        self::assertSame('operation_invoker_unconfigured', $res501->body['error']);

        // 2. With invoker refusing -> returns invoker refusal status/code
        $denying = new class () implements ActionOperationInvokerInterface {
            public function invoke(string $operationName, InteractionRequest $interaction, ?SecurityPrincipal $principal = null): OperationInvocationResult
            {
                return OperationInvocationResult::refused(403, 'missing_scope', 'Scope required');
            }
        };
        $refusedEndpoint = new LiveEndpoint($registry, $codec, $authorizer, $csrf, '/live', operationInvoker: $denying);
        $res403 = $refusedEndpoint->handle(new LiveHttpRequest(
            method: 'POST',
            action: 'approve',
            payload: ['orderId' => 'ORD-1'],
            stateEnvelope: $codec->encodeState($state),
            csrfToken: $token,
            sessionId: 'sess-1',
        ));
        self::assertSame(403, $res403->status);
        self::assertSame('missing_scope', $res403->body['error']);

        // 3. With invoker succeeding -> executes operation, advances state, returns operationResult
        $called = [];
        $allowing = new class ($called) implements ActionOperationInvokerInterface {
            /** @param list<string> $called */
            public function __construct(public array &$called)
            {
            }

            public function invoke(string $operationName, InteractionRequest $interaction, ?SecurityPrincipal $principal = null): OperationInvocationResult
            {
                $this->called[] = $operationName . ':' . (string) ($interaction->payload['orderId'] ?? '');

                return OperationInvocationResult::ok(['status' => 'approved']);
            }
        };
        $wired = new LiveEndpoint($registry, $codec, $authorizer, $csrf, '/live', operationInvoker: $allowing);
        $res200 = $wired->handle(new LiveHttpRequest(
            method: 'POST',
            action: 'approve',
            payload: ['orderId' => 'ORD-1'],
            stateEnvelope: $codec->encodeState($state),
            csrfToken: $token,
            sessionId: 'sess-1',
        ));
        self::assertSame(200, $res200->status);
        self::assertSame(['orders:approve:ORD-1'], $called);
        self::assertTrue($res200->body['data']['approved']);
        self::assertSame(['status' => 'approved'], $res200->body['operationResult']);
    }
}
