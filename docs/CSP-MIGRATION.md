# Moving a house to a strict Content-Security-Policy

The renderers and runtimes of `milpa/live-web` work under this header, with no `'unsafe-inline'` and no
`'unsafe-eval'`:

```http
Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; object-src 'none'; base-uri 'self'
```

The vendored Alpine does not yet: see the next section. This guide is for a house that already has its own pages, factories and renderers. A house that only
composes the shipped components has nothing to rewrite: read [What a host has to serve](#what-a-host-has-to-serve)
and [Turning the header on](#turning-the-header-on).

## What changes when you update the package

**The expressions you wrote keep working.** The vendored `alpine.min.js` is still the standard build. Only the
markup and the runtimes of this package changed, and [a host has a few files to check](#what-a-host-has-to-serve).

**A later release replaces that file with Alpine's CSP build, with or without the header.** The file will keep its
name, its version and its URL, but that build does not evaluate expressions. It reads each one as a property
path — `open`, `item.label`, `$store.cart.total` — and calls the value when it is a function. For anything
else it prints a warning in the console and the binding does nothing:

| Works | Does not |
|---|---|
| `x-data="cart"` | `x-data="cart({ id: 7 })"`, `x-data="{ open: false }"`, `x-data` with no value |
| `@click="save"` | `@click="save()"`, `@click="save(7)"`, `@click="open = !open"` |
| `x-show="isOpen"` | `x-show="!closed"`, `x-show="items.length > 0"` |
| `x-text="item.label"` | `x-text="'#' + item.id"`, `x-text="$store.cart['total']"` |
| `x-for="item in items"` | `x-for="item in items.filter(visible)"` |

Migrate your own markup before that release. The runtimes and every shipped renderer work with both builds, so a
page that is ready can use the CSP build today. Serve
`https://cdn.jsdelivr.net/npm/@alpinejs/csp@3.14.3/dist/cdn.min.js` from your own origin and name it:

```php
$urls = [ClientRuntime::ALPINE => '/assets/alpine-csp.js'] + ClientRuntime::defaultUrls();
echo $boot->html($urls, $assets);
```

A page with the standard build needs `script-src 'self' 'unsafe-eval'`: without it, no binding runs.

## Finding what is left

1. **In your page tests.** `StrictCspMarkup` reads the rendered HTML and names every inline script, inline
   style, `on*` attribute and expression the CSP build cannot interpret:

   ```php
   use Milpa\Live\Support\StrictCspMarkup;

   self::assertSame([], StrictCspMarkup::violations($html));
   ```

2. **In the browser.** Send the policy as a report first (see [below](#turning-the-header-on)) and use the
   page with the console open. Look for `Content-Security-Policy` and for `Alpine is unable to interpret`.
   This finds what the first check cannot: a name that no factory answers to, and a script that writes
   `element.setAttribute('style', …)`.

## The patterns

The rule behind all of them: **markup names, scripts act, and data is JSON in an attribute.**

### A scope written in place becomes a registered factory

```html
<!-- before -->
<div x-data="{ open: false }" :class="open ? 'is-open' : ''">
  <button @click="open = !open" :aria-expanded="open ? 'true' : 'false'">Filters</button>
  <p x-show="!open">Closed</p>
</div>
```

```html
<!-- after -->
<div x-data="filters" :class="openClass">
  <button @click="toggle" :aria-expanded="ariaExpanded">Filters</button>
  <p x-show="isClosed">Closed</p>
</div>
```

```js
MilpaLive.register('filters', function () {
  return {
    open: false,
    toggle() { this.open = !this.open; },
    isClosed() { return !this.open; },
    openClass() { return this.open ? 'is-open' : ''; },
    ariaExpanded() { return this.open ? 'true' : 'false'; },
  };
});
```

Every `!`, `? :`, `&&` and comparison becomes a method that answers. Load the file between the runtime and
Alpine: declare it in the renderer's `ClientAssets` and `LiveBoot::html()` puts it there.

### Arrow functions in `x-data` and in handlers become methods

```html
<!-- before -->
<ul x-data="{ items: [3, 1, 2], sorted() { return [...this.items].sort((a, b) => a - b) } }">
  <template x-for="n in sorted()" :key="n">
    <li @click="items = items.filter((other) => other !== n)" x-text="n"></li>
  </template>
</ul>
```

```html
<!-- after -->
<ul x-data="numbers" data-milpa-config='{"items":[3,1,2]}'>
  <template x-for="n in sorted" :key="n">
    <li @click="removeNumber" x-text="n"></li>
  </template>
</ul>
```

```js
MilpaLive.register('numbers', function (config) {
  return {
    items: config.items,
    sorted() { return [...this.items].sort((a, b) => a - b); },
    removeNumber() { this.items = this.items.filter((other) => other !== this.n); },
  };
});
```

Inside `x-for`, `this` also carries the loop's own names: `this.n` above is the number of that row.

### Configuration, numbers and lists go to `data-milpa-config`

```html
<!-- before -->
<div x-data="chart({ max: 120, points: [4, 8, 15], label: 'Sales' })"></div>
```

```html
<!-- after -->
<div x-data="chart" data-milpa-config='{"max":120,"points":[4,8,15],"label":"Sales"}'></div>
```

`MilpaLive.register()` parses the attribute and passes the result as the factory's first argument, so
`function chart(config) { … }` does not change. From PHP, let the helper write both attributes:

```php
use Milpa\Live\Support\AlpineBinding;
use Milpa\Live\Support\Html;

echo '<div ' . Html::attrs(AlpineBinding::scope('chart', ['max' => 120, 'points' => $points])) . '></div>';
```

Numbers stay numbers and nothing needs quoting by hand. JSON that cannot be parsed is an error that names the
factory. When a later render changes the configuration, the runtime mounts that element again with it.

For data the whole page shares, or too large for an attribute, use a data block. The browser does not run it,
so the policy allows it:

```html
<!-- after -->
<script type="application/json" id="report-rows">[{"id":1,"total":4200}]</script>
<table x-data="report"></table>
```

```js
MilpaLive.register('report', function () {
  return { rows: JSON.parse(document.getElementById('report-rows').textContent) };
});
```

Encode it with `JSON_HEX_TAG`, so that no value can close the tag.

### A handler with arguments declares them

```html
<!-- before -->
<section x-data="milpaComponent({ componentId: 'task-1' })">
  <button @click="act('toggle', { id: 7, done: true })">Done</button>
</section>
```

```html
<!-- after -->
<section data-milpa-component-id="task-1" x-data="milpaComponent">
  <button @click="dispatchAction" data-milpa-action="toggle" data-milpa-payload='{"id":7,"done":true}'>Done</button>
</section>
```

`milpaComponent` takes its id from `data-milpa-component-id`, which a component's root already has. From PHP:

```php
echo '<button ' . Html::attrs(AlpineBinding::action('toggle', ['id' => 7, 'done' => true])) . '>Done</button>';
```

A payload that depends on client state is a method of your own factory that calls `this.act(…)`.

### Forms and `FormData`

```html
<!-- before -->
<form @submit.prevent="act('save', Object.fromEntries(new FormData($event.target)))">
  <input name="title">
</form>
```

```html
<!-- after -->
<form @submit.prevent="dispatchAction" data-milpa-action="save" data-milpa-payload='{"id":7}'>
  <input name="title">
</form>
```

On a form, `dispatchAction` sends its fields plus the declared payload. When both have the same name the
declared value wins, so a field cannot replace what the server wrote.

`Object.fromEntries` keeps the last value of a repeated name. If your handler did more than that — read
`getAll()`, convert a number, skip empty fields — keep it, as a method. A method named by a handler receives
the event:

```html
<!-- after -->
<form @submit.prevent="saveOrder">
  <input name="quantity" type="number">
  <select name="tags" multiple><option>new</option></select>
</form>
```

```js
saveOrder(event) {
  const form = new FormData(event.target);
  return this.act('save', { quantity: Number(form.get('quantity')), tags: form.getAll('tags') });
}
```

### `x-model` needs something it can write to

Plain `x-model="title"` reads but cannot write: writing evaluates an assignment. Bind a name that answers with
a getter and a setter. `MilpaLive.bindings.model()` makes one for a property:

```html
<!-- after -->
<input x-data="titleField" x-model="titleModel">
```

```js
MilpaLive.register('titleField', function () {
  return { title: '', titleModel: MilpaLive.bindings.model('title') };
});
```

`StrictCspMarkup` cannot see this one — `x-model="title"` is a valid path — so check your inputs in the
browser.

### Signals with a dot in their name

```html
<!-- before -->
<span x-text="$store.milpa['desktop.tab']"></span>
```

```html
<!-- after -->
<span x-data="activeTab" x-text="label"></span>
```

```js
MilpaLive.register('activeTab', function () {
  return { label() { return this.$store.milpa['desktop.tab']; } };
});
```

A signal with a plain name needs no factory: `x-text="$store.milpa.total"`.

### Inline styles

```html
<!-- before -->
<div style="display:grid;gap:1rem"><span style="width:42%"></span></div>
```

```html
<!-- after -->
<div class="report-grid"><svg class="report-bar" width="42%" aria-hidden="true"></svg></div>
```

A fixed value is a class. For a value known only when rendering, use `<progress value="42" max="100">`, the
`width` of an `<svg>`, or an attribute with one rule per value: that is how `dashboard-grid` paints its one to
six columns from `data-milpa-columns`. Setting `element.style.width` from a script is allowed, and so is
`x-show`; `setAttribute('style', …)` and a string in `:style` are not.

The grid and the panel used to carry their layout in a `style` attribute that no stylesheet could override.
It is now a rule in the `milpa.layouts` layer. If you have rules of your own for `.mui-dashboard-grid` or for a
panel's `grid-column`, they start to apply.

### Inline scripts, inline styles and `on*` attributes

```html
<!-- before -->
<style>.report { color: red }</style>
<button onclick="window.print()">Print</button>
<script>window.reportId = 7</script>
```

```html
<!-- after -->
<link rel="stylesheet" href="/assets/report.css">
<button data-report-print>Print</button>
<script src="/assets/report.js" data-report-id="7" defer></script>
```

A script reads its own attributes with `document.currentScript.dataset.reportId`, and attaches its own
listeners. `x-init="init()"` disappears: Alpine already calls the `init()` of a factory, so it used to run twice.

## What a host has to serve

- **The three runtime files** at the URLs it already uses. Their content changed under the same names. If you
  serve them with a long `max-age`, change the URLs: new markup does not work with the old runtimes.
- **`milpa-live.js` on every page with a `dashboard-shell`.** Its navigation used to be an expression and is now
  the `milpaShellNav` factory of that file.
- **The layout rules** of the grid and the panel. `ComponentStyles::path()` (`milpa-components.css`) already has
  them. If you serve another build of the design system, add `ComponentStyles::path(ComponentStyles::RUNTIME)`.
- **The files that components declare**, such as the styles of `brand-mark`. `PageAssets::styleTag()` and
  `scriptTag()` write them inline, which the policy blocks. Link them instead:

  ```php
  $assets = $orchestrator->collect($contracts, $locale);
  echo $boot->html($urls, $declared->merge($assets->clientAssets('/live/components')));
  echo $assets->messagesTag(); // JSON: allowed
  ```

  Answer those URLs from every contract the house knows, because a file's name depends only on its component:

  ```php
  $file = $orchestrator->collect($allContracts)->files()[$name] ?? null; // null is a 404
  // $file['type'] is the Content-Type and $file['body'] the bytes. The name carries a hash of the content,
  // so `Cache-Control: public, max-age=31536000, immutable` is safe.
  ```

  Give the same prefix to the endpoint, so that a component that first appears in a live response arrives by
  URL too:

  ```php
  new LiveEndpoint(/* … */, componentAssetsPrefix: '/live/components');
  ```

  Without it a response carries the bytes, as before. The runtime applies the styles as a stylesheet object,
  which the policy allows in current browsers. It cannot run the scripts.

## Turning the header on

`milpa/web-security` 0.4 sends it. Start with a report, which blocks nothing:

```php
use Milpa\WebSecurity\ContentSecurityPolicy;
use Milpa\WebSecurity\SecurityHeadersMiddleware;

$policy = ContentSecurityPolicy::strict();

new SecurityHeadersMiddleware($policy, reportOnly: true);
```

`strict()` sets `'self'` for `default-src`, `script-src`, `style-src`, `img-src`, `font-src`, `connect-src`,
`form-action` and `base-uri`, and `'none'` for `object-src` and `frame-ancestors`. Add only the origins you use:

```php
$policy = ContentSecurityPolicy::strict()->withAddedSources('img-src', 'data:');
```

When the console is clean on every page, remove `reportOnly`. To go page by page, pass a `matcher:` with the
paths that are ready. The middleware also sends `X-Frame-Options: DENY` and, over HTTPS, HSTS: read its
parameters before you enable it on a house that is framed or that still serves HTTP.
