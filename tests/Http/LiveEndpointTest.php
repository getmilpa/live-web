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

namespace Milpa\Live\Tests\Http;

use Milpa\Live\Adapters\Alpine\AlpineRuntimeAdapter;
use Milpa\Live\Assets\ComponentAssetOrchestrator;
use Milpa\Live\Components\Autocomplete\AutocompleteComponent;
use Milpa\Live\Components\BrandMarkComponent;
use Milpa\Live\Contracts\Component\ComponentDefinitionInterface;
use Milpa\Live\Contracts\Rendering\ComponentRendererInterface;
use Milpa\Live\Contracts\Rendering\DeclaresClientAssets;
use Milpa\Live\Contracts\Transport\StateTransferCodecInterface;
use Milpa\Live\DataSource\ArrayDataSource;
use Milpa\Live\DataSource\InMemoryDataSourceRegistry;
use Milpa\Live\Http\LiveEndpoint;
use Milpa\Live\Http\LiveHttpRequest;
use Milpa\Live\Rendering\AutocompleteHtmlRenderer;
use Milpa\Live\Runtime\InMemoryComponentRegistry;
use Milpa\Live\Tests\Fixtures\TestSecurityWiring;
use Milpa\Live\ValueObjects\ComponentContext;
use Milpa\Live\ValueObjects\ClientAssets;
use Milpa\Live\ValueObjects\RenderRequest;
use Milpa\Live\ValueObjects\RenderResult;
use Milpa\Live\ValueObjects\RenderTarget;
use PHPUnit\Framework\TestCase;

/**
 * Converted from tests/smoke.php's "A3: the real HTTP live loop" section
 * (lines ~245-419) — the full {@see LiveEndpoint} loop, exercised through
 * the exact same real security classes (`HmacStateSigner`,
 * `SignedXhtmlStateTransferCodec`, `HmacCsrfGuard`, `ContractInteractionAuthorizer`)
 * this package ships, via {@see TestSecurityWiring}.
 *
 * PINNED SECURITY ASSERTIONS (required by this front's task brief):
 * - tamper -> reject (400 invalid_signature)
 * - replay -> reject (409 replay_detected), and stays rejected on a third submission
 * - CSRF failure -> reject (403 csrf)
 * - undeclared action -> reject (403 action_not_allowed)
 * - non-POST method -> reject (405 method_not_allowed)
 */
final class LiveEndpointTest extends TestCase
{
    private string $noncePath;
    private InMemoryComponentRegistry $components;
    private StateTransferCodecInterface $codec;
    private \Milpa\Live\Contracts\Security\CsrfGuardInterface $csrf;
    private LiveEndpoint $endpoint;
    private string $sessionId = 'live-endpoint-test-session';
    private string $csrfToken;
    private \Milpa\Live\ValueObjects\StateSnapshot $initialState;

    protected function setUp(): void
    {
        $this->noncePath = sys_get_temp_dir() . '/milpa-live-web-endpoint-nonce-' . bin2hex(random_bytes(6)) . '.json';

        $sources = new InMemoryDataSourceRegistry();
        $sources->register(new ArrayDataSource('customers.search', [
            ['value' => 'acme', 'label' => 'Acme Studio', 'search' => 'agency design'],
            ['value' => 'milpa', 'label' => 'Milpa Labs', 'search' => 'framework components'],
        ]));

        $this->components = new InMemoryComponentRegistry();
        $this->components->register('autocomplete', new AutocompleteComponent($sources));

        $this->codec = TestSecurityWiring::stateCodec($this->noncePath);
        $this->csrf = TestSecurityWiring::csrfGuard();

        $renderer = new AutocompleteHtmlRenderer(new AlpineRuntimeAdapter(), $this->codec);
        $this->endpoint = new LiveEndpoint(
            components: $this->components,
            codec: $this->codec,
            authorizer: TestSecurityWiring::authorizer($this->components),
            csrf: $this->csrf,
            route: TestSecurityWiring::ROUTE,
            renderers: ['autocomplete' => $renderer],
            renderProps: ['autocomplete' => ['endpoint' => TestSecurityWiring::ROUTE]],
        );

        $context = new ComponentContext('customer-picker', route: '/autocomplete-demo');
        $this->initialState = $this->components->get('autocomplete')->mount([
            'name' => 'customer',
            'source' => 'customers.search',
        ], $context);
        $this->csrfToken = $this->csrf->issueToken($this->sessionId, TestSecurityWiring::ROUTE);
    }

    protected function tearDown(): void
    {
        if (is_file($this->noncePath)) {
            unlink($this->noncePath);
        }
    }

    private function request(string $method, string $action, string $stateEnvelope, array $payload = [], ?string $csrfToken = null): LiveHttpRequest
    {
        return new LiveHttpRequest(
            method: $method,
            action: $action,
            stateEnvelope: $stateEnvelope,
            payload: $payload,
            sessionId: $this->sessionId,
            csrfToken: $csrfToken ?? $this->csrfToken,
        );
    }

    public function testHappyPathSearchReturnsAFreshlySignedStateAndRenderedHtml(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);

        $response = $this->endpoint->handle($this->request('POST', 'search', $envelope, ['query' => 'mil']));

        self::assertSame(200, $response->status);
        self::assertTrue($response->body['ok']);
        self::assertCount(1, $response->body['data']['items']);
        self::assertSame('milpa', $response->body['data']['items'][0]['value']);
        self::assertStringContainsString('security="signed"', (string) $response->body['state']);
        self::assertStringContainsString('x-data="milpaAutocomplete" data-milpa-config="{&quot;componentId&quot;:', (string) $response->body['html']);
        self::assertSame(
            'Search…',
            $response->body['assets']['components']['autocomplete@0.1.0']['messages']['autocomplete.search_placeholder'] ?? null,
            'a component introduced by the fresh render carries its own presentation assets over the wire',
        );
        self::assertSame(['scripts' => [], 'styles' => []], $response->body['assets']['client'] ?? null);
    }

    public function testSuccessfulRenderCarriesRendererClientFilesOverTheWire(): void
    {
        $inner = new AutocompleteHtmlRenderer(new AlpineRuntimeAdapter(), $this->codec);
        $renderer = new class ($inner) implements ComponentRendererInterface, DeclaresClientAssets {
            public function __construct(private readonly ComponentRendererInterface $inner)
            {
            }

            public function supportsTarget(RenderTarget $target): bool
            {
                return $this->inner->supportsTarget($target);
            }

            public function render(ComponentDefinitionInterface $component, RenderRequest $request): RenderResult
            {
                return $this->inner->render($component, $request);
            }

            public function clientAssets(): ClientAssets
            {
                return new ClientAssets(scripts: ['/plugin/todo.js'], styles: ['/plugin/todo.css']);
            }
        };
        $endpoint = new LiveEndpoint(
            components: $this->components,
            codec: $this->codec,
            authorizer: TestSecurityWiring::authorizer($this->components),
            csrf: $this->csrf,
            route: TestSecurityWiring::ROUTE,
            renderers: ['autocomplete' => $renderer],
            renderProps: ['autocomplete' => ['endpoint' => TestSecurityWiring::ROUTE]],
        );
        $envelope = $this->codec->encodeState($this->initialState);

        $response = $endpoint->handle($this->request('POST', 'search', $envelope, ['query' => 'mil']));

        self::assertSame(
            ['scripts' => ['/plugin/todo.js'], 'styles' => ['/plugin/todo.css']],
            $response->body['assets']['client'] ?? null,
        );
    }

    /**
     * A host that serves component assets as files says where, and the wire carries URLs: the bytes could
     * only be applied inline, which a strict policy blocks (greenhouse decisions/0675).
     */
    public function testComponentAssetsTravelAsUrlsWhenTheHostServesThem(): void
    {
        $renderer = new class (new AutocompleteHtmlRenderer(new AlpineRuntimeAdapter(), $this->codec)) implements ComponentRendererInterface {
            public function __construct(private readonly ComponentRendererInterface $inner)
            {
            }

            public function supportsTarget(RenderTarget $target): bool
            {
                return $this->inner->supportsTarget($target);
            }

            public function render(ComponentDefinitionInterface $component, RenderRequest $request): RenderResult
            {
                $rendered = $this->inner->render($component, $request);

                return new RenderResult($rendered->output, $rendered->state, ['componentContracts' => [BrandMarkComponent::contract()]], format: $rendered->format);
            }
        };
        $answer = function (?string $prefix) use ($renderer): array {
            $endpoint = new LiveEndpoint(
                components: $this->components,
                codec: $this->codec,
                authorizer: TestSecurityWiring::authorizer($this->components),
                csrf: $this->csrf,
                route: TestSecurityWiring::ROUTE,
                renderers: ['autocomplete' => $renderer],
                componentAssetsPrefix: $prefix,
            );
            $envelope = $this->codec->encodeState($this->initialState);

            return $endpoint->handle($this->request('POST', 'search', $envelope, ['query' => 'mil']))->body['assets']['components'];
        };
        $key = 'brand-mark@' . BrandMarkComponent::contract()->contractVersion;
        $served = (new ComponentAssetOrchestrator())->collect([BrandMarkComponent::contract()])->files();

        $byUrl = $answer('/live/components');
        self::assertSame(['styles' => ['/live/components/' . array_key_first($served)], 'scripts' => []], $byUrl[$key]['urls']);
        self::assertSame('', $byUrl[$key]['styles']);
        self::assertArrayHasKey('autocomplete.search_placeholder', $byUrl['autocomplete@0.1.0']['messages']);

        $byBytes = $answer(null);
        self::assertStringContainsString('@keyframes milpa-mark-sow', $byBytes[$key]['styles'], 'without a prefix the wire is what it was');
        self::assertArrayNotHasKey('urls', $byBytes[$key]);
    }

    /** PINNED: replay -> 409, and stays rejected on repeated resubmission. */
    public function testReplayedEnvelopeIsRejectedWith409AndStaysRejected(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);
        $request = $this->request('POST', 'search', $envelope, ['query' => 'mil']);

        $first = $this->endpoint->handle($request);
        self::assertSame(200, $first->status);

        $replay = $this->endpoint->handle($request);
        self::assertSame(409, $replay->status);
        self::assertSame('replay_detected', $replay->body['error']);

        $replayAgain = $this->endpoint->handle($request);
        self::assertSame(409, $replayAgain->status, 'a third submission of the same envelope must still be rejected');
        self::assertSame('replay_detected', $replayAgain->body['error']);
    }

    /** PINNED: tamper -> 400 invalid_signature. */
    public function testTamperedStateEnvelopeIsRejectedWith400(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);
        $tampered = str_replace('component-id="customer-picker"', 'component-id="evil-picker"', $envelope);

        $response = $this->endpoint->handle($this->request('POST', 'search', $tampered, ['query' => 'mil']));

        self::assertSame(400, $response->status);
        self::assertSame('invalid_signature', $response->body['error']);
    }

    /** PINNED: undeclared action -> 403 action_not_allowed. */
    public function testUndeclaredActionIsRejectedWith403(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);

        $response = $this->endpoint->handle($this->request('POST', 'drop-database', $envelope));

        self::assertSame(403, $response->status);
        self::assertSame('action_not_allowed', $response->body['error']);
    }

    /** PINNED: missing/invalid CSRF -> 403 csrf. */
    public function testMissingCsrfTokenIsRejectedWith403(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);

        $response = $this->endpoint->handle($this->request('POST', 'search', $envelope, ['query' => 'mil'], csrfToken: 'not-a-real-token'));

        self::assertSame(403, $response->status);
        self::assertSame('csrf', $response->body['error']);
    }

    /** PINNED: non-POST -> 405. */
    public function testNonPostMethodIsRejectedWith405(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);

        $response = $this->endpoint->handle($this->request('GET', 'search', $envelope));

        self::assertSame(405, $response->status);
    }

    public function testMissingActionIsRejectedWith400(): void
    {
        $envelope = $this->codec->encodeState($this->initialState);

        $response = $this->endpoint->handle($this->request('POST', '', $envelope));

        self::assertSame(400, $response->status);
        self::assertSame('bad_request', $response->body['error']);
    }

    public function testMissingStateEnvelopeIsRejectedWith400(): void
    {
        $response = $this->endpoint->handle($this->request('POST', 'search', ''));

        self::assertSame(400, $response->status);
        self::assertSame('bad_request', $response->body['error']);
    }
}
