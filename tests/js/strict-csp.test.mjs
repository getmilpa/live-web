/**
 * The client runtime under Alpine's CSP build, which reads an expression as a property path and nothing
 * else: no arguments, no operators, no literals. These tests drive the shipped files through that same
 * rule — a name is looked up and, when it is a function, called with the element in scope — so a binding
 * the browser could not interpret fails here first. A real browser under the strict header is the other half.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency · Apache-2.0
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import vm from 'node:vm';

const here = path.dirname(fileURLToPath(import.meta.url));
const resources = path.resolve(here, '../../resources');
const LOCAL = path.join(resources, 'milpa-live.js');
const REMOTE = path.join(resources, 'milpa-live-remote.js');
const evaluatesStrings = /\beval\s*\(|\bFunction\s*\(|AsyncFunction|getPrototypeOf\s*\(\s*(?:async\s+)?function|set(?:Timeout|Interval)\s*\(\s*['"`]/;
const bindings = JSON.parse(readFileSync(path.resolve(here, '../Fixtures/alpine-bindings.json'), 'utf8'));

const noCodeGeneration = { codeGeneration: { strings: false, wasm: false } };

function element(attributes = {}, extra = {}) {
  const el = {
    tagName: 'DIV',
    getAttribute: (name) => (name in attributes ? attributes[name] : null),
    hasAttribute: (name) => name in attributes,
    closest(selector) {
      const name = /^\[([a-z-]+)\]$/.exec(selector)?.[1];
      return name && name in attributes ? el : (extra.parent?.closest(selector) ?? null);
    },
    ...extra,
  };
  return el;
}

function runtime({ remote = true, sandbox: more = {} } = {}) {
  const listeners = {};
  const boot = { textContent: JSON.stringify({ endpoint: '/live', sessionId: 's', csrfToken: 't' }) };
  const sandbox = {
    console: { warn() {}, log() {}, error() {} },
    document: {
      addEventListener(type, fn) { (listeners[type] ||= []).push(fn); },
      getElementById: (id) => (id === 'milpa-live-boot' ? boot : null),
      querySelector: () => null,
    },
    ...more,
  };
  sandbox.window = sandbox;
  vm.createContext(sandbox, noCodeGeneration);
  for (const file of remote ? [LOCAL, REMOTE] : [LOCAL]) {
    vm.runInContext(readFileSync(file, 'utf8'), sandbox, { filename: file });
  }
  const factories = {};
  sandbox.Alpine = { data(name, factory) { factories[name] = factory; }, store: () => ({}), effect() {} };
  listeners['alpine:init'].forEach((fn) => fn());
  const sent = [];
  sandbox.MilpaLive.transport = (_, body) => { sent.push(body); return { status: 200, data: { state: '<next/>', data: {} } }; };
  return { sandbox, factories, sent, live: sandbox.MilpaLive };
}

// Alpine's `x-data="name"`: the provider is bound to the magics and called with no arguments.
const mount = (factory, el) => factory.call({ $el: el });

// Alpine's CSP evaluator, in miniature: walk the path, then call what is callable with the element in scope.
function evaluate(component, expression, { el = element(), event, scope = {} } = {}) {
  const merged = new Proxy(component, {
    get: (target, name) => (name === '$el' ? el : name in scope ? scope[name] : target[name]),
  });
  const value = expression.split('.').reduce((at, step) => {
    assert.notEqual(at[step], undefined, `"${expression}" is not interpretable by the CSP build`);
    return at[step];
  }, merged);
  return typeof value === 'function' ? value.apply(merged, event ? [event] : []) : value;
}

const withRoot = (component) => Object.assign(component, { $root: { querySelector: () => ({ textContent: '<signed/>' }), contains: () => false } });
const plain = (value) => JSON.parse(JSON.stringify(value));

test('no script of this package evaluates a string as code', () => {
  const files = [LOCAL, REMOTE,
    ...readdirSync(path.join(resources, 'components')).filter((f) => f.endsWith('.js')).map((f) => path.join(resources, 'components', f))];
  assert.ok(files.length >= 3);
  for (const file of files) {
    assert.doesNotMatch(readFileSync(file, 'utf8'), evaluatesStrings, path.basename(file));
  }
  // Alpine's standard build never writes `Function`: it takes the constructor off an async function.
  assert.match('Object.getPrototypeOf(async function(){}).constructor', evaluatesStrings, 'the pattern sees that route too');
});

// Asked by execution, not by text: the official CSP build still CONTAINS the standard evaluator and
// replaces it on its last line, so a search cannot tell the two builds apart. Switching code generation
// off is what the header does.
test('the vendored Alpine interprets bindings with code generation switched off', () => {
  const sandbox = { queueMicrotask() {}, MutationObserver: class {}, console: { warn() {} }, document: { addEventListener() {}, createElement: () => ({}) }, Element: class {}, setTimeout() {} };
  sandbox.window = sandbox;
  vm.createContext(sandbox, noCodeGeneration);
  assert.throws(() => vm.runInContext('new Function("return 1")', sandbox), /Code generation from strings disallowed/);
  vm.runInContext(readFileSync(path.join(resources, 'vendor/alpine.min.js'), 'utf8'), sandbox);

  const el = { _x_dataStack: [{ open: true, item: { label: 'Acme' }, shown() { return this.open ? 'yes' : 'no'; } }] };
  assert.deepEqual(['open', 'item.label', 'shown'].map((expression) => sandbox.Alpine.evaluate(el, expression)), [true, 'Acme', 'yes']);
});

test('every name a renderer binds is one its factory answers to', () => {
  const { factories } = runtime();
  const scope = { item: { label: 'Acme', value: 'acme' }, index: 0, rowId: 'r-1' };
  for (const [name, expressions] of Object.entries(bindings)) {
    const component = mount(factories[name], element());
    for (const expression of expressions) {
      const steps = expression.split('.');
      const value = steps.reduce((at, step) => at?.[step], { ...component, ...scope });
      assert.notEqual(value, undefined, `${name}: ${expression}`);
    }
  }
});

test('a factory named without arguments reads its configuration from the element', () => {
  const { factories } = runtime({ remote: false });
  const el = element({ 'data-milpa-config': JSON.stringify({ componentId: 'f', storage: 'none', initialState: { value: 'server' } }) });

  assert.equal(mount(factories.milpaField, el).value, 'server');
  assert.equal(factories.milpaField({ initialState: { value: 'direct' } }).value, 'direct', 'an explicit argument still wins');
  assert.equal(factories.milpaField.call({ $el: el }, { initialState: { value: 'direct' } }).value, 'direct');
});

test('a plugin factory receives the declared configuration through the same registry', () => {
  const { factories, live } = runtime();
  live.register('pluginView', (config = { tab: 'default' }, extra) => ({ tab: config.tab, extra }));

  assert.equal(mount(factories.pluginView, element({ 'data-milpa-config': '{"tab":"orders"}' })).tab, 'orders');
  assert.equal(mount(factories.pluginView, element()).tab, 'default', 'nothing declared keeps the factory\'s own default');
  live.register('ownsElement', function (config) { return { tag: this.$el.tagName, tab: config.tab }; });
  assert.deepEqual(plain(mount(factories.ownsElement, element({ 'data-milpa-config': '{"tab":"orders"}' }))), { tag: 'DIV', tab: 'orders' }, 'the magics stay on `this`');
  assert.deepEqual(plain(factories.pluginView({ tab: 'a' }, 'b')), { tab: 'a', extra: 'b' }, 'every explicit argument is passed on');
});

test('a declared configuration that cannot be read fails by name instead of mounting empty', () => {
  const { factories } = runtime();
  assert.throws(() => mount(factories.milpaDataTable, element({ 'data-milpa-config': '{broken' })), /milpaDataTable.*data-milpa-config/);
});

test('a field binds its value, its input and its error by name', async () => {
  const { factories } = runtime();
  for (const name of ['milpaField', 'milpaFieldRemote']) {
    const field = factories[name]({ componentId: 'f', storage: 'none', initialState: { value: 'a' } });
    const model = evaluate(field, 'valueModel');
    assert.equal(model.get(), 'a');
    model.set('b');
    assert.equal(field.value, 'b', `${name}: the model writes back`);
    await evaluate(field, 'changeFromEvent', { event: { target: { value: 'c' } } });
    assert.equal(field.value, 'c');
    assert.equal(evaluate(field, 'hasNoError'), true);
    assert.equal(evaluate(field, 'ariaInvalid'), 'false');
    field.error = 'Required';
    assert.equal(evaluate(field, 'hasNoError'), false);
    assert.equal(evaluate(field, 'ariaInvalid'), 'true');
  }
});

test('a checkbox binds its checked state, and an event is never taken for a value', async () => {
  const { factories, sent } = runtime();
  const local = factories.milpaCheckbox({ componentId: 'c', storage: 'none', initialState: { checked: true } });
  const model = evaluate(local, 'checkedModel');
  assert.equal(model.get(), true);
  model.set(false);
  assert.equal(local.checked, false);
  await evaluate(local, 'changeFromEvent', { event: { target: { checked: true, value: '1' } } });
  assert.equal(local.checked, true);
  await evaluate(local, 'changeFromEvent', { event: { target: { checked: false, value: '1' } } });
  assert.equal(local.checked, false, 'a box says yes or no, not its value');

  const click = { preventDefault() {}, target: {} };
  await evaluate(local, 'reset', { event: click });
  assert.equal(local.checked, false, 'reset bound by name restores the initial value, not the event');
  const field = factories.milpaField({ componentId: 'f', storage: 'none', value: 'first' });
  await field.change('second');
  await evaluate(field, 'reset', { event: click });
  assert.equal(field.value, 'first');

  const remote = withRoot(factories.milpaCheckboxRemote({ componentId: 'r', initialState: { checked: true } }));
  await evaluate(remote, 'toggle', { event: click });
  assert.equal(remote.checked, false, 'toggle bound by name flips, whatever the event is');
  await evaluate(remote, 'changeFromEvent', { event: { target: { checked: true } } });
  assert.deepEqual(sent.map((body) => [body.action, body.payload.checked]), [['change', false], ['change', true]]);
});

test('a table reads its column and its row from the markup, locally and over the wire', async () => {
  const config = { componentId: 't', storage: 'none', initialState: { selectedRows: ['r-1'], sortBy: 'name', sortDirection: 'desc' } };
  for (const remote of [false, true]) {
    const { factories, sent } = runtime({ remote });
    const table = withRoot(factories.milpaDataTable(config));
    const name = element({ 'data-milpa-column': 'name' });
    const total = element({ 'data-milpa-column': 'total' });
    const row = element({ 'data-milpa-row': 'r-1' });
    const box = element({}, { parent: element({ 'data-milpa-row': 'r-2' }) });

    assert.equal(evaluate(table, 'columnSort', { el: name }), 'descending');
    assert.equal(evaluate(table, 'columnSort', { el: total }), 'none');
    assert.equal(evaluate(table, 'columnMark', { el: name }), remote ? '↓' : 'v');
    assert.equal(evaluate(table, 'ariaSelected', { el: row }), 'true');
    assert.equal(evaluate(table, 'rowSelected', { el: box }), false, 'the control asks for the row that contains it');
    assert.equal(evaluate(table, 'ariaSelected', { el: box }), 'false');

    await evaluate(table, 'toggleSelectedRow', { el: box, event: {} });
    assert.deepEqual(plain(table.selectedRows), ['r-1', 'r-2']);
    await evaluate(table, 'sortColumn', { el: total, event: {} });
    if (remote) {
      await evaluate(table, 'goToPage', { el: element({ 'data-milpa-page': '3' }), event: {} });
      await evaluate(table, 'dispatchAction', { el: element({ 'data-milpa-action': 'export' }), event: {} });
      assert.deepEqual(plain(sent.map((body) => [body.action, body.payload])), [
        ['toggle-row', { rowId: 'r-2' }], ['sort', { key: 'total' }], ['page', { page: 3 }], ['export', {}],
      ]);
    } else {
      assert.equal(table.sortBy, 'total');
    }
    assert.throws(() => evaluate(table, 'sortColumn', { event: {} }), /data-milpa-column/, 'a missing name is said, not sent empty');
    assert.throws(() => evaluate(table, 'toggleSelectedRow', { event: {} }), /data-milpa-row/);
  }
});

test('the autocomplete is driven by names and by the item its loop put in scope', async () => {
  const { factories, sent } = runtime();
  const items = [{ value: 'a', label: 'A' }, { value: 'b', label: 'B' }, { value: 'c', label: 'C' }];
  const box = withRoot(factories.milpaAutocomplete({ componentId: 'ac', multiple: true, initialState: { query: 'x', items, selected: [items[0]] } }));

  const model = evaluate(box, 'queryModel');
  model.set('mil');
  assert.equal(box.query, 'mil');
  assert.equal(evaluate(box, 'ariaExpanded'), 'false');
  box.open = true;
  assert.equal(evaluate(box, 'ariaExpanded'), 'true');
  evaluate(box, 'moveNext', { event: {} });
  assert.equal(box.activeIndex, 0);
  assert.equal(evaluate(box, 'ariaActive', { scope: { index: 0 } }), 'true');
  assert.equal(evaluate(box, 'ariaActive', { scope: { index: 1 } }), 'false');
  evaluate(box, 'movePrevious', { event: {} });
  assert.equal(box.activeIndex, 2, 'it wraps');
  evaluate(box, 'close', { event: {} });
  assert.equal(box.open, false);

  assert.equal(evaluate(box, 'showsNoResults'), false, 'there are results');
  box.items = [];
  assert.equal(evaluate(box, 'showsNoResults'), true);
  box.loading = true;
  assert.equal(evaluate(box, 'showsNoResults'), false, 'still asking');
  box.loading = false;
  box.query = '';
  assert.equal(evaluate(box, 'showsNoResults'), false, 'nothing was asked');

  await evaluate(box, 'selectItem', { scope: { item: items[1] }, event: {} });
  await evaluate(box, 'removeItem', { scope: { item: items[0] }, event: {} });
  assert.deepEqual(plain(sent.map((body) => [body.action, body.payload.item.value])), [['select', 'b'], ['remove', 'a']]);
});

test('a component dispatches the action and the payload its markup declares', async () => {
  const { factories, sent } = runtime();
  const component = withRoot(mount(factories.milpaComponent, element({ 'data-milpa-component-id': 'task-1' })));
  assert.equal(component.componentId, 'task-1', 'the root already says which component it is');
  assert.equal(mount(factories.milpaComponent, element({ 'data-milpa-component-id': 'a', 'data-milpa-config': '{"componentId":"b"}' })).componentId, 'b');

  await evaluate(component, 'dispatchAction', { el: element({ 'data-milpa-action': 'open', 'data-milpa-payload': '{"id":7,"tags":["a"]}' }), event: {} });
  await evaluate(component, 'dispatchAction', { el: element({ 'data-milpa-action': 'refresh' }), event: {} });
  await evaluate(component, 'fireTransition', { el: element({ 'data-milpa-action': 'publish' }), event: {} });
  const details = { open: true };
  await evaluate(component, 'toggleDisclosure', { el: element({}, { closest: (s) => (s === 'details' ? details : null) }), event: {} });
  assert.deepEqual(plain(sent.map((body) => [body.action, body.payload])), [
    ['open', { id: 7, tags: ['a'] }], ['refresh', {}], ['fire', { event: 'publish' }], ['toggle', { open: false }],
  ]);

  assert.equal(evaluate(component, 'ariaBusy'), 'false');
  component.busy = true;
  assert.equal(evaluate(component, 'ariaBusy'), 'true');
});

test('a form dispatches its fields, and what the server declared is not overwritten by them', async () => {
  class FormData {
    constructor(form) { this.form = form; }
    [Symbol.iterator]() { return Object.entries(this.form.fields)[Symbol.iterator](); }
  }
  const { factories, sent } = runtime({ sandbox: { FormData } });
  const component = withRoot(factories.milpaComponent({ componentId: 'task' }));
  const form = element({ 'data-milpa-action': 'save', 'data-milpa-payload': '{"id":7}' }, { tagName: 'FORM', fields: { title: 'One', id: '9' } });
  await evaluate(component, 'dispatchAction', { el: form, event: {} });
  assert.deepEqual(plain([sent[0].action, sent[0].payload]), ['save', { title: 'One', id: 7 }]);
});

test('a form of an XHTML document, whose tag name is lower case, sends its fields too', async () => {
  class FormData {
    constructor(form) { this.form = form; }
    [Symbol.iterator]() { return Object.entries(this.form.fields)[Symbol.iterator](); }
  }
  const { factories, sent } = runtime({ sandbox: { FormData } });
  const component = withRoot(factories.milpaComponent({ componentId: 'task' }));
  await evaluate(component, 'dispatchAction', { el: element({ 'data-milpa-action': 'save' }, { tagName: 'form', fields: { title: 'One' } }), event: {} });
  assert.deepEqual(plain(sent[0].payload), { title: 'One' });
});

test('an action that cannot be read is refused before anything is sent', () => {
  const { factories, sent } = runtime();
  const component = withRoot(factories.milpaComponent({ componentId: 'task' }));
  assert.throws(() => evaluate(component, 'dispatchAction', { event: {} }), /data-milpa-action/);
  assert.throws(() => evaluate(component, 'fireTransition', { event: {} }), /data-milpa-action/);
  assert.throws(() => evaluate(component, 'dispatchAction', { el: element({ 'data-milpa-action': 'x', 'data-milpa-payload': '{no' }), event: {} }), /data-milpa-payload/);
  assert.equal(sent.length, 0);
  assert.equal(component.busy, false);
});

test('the shell opens and closes its navigation by name', () => {
  const { factories } = runtime({ remote: false });
  const shell = mount(factories.milpaShellNav, element());
  assert.deepEqual([evaluate(shell, 'navClass'), evaluate(shell, 'navExpanded')], ['', 'false']);
  evaluate(shell, 'toggleNav', { event: {} });
  assert.equal(shell.navOpen, true);
  assert.deepEqual([evaluate(shell, 'navClass'), evaluate(shell, 'navExpanded')], ['mui-shell--nav-open', 'true']);
  evaluate(shell, 'toggleNav', { event: {} });
  assert.equal(shell.navOpen, false);
});
