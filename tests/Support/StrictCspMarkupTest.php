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

use Milpa\Live\Support\StrictCspMarkup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The judge of markup under `default-src 'self'`: one case per way a page breaks there, and one per
 * lookalike that does not. A judge that only ever saw clean markup would pass by never looking.
 */
#[CoversClass(StrictCspMarkup::class)]
final class StrictCspMarkupTest extends TestCase
{
    /** @return iterable<string, array{string, string}> markup, and what the finding has to name */
    public static function blocked(): iterable
    {
        yield 'inline script' => ['<script>window.x=1</script>', '<script>'];
        yield 'inline module' => ['<script type="module">import "/a.js"</script>', '<script>'];
        yield 'inline script with a JavaScript type' => ['<script type="Text/JavaScript; charset=utf-8">x()</script>', '<script>'];
        yield 'inline import map' => ['<script type="importmap">{}</script>', '<script>'];
        yield 'style element' => ['<style>body{}</style>', '<style>'];
        yield 'style attribute' => ['<p class="a" style="width:50%">x</p>', 'style="width:50%"'];
        yield 'style attribute on an svg child' => ["<svg><rect style='--i:3'/></svg>", 'style="--i:3"'];
        yield 'event attribute' => ['<button onclick="go()">x</button>', 'onclick="go()"'];
        yield 'script url' => ['<a href=" javascript:go()">x</a>', 'href='];
        yield 'object literal' => ['<div x-data="{ open: false }"></div>', 'x-data="{ open: false }"'];
        yield 'factory call' => ['<div x-data="milpaField({})"></div>', 'x-data="milpaField({})"'];
        yield 'scope without a name' => ['<div x-data></div>', 'x-data=""'];
        yield 'nothing to show by' => ['<b x-show=""></b>', 'x-show=""'];
        yield 'a binding of nothing' => ['<b :title></b>', ':title=""'];
        yield 'a model of nothing' => ['<input x-model="">', 'x-model=""'];
        yield 'argument' => ['<b @click="act(\'x\')"></b>', '@click="act(\'x\')"'];
        yield 'escaped argument' => ['<b @click="sort(&quot;a&quot;)"></b>', '@click="sort("a")"'];
        yield 'operator' => ['<b x-bind:hidden="!error"></b>', 'x-bind:hidden="!error"'];
        yield 'ternary in a shorthand binding' => ['<b :class="open ? 1 : 2"></b>', ':class="open ? 1 : 2"'];
        yield 'assignment with modifiers' => ['<b @keydown.escape="open = false"></b>', '@keydown.escape="open = false"'];
        yield 'brackets' => ['<b x-text="$store.milpa[\'a.b\']"></b>', 'x-text='];
        yield 'literal' => ['<b :disabled="true"></b>', ':disabled="true"'];
        yield 'number' => ['<b x-text="1"></b>', 'x-text="1"'];
        yield 'key expression' => ['<template x-for="a in b" :key="\'i\' + a"></template>', ':key='];
        yield 'loop over an expression' => ['<template x-for="a in b.filter(c)"></template>', 'x-for="a in b.filter(c)"'];
        yield 'something after a quoted bracket' => ['<b title="a > b" style="color:red"></b>', 'style="color:red"'];
    }

    #[DataProvider('blocked')]
    public function testWhatTheBrowserWouldBlockIsNamed(string $markup, string $named): void
    {
        $found = StrictCspMarkup::violations($markup);

        self::assertCount(1, $found, implode("\n", $found));
        self::assertStringContainsString($named, $found[0]);
    }

    /** @return iterable<string, array{string}> */
    public static function allowed(): iterable
    {
        yield 'external script' => ['<script src="/a.js" defer></script>'];
        yield 'json data' => ['<script type="application/json">{"html":"<b style=\"x\" onclick=\"y()\">"}</script>'];
        yield 'linked data' => ['<script type="application/ld+json">{"@type":"Thing"}</script>'];
        yield 'signed state' => ['<script type="application/milpa+xhtml" data-milpa-state="a"><milpa-state x-data="{ a: 1 }"/></script>'];
        yield 'external stylesheet' => ['<link rel="stylesheet" href="/a.css">'];
        yield 'names, paths and loops' => ['<div x-data="milpaField" data-milpa-config="{&quot;style&quot;:&quot;a=b&quot;}" @input.debounce.150ms="search" x-text="item.label" x-show="$store.milpa.open"><template x-for="(item, index) in page.items" :key="item.id"></template></div>'];
        yield 'directives that take no expression' => ['<p x-cloak x-ignore x-ref="title" x-transition:enter="fade in" @click.prevent x-on:submit.stop=""></p>'];
        yield 'lookalikes' => ['<p data-style="a" title="style=&quot;x&quot; onclick=&quot;y&quot;">style="a" onclick="b"</p><!-- <style>a</style> -->'];
        yield 'width as a presentation attribute' => ['<svg width="42%"></svg>'];
    }

    #[DataProvider('allowed')]
    public function testWhatTheBrowserAllowsIsNotReported(string $markup): void
    {
        self::assertSame([], StrictCspMarkup::violations($markup));
    }

    public function testEveryFindingOfADocumentIsReportedInOrder(): void
    {
        $found = StrictCspMarkup::violations('<b style="a"></b><script>x</script><i @click="a()" onclick="b"></i>');

        self::assertCount(4, $found);
        self::assertStringContainsString('<b>', $found[0]);
        self::assertStringContainsString('<script>', $found[1]);
        self::assertStringContainsString('@click', $found[2]);
        self::assertStringContainsString('onclick', $found[3]);
    }
}
