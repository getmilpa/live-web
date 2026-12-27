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

namespace Milpa\Live\Tests\Support;

use Milpa\Live\Support\AlpineBinding;
use Milpa\Live\Support\Html;
use Milpa\Live\Support\StrictCspMarkup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(AlpineBinding::class)]
final class AlpineBindingTest extends TestCase
{
    public function testAScopeIsNamedAndItsConfigurationSitsBesideIt(): void
    {
        $attributes = AlpineBinding::scope('milpaDataTable', ['componentId' => 'año/1', 'page' => 2, 'rows' => []]);

        self::assertSame('milpaDataTable', $attributes['x-data']);
        self::assertSame('{"componentId":"año/1","page":2,"rows":[]}', $attributes['data-milpa-config']);
    }

    public function testAScopeWithNothingToSayDeclaresNoConfiguration(): void
    {
        self::assertSame(['x-data' => 'milpaShellNav'], AlpineBinding::scope('milpaShellNav'));
    }

    public function testAnActionDeclaresItsNameAndItsPayload(): void
    {
        self::assertSame(
            ['data-milpa-action' => 'open', 'data-milpa-payload' => '{"id":7}', '@click' => 'dispatchAction'],
            AlpineBinding::action('open', ['id' => 7]),
        );
        self::assertSame(
            ['data-milpa-action' => 'save', '@submit.prevent' => 'dispatchAction'],
            AlpineBinding::action('save', on: 'submit.prevent'),
        );
    }

    /** A payload is read as an object: a list would arrive as one with numbers for names. */
    public function testAPayloadIsAlwaysAnObject(): void
    {
        self::assertSame('{"0":"a","1":"b"}', AlpineBinding::action('open', ['a', 'b'])['data-milpa-payload']);
        self::assertSame('{"0":1}', AlpineBinding::scope('milpaField', [1])['data-milpa-config']);
    }

    public function testDataCannotLeaveItsAttribute(): void
    {
        $hostile = '"><script>x()</script><b style=\'a\' onclick="y()';
        $html = '<div ' . Html::attrs(AlpineBinding::scope('milpaField', ['value' => $hostile])) . '></div>'
            . '<b ' . Html::attrs(AlpineBinding::action($hostile, ['value' => $hostile])) . '></b>';

        self::assertSame([], StrictCspMarkup::violations($html));
        self::assertSame(2, preg_match_all('/<[a-z]/', $html));
    }

    /** @return iterable<string, array{string}> */
    public static function notNames(): iterable
    {
        yield 'a call' => ['milpaField({})'];
        yield 'an object' => ['{ open: false }'];
        yield 'nothing' => [''];
        yield 'a trailing newline' => ["milpaField\n"];
    }

    #[DataProvider('notNames')]
    public function testOnlyANameCanBeAScope(string $factory): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('MilpaLive.register()');

        AlpineBinding::scope($factory);
    }

    public function testAnActionHasAName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        AlpineBinding::action('');
    }

    /** @return iterable<string, array{string}> */
    public static function notEvents(): iterable
    {
        yield 'nothing' => [''];
        yield 'a second attribute' => ['click onfocus'];
        yield 'an attribute with its value' => ['click=x autofocus onfocus'];
        yield 'a tab' => ["click\tonfocus"];
        yield 'a trailing newline' => ["click\n"];
        yield 'the end of the tag' => ['click>'];
        yield 'another attribute of the same tag' => ['click/onfocus'];
        yield 'its own prefix' => ['@click'];
        yield 'only a modifier' => ['.prevent'];
    }

    /**
     * The event is part of an attribute's name, and escaping covers values: a space, a slash or `=` there
     * would write a second attribute.
     */
    #[DataProvider('notEvents')]
    public function testOnlyAnEventCanBeListenedTo(string $on): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('event');

        AlpineBinding::action('open', on: $on);
    }

    #[TestWith(['click'])]
    #[TestWith(['submit.prevent'])]
    #[TestWith(['input.debounce.150ms'])]
    #[TestWith(['keydown.ctrl.enter'])]
    #[TestWith(['milpa:row-selected.window'])]
    #[TestWith(['row_moved'])]
    public function testAnEventKeepsItsNameAndItsModifiers(string $on): void
    {
        self::assertSame('dispatchAction', AlpineBinding::action('open', on: $on)['@' . $on] ?? null);
    }

    /** Whoever writes the attribute without escaping it still cannot end a script or open a tag from the data. */
    public function testDataCarriesNoTag(): void
    {
        $config = AlpineBinding::scope('milpaField', ['value' => '</script><b>'])['data-milpa-config'];

        self::assertStringNotContainsString('<', $config);
        self::assertStringNotContainsString('>', $config);
        self::assertSame(['value' => '</script><b>'], json_decode($config, true));
    }

    /** A configuration that cannot be written is an error here, not a component that mounts empty. */
    public function testAValueJsonCannotCarryIsRefused(): void
    {
        $this->expectException(\JsonException::class);

        AlpineBinding::scope('milpaField', ['value' => \INF]);
    }
}
