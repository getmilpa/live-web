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

namespace Milpa\Live\Tests\Rendering;

use Milpa\Live\Adapters\Alpine\AlpineRuntimeAdapter;
use Milpa\Live\Components\Autocomplete\AutocompleteComponent;
use Milpa\Live\Components\Library;
use Milpa\Live\Components\WebLibrary;
use Milpa\Live\Contracts\Rendering\ComponentRendererInterface;
use Milpa\Live\DataSource\InMemoryDataSourceRegistry;
use Milpa\Live\Rendering\AutocompleteHtmlRenderer;
use Milpa\Live\Rendering\BrandMarkHtmlRenderer;
use Milpa\Live\Rendering\CodeBlockHtmlRenderer;
use Milpa\Live\Rendering\ContentHtmlRenderer;
use Milpa\Live\Rendering\DashboardHtmlRenderer;
use Milpa\Live\Rendering\FormPrimitiveHtmlRenderer;
use Milpa\Live\Rendering\PrimitivesHtmlRenderer;
use Milpa\Live\Rendering\StateMachineHtmlRenderer;
use Milpa\Live\Support\StrictCspMarkup;
use Milpa\Live\Transport\XhtmlStateTransferCodec;
use Milpa\Live\ValueObjects\ComponentContext;
use Milpa\Live\ValueObjects\RenderRequest;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every component this package paints, under the policy the framework turns on by default
 * (greenhouse decisions/0675): nothing inline, and nothing the CSP build of Alpine cannot interpret.
 *
 * The list of cases is compared with what the two libraries DECLARE, so a component added without a case
 * here is red instead of unjudged.
 */
#[CoversNothing]
final class StrictCspRenderingTest extends TestCase
{
    private const array TABS = [
        ['id' => 'a', 'label' => 'A', 'badge' => '2', 'children' => [
            ['component' => 'progress', 'props' => ['value' => 5, 'max' => 10, 'label' => 'Half'], 'children' => []],
            ['component' => 'progress', 'props' => ['indeterminate' => true], 'children' => []],
        ]],
        ['id' => 'b', 'label' => 'B', 'content' => 'text'],
        ['id' => 'c', 'label' => 'C', 'disabled' => true],
    ];

    /** @return list<array{string, array<string, mixed>}> component name and props; a name may repeat */
    private static function renders(): array
    {
        $field = ['name' => 'n', 'label' => 'L', 'hint' => 'H', 'error' => 'E', 'persistKey' => 'k'];
        $options = ['options' => [['value' => 'a', 'label' => 'A']], 'placeholder' => 'Pick'];

        return [
            ['autocomplete', ['name' => 'c', 'label' => 'C', 'source' => 's', 'multiple' => true]],
            ['input', $field],
            ['input', $field + ['remote' => true]],
            ['textarea', $field],
            ['select', $field + $options],
            ['checkbox', $field],
            ['checkbox', $field + ['remote' => true]],
            ['dashboard-shell', ['childrenHtml' => self::paint('dashboard-topbar', ['title' => 'T', 'eyebrow' => 'E'])]],
            ['dashboard-topbar', ['title' => 'T', 'eyebrow' => 'E']],
            ['dashboard-sidebar', ['items' => [['key' => 'a', 'label' => 'A', 'href' => '#a']], 'active' => 'a']],
            ['dashboard-main', []],
            ['dashboard-grid', ['columns' => 2]],
            ['dashboard-panel', ['title' => 'T', 'description' => 'D', 'span' => 2]],
            ['dashboard-page-header', ['title' => 'T', 'eyebrow' => 'E', 'description' => 'D']],
            ['dashboard-action-button', ['label' => 'Go']],
            ['dashboard-alert-list', ['items' => [['count' => 1, 'text' => 'x']]]],
            ['metric-card', ['title' => 'T', 'value' => '1', 'delta' => '+1', 'trend' => 'up']],
            ['data-table', [
                'columns' => [['key' => 'a', 'label' => 'A'], ['key' => 'b', 'label' => 'B', 'align' => 'right']],
                'rows' => [['id' => 'r1', 'a' => 'x', 'b' => 1]],
                'selectable' => true,
                'persistKey' => 'k',
            ]],
            ['state-machine', ['machine' => ['initial' => 'draft', 'transitions' => ['draft' => ['publish' => ['to' => 'live']], 'live' => []]]]],
            ['stack', ['childrenHtml' => '<p>x</p>']],
            ['badge', ['label' => 'x']],
            ['callout', ['title' => 'x', 'body' => 'y']],
            ['progress', ['label' => 'P', 'value' => 3, 'max' => 4]],
            ['progress', ['indeterminate' => true]],
            ['tabs', ['activeTab' => 'a', 'tabs' => self::TABS]],
            ['tabs', ['activeTab' => 'a', 'tabs' => self::TABS, 'busy' => true]],
            ['disclosure', ['title' => 'T', 'summary' => 'S', 'body' => 'B', 'open' => true]],
            ['brand-mark', ['state' => 'sown']],
            ['code-block', ['command' => 'ls', 'label' => 'x']],
            ['content', ['roles' => ['title' => 't', 'body' => 'b'], 'rows' => [['t' => 'x', 'b' => 'y']]]],
        ];
    }

    /** @param array<string, mixed> $props */
    private static function paint(string $name, array $props): string
    {
        foreach ([new Library(), new WebLibrary()] as $library) {
            foreach ($library->declaredComponents() as $class) {
                if ($class::contract()->name === $name) {
                    $component = $class === AutocompleteComponent::class ? new $class(new InMemoryDataSourceRegistry()) : new $class();

                    return self::renderer($name)->render($component, new RenderRequest(new ComponentContext($name . '-1'), $props))->output;
                }
            }
        }
        self::fail('No library declares ' . $name);
    }

    private static function renderer(string $name): ComponentRendererInterface
    {
        $client = new AlpineRuntimeAdapter();
        $codec = new XhtmlStateTransferCodec();

        return match (true) {
            $name === 'autocomplete' => new AutocompleteHtmlRenderer($client, $codec),
            $name === 'state-machine' => new StateMachineHtmlRenderer($client, $codec),
            $name === 'brand-mark' => new BrandMarkHtmlRenderer(),
            $name === 'code-block' => new CodeBlockHtmlRenderer(),
            $name === 'content' => new ContentHtmlRenderer(),
            \in_array($name, ['input', 'textarea', 'select', 'checkbox'], true) => new FormPrimitiveHtmlRenderer($client, $codec),
            \in_array($name, ['stack', 'badge', 'callout', 'progress', 'tabs', 'disclosure'], true) => new PrimitivesHtmlRenderer($client, $codec),
            default => new DashboardHtmlRenderer($client, $codec),
        };
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function components(): iterable
    {
        foreach (self::renders() as $index => [$name, $props]) {
            yield $index . ' ' . $name => [$name, $props];
        }
    }

    /** @param array<string, mixed> $props */
    #[DataProvider('components')]
    public function testAComponentRendersNothingAStrictPolicyBlocks(string $name, array $props): void
    {
        self::assertSame([], StrictCspMarkup::violations(self::paint($name, $props)));
    }

    public function testEveryDeclaredComponentIsJudged(): void
    {
        $declared = [];
        foreach ([new Library(), new WebLibrary()] as $library) {
            foreach ($library->declaredComponents() as $class) {
                $declared[] = $class::contract()->name;
            }
        }
        $judged = array_values(array_unique(array_column(self::renders(), 0)));
        sort($declared);
        sort($judged);

        self::assertSame($declared, $judged);
    }

    /**
     * The other half of the binding: `tests/js/strict-csp.test.mjs` asks the real factories for the same
     * names from the same file. A name printed here and answered by nobody is a control that does nothing.
     */
    public function testEveryFactoryIsAskedOnlyForTheNamesItsScriptIsTestedToAnswer(): void
    {
        $bound = [];
        foreach (self::renders() as [$name, $props]) {
            $html = (string) preg_replace('~<script.*?</script>~s', '', self::paint($name, $props));
            preg_match_all('~\s(x-|@|:)([\w:.-]+)="([^"]*)"~', $html, $matches, \PREG_SET_ORDER);
            $factory = null;
            $names = [];
            foreach ($matches as [, $prefix, $attribute, $expression]) {
                if ($prefix . $attribute === 'x-data') {
                    self::assertNull($factory, $name . ' has one scope, so every name is asked of it');
                    $factory = $expression;
                } elseif ($expression !== '') {
                    $names[] = $prefix . $attribute === 'x-for' ? (string) preg_replace('~^.*\sin\s+~', '', $expression) : $expression;
                }
            }
            if ($name === 'dashboard-topbar') {
                continue; // bound inside the shell, which is judged above
            }
            if ($factory === null) {
                self::assertSame([], $names, $name . ' binds names with no scope to answer them');

                continue;
            }
            $bound[$factory] = array_merge($bound[$factory] ?? [], $names);
        }
        foreach ($bound as $factory => $names) {
            $bound[$factory] = array_values(array_unique($names));
            sort($bound[$factory]);
        }
        ksort($bound);

        $known = json_decode((string) file_get_contents(\dirname(__DIR__) . '/Fixtures/alpine-bindings.json'), true, 16, \JSON_THROW_ON_ERROR);
        self::assertSame($known, $bound);
    }
}
