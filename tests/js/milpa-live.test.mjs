/**
 * The client runtime's registry contract (greenhouse decisions/0211), measured by execution: a stub page
 * loads the shipped files verbatim (no build), a stub Alpine records what it is handed, and each rule of
 * "one runtime per page" is asserted — the double-load guard, the queue flushed after the built-ins, the
 * no-override error, the remote runtime's explicit replace path, the fail-loud without the local runtime,
 * and the CSRF refresh stored back into the boot.
 *
 * Run: `node --test 'tests/js/**\/*.test.mjs'` — or `npm test` (Node ≥ 22; node:test is built in, nothing to install).
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency · Apache-2.0
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import vm from 'node:vm';

const resources = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../resources');
const LOCAL = path.join(resources, 'milpa-live.js');
const REMOTE = path.join(resources, 'milpa-live-remote.js');

// A page: `window` is the context itself, `document` only knows the two things the runtimes ask at load
// time (listeners and elements by id), `console.warn` is recorded, and Alpine is absent until started.
function page(elements = {}) {
  const listeners = {};
  const warnings = [];
  const sandbox = {
    console: { warn: (m) => warnings.push(m), log() {}, error() {} },
    document: {
      addEventListener(type, fn) { (listeners[type] ||= []).push(fn); },
      getElementById(id) { return elements[id] || null; },
      querySelector() { return null; },
    },
  };
  sandbox.window = sandbox;
  vm.createContext(sandbox);
  const load = (file) => vm.runInContext(readFileSync(file, 'utf8'), sandbox, { filename: file });
  // A stub Alpine: it records every `Alpine.data` call in order.
  const stubAlpine = () => {
    const calls = [];
    const stores = {};
    sandbox.Alpine = {
      data(name, factory) { calls.push([name, factory]); },
      store(name, value) { if (value !== undefined) { stores[name] = value; } return stores[name]; },
      effect() {},
    };
    return calls;
  };
  // Start it the documented way: the stub appears, then `alpine:init` fires.
  const startAlpine = () => {
    const calls = stubAlpine();
    (listeners['alpine:init'] || []).forEach((fn) => fn());
    return calls;
  };
  // The wrong way round: Alpine is already on the page (and started) before the runtime loads.
  const presetAlpine = () => stubAlpine();
  return { sandbox, listeners, warnings, load, startAlpine, presetAlpine };
}

const throwsMatching = (fn, pattern) => {
  let thrown = null;
  try { fn(); } catch (e) { thrown = e; }
  assert.ok(thrown, 'expected an error');
  assert.match(String(thrown.message), pattern);
};

test('the second copy of the runtime is refused with a warning, and the first registry stands', () => {
  const p = page();
  p.load(LOCAL);
  const first = p.sandbox.window.MilpaLive;
  assert.equal(first.__loaded, true);

  p.load(LOCAL);

  assert.equal(p.warnings.length, 1);
  assert.match(p.warnings[0], /\[milpa-live\] runtime loaded twice; ignoring the second copy/);
  assert.equal(p.sandbox.window.MilpaLive, first, 'the same registry object');
  assert.equal((p.listeners['alpine:init'] || []).length, 1, 'one alpine:init listener, not two');
});

test('built-ins bind first, queued plugin factories follow in registration order, and after start a factory binds at once', () => {
  const p = page();
  p.load(LOCAL);
  const live = p.sandbox.window.MilpaLive;
  const a = () => 'a';
  const b = () => 'b';

  live.register('pluginA', a);
  live.register('pluginB', b);
  assert.equal(live.registered('pluginA'), true);
  assert.equal(live.registered('nope'), false);

  const calls = p.startAlpine();
  assert.deepEqual(calls.map(([name]) => name), ['milpaField', 'milpaCheckbox', 'milpaDataTable', 'milpaShellNav', 'pluginA', 'pluginB']);
  assert.equal(calls[4][1](), 'a');
  assert.equal(calls[5][1](), 'b');

  live.register('pluginC', () => 'c');
  assert.equal(calls.length, 7, 'after start, register() hands the factory to Alpine immediately');
  assert.equal(calls[6][0], 'pluginC');
  assert.equal(calls[6][1](), 'c');
});

test('registering a name that is already bound throws, naming it — built-ins included', () => {
  const p = page();
  p.load(LOCAL);
  const live = p.sandbox.window.MilpaLive;

  throwsMatching(() => live.register('milpaField', () => ({})), /"milpaField" is already registered/);
  live.register('pluginA', () => ({}));
  throwsMatching(() => live.register('pluginA', () => ({})), /"pluginA" is already registered/);
  throwsMatching(() => live.register('', () => ({})), /needs a factory name/);
  throwsMatching(() => live.register('pluginX', 'not a function'), /needs a factory function/);

  const calls = p.startAlpine();
  assert.deepEqual(calls.map(([name]) => name), ['milpaField', 'milpaCheckbox', 'milpaDataTable', 'milpaShellNav', 'pluginA'], 'nothing was overridden, nothing was double-bound');
});

test('the remote runtime replaces milpaDataTable through the explicit replace path and registers its other factories', () => {
  const p = page();
  p.load(LOCAL);
  p.load(REMOTE);
  const live = p.sandbox.window.MilpaLive;
  assert.equal(live.__loaded, true, 'the remote merged into the local registry instead of replacing it');
  assert.equal(typeof live.send, 'function');
  assert.equal(typeof live.register, 'function');

  const calls = p.startAlpine();
  assert.deepEqual(
    calls.map(([name]) => name),
    ['milpaField', 'milpaCheckbox', 'milpaDataTable', 'milpaShellNav', 'milpaAutocomplete', 'milpaFieldRemote', 'milpaCheckboxRemote', 'milpaComponent'],
    'the replaced name keeps its slot; new names queue after the built-ins',
  );
  const tables = calls.filter(([name]) => name === 'milpaDataTable');
  assert.equal(tables.length, 1, 'bound once — the replacement, not both');
  const table = tables[0][1]({ componentId: 't' });
  assert.equal(typeof table.act, 'function', 'the over-the-wire variant (it has act())');
});

test('the second copy of the remote runtime is refused with a warning; the replacement happened once', () => {
  const p = page();
  p.load(LOCAL);
  p.load(REMOTE);
  const live = p.sandbox.window.MilpaLive;
  assert.equal(live.__remoteLoaded, true);

  p.load(REMOTE); // a guest shipping its own copy at another URL — must not throw on milpaAutocomplete

  assert.equal(p.warnings.length, 1);
  assert.match(p.warnings[0], /\[milpa-live-remote\] runtime loaded twice; ignoring the second copy/);
  assert.equal(p.sandbox.window.MilpaLive, live, 'the same registry object');
  const calls = p.startAlpine();
  assert.deepEqual(
    calls.map(([name]) => name),
    ['milpaField', 'milpaCheckbox', 'milpaDataTable', 'milpaShellNav', 'milpaAutocomplete', 'milpaFieldRemote', 'milpaCheckboxRemote', 'milpaComponent'],
    'each factory bound once',
  );
});

test('Alpine already on the page: the runtime warns, binds at once, and registered() never lies', () => {
  const p = page();
  const calls = p.presetAlpine();

  p.load(LOCAL);
  const live = p.sandbox.window.MilpaLive;

  assert.equal(p.warnings.length, 1);
  assert.match(p.warnings[0], /\[milpa-live\] Alpine loaded before the runtime/);
  assert.deepEqual(calls.map(([name]) => name), ['milpaField', 'milpaCheckbox', 'milpaDataTable', 'milpaShellNav'], 'the built-ins reached Alpine');
  assert.equal((p.listeners['alpine:init'] || []).length, 0, 'no listener waiting for an alpine:init that will never fire');
  assert.notEqual(p.sandbox.Alpine.store('milpa'), undefined, 'the signals store was seeded');

  live.register('late', () => 'late');
  assert.equal(live.registered('late'), true);
  assert.deepEqual([calls[4][0], calls[4][1]()], ['late', 'late'], 'handed to Alpine at once, not queued');
});

test('the remote runtime without the local one fails loudly', () => {
  const p = page();
  throwsMatching(() => p.load(REMOTE), /the local runtime \(milpa-live\.js\) must load first/);
  assert.equal(p.sandbox.window.MilpaLive, undefined);
});

test('a returned csrfToken is stored into the boot, and the request carries the boot session id — never a cookie', async () => {
  const boot = { textContent: JSON.stringify({ endpoint: '/live', sessionId: 'live-abc', csrfToken: 'old-token' }) };
  const p = page({ 'milpa-live-boot': boot });
  p.load(LOCAL);
  p.load(REMOTE);
  const live = p.sandbox.window.MilpaLive;

  const sent = [];
  live.transport = (b, body) => { sent.push(body); return { status: 200, data: { ok: true, csrfToken: 'fresh-token' } }; };
  const root = { querySelector: () => ({ textContent: '<milpa-state security="signed"/>' }) };

  const result = await live.send(live.bootData(), root, 'c-1', 'go', { x: 1 });

  assert.equal(result.status, 200);
  assert.equal(sent.length, 1);
  assert.equal(sent[0].sessionId, 'live-abc', 'the session id comes from the boot payload');
  assert.equal(sent[0].csrfToken, 'old-token');
  assert.equal(sent[0].state, '<milpa-state security="signed"/>');
  assert.equal(JSON.parse(boot.textContent).csrfToken, 'fresh-token', 'the boot now carries the refreshed token');
  assert.equal(live.bootData().sessionId, 'live-abc', 'the session id is untouched');

  // A response without a token leaves the boot alone.
  live.transport = () => ({ status: 200, data: { ok: true } });
  await live.send(live.bootData(), root, 'c-1', 'go', {});
  assert.equal(JSON.parse(boot.textContent).csrfToken, 'fresh-token');
});

function applicationComponent() {
  const boot = { textContent: JSON.stringify({ endpoint: '/live', sessionId: 'page', csrfToken: 'csrf' }) };
  const p = page({ 'milpa-live-boot': boot });
  p.load(LOCAL);
  p.load(REMOTE);
  const factory = p.startAlpine().find(([name]) => name === 'milpaComponent')[1];
  const component = factory({ componentId: 'task' });
  const envelope = { textContent: '<signed initial/>' };
  const root = { querySelector: () => envelope, contains: () => false, outerHTML: '<task open/>' };
  component.$root = root;
  return { p, component, root, envelope, boot };
}

function tabList(orientation) {
  const { component } = applicationComponent();
  let focused;
  const tabs = ['first', 'locked', 'second', 'last'].map((id, index) => ({
    id,
    disabled: id === 'locked',
    tabIndex: index === 0 ? 0 : -1,
    getAttribute: name => name === 'aria-selected' ? String(index === 0) : null,
    focus() {
      focused = this;
      component.syncTabStop({ type: 'focusin', currentTarget: list, target: this });
    },
  }));
  const list = {
    getAttribute: name => name === 'aria-orientation' ? orientation : null,
    querySelectorAll: selector => selector === '[role="tab"]' ? tabs : [],
    contains: target => tabs.includes(target),
  };
  focused = tabs[0];
  return {
    tabs,
    press(key, expected, handled = true, modifiers = {}) {
      let prevented = false;
      component.moveTabFocus({ key, ...modifiers, target: focused, currentTarget: list, preventDefault() { prevented = true; } });
      assert.equal(prevented, handled, key);
      assert.equal(focused.id, expected, key);
      assert.deepEqual(tabs.filter(tab => tab.tabIndex === 0).map(tab => tab.id), [expected]);
      assert.equal(tabs[0].getAttribute('aria-selected'), 'true', 'navigation does not activate');
      assert.equal(component.busy, false, 'navigation sends no action');
    },
    leave() {
      component.syncTabStop({ type: 'focusout', currentTarget: list, relatedTarget: null });
      assert.deepEqual(tabs.map(tab => tab.tabIndex), [0, -1, -1, -1]);
    },
  };
}

test('horizontal tab focus wraps, skips disabled buttons and leaves activation to Enter and Space', () => {
  const { press, leave } = tabList(null);
  press('ArrowRight', 'second');
  press('ArrowLeft', 'first');
  press('ArrowLeft', 'last');
  press('ArrowRight', 'first');
  press('End', 'last');
  press('Home', 'first');
  press('ArrowDown', 'first', false);
  press('ArrowRight', 'first', false, { altKey: true });
  press('Enter', 'first', false);
  press(' ', 'first', false);
  press('ArrowRight', 'second');
  leave();
});

test('vertical tabs use up and down and skip disabled endpoints for Home and End', () => {
  const { tabs, press } = tabList('vertical');
  press('ArrowRight', 'first', false);
  press('ArrowDown', 'second');
  press('ArrowUp', 'first');
  press('ArrowUp', 'last');
  press('ArrowDown', 'first');
  tabs[3].disabled = true;
  press('End', 'second');
  tabs[0].disabled = true;
  press('Home', 'second');
  tabs[0].disabled = false;
  press('Home', 'first');
  tabs[2].disabled = true;
  press('ArrowUp', 'first');
});

test('an application component sends its declared action and applies the server HTML without another client', async () => {
  const { p, component, root, boot } = applicationComponent();
  const sent = [];
  p.sandbox.MilpaLive.transport = (b, body) => {
    sent.push(body);
    return { status: 200, data: { html: '<task complete/>', state: '<signed next/>', csrfToken: 'fresh' } };
  };
  await component.act('toggle', { id: 'one' });
  assert.equal(sent.length, 1);
  assert.equal(sent[0].action, 'toggle');
  assert.equal(sent[0].payload.id, 'one');
  assert.equal(sent[0].state, '<signed initial/>');
  assert.equal(root.outerHTML, '<task complete/>');
  assert.equal(JSON.parse(boot.textContent).csrfToken, 'fresh');
  assert.equal(component.busy, false);
  assert.equal(component.error, null);
});

test('a generic action refuses double submission while its signed envelope is in flight', async () => {
  const { p, component } = applicationComponent();
  let finish;
  let calls = 0;
  p.sandbox.MilpaLive.transport = () => { calls++; return new Promise(resolve => { finish = resolve; }); };
  const pending = component.act('toggle', {});
  await component.act('toggle', {});
  assert.equal(calls, 1);
  assert.equal(component.busy, true);
  finish({ status: 200, data: { html: '<task complete/>' } });
  await pending;
  assert.equal(component.busy, false);
});

test('refused and failed generic actions preserve the UI and report their error', async () => {
  const { p, component, root } = applicationComponent();
  p.sandbox.MilpaLive.transport = () => ({ status: 403, data: { message: 'Scope refused' } });
  await component.act('toggle', {});
  assert.equal(component.error, 'Scope refused');
  assert.equal(root.outerHTML, '<task open/>');
  p.sandbox.MilpaLive.transport = () => Promise.reject(new Error('Offline'));
  await component.act('toggle', {});
  assert.equal(component.error, 'Offline');
  assert.equal(component.busy, false);
});

test('an earlier request cannot renew state or the boot after a retry', async () => {
  const { p, component, envelope, boot } = applicationComponent();
  const pending = [];
  p.sandbox.MilpaLive.transport = () => new Promise(resolve => pending.push(resolve));
  const earlier = component.act('toggle', {});
  component.busy = false;
  const retry = component.act('toggle', {});
  pending[0]({ status: 200, data: { state: 'stale', csrfToken: 'stale' } });
  await earlier;
  assert.equal(component.busy, true);
  assert.equal(envelope.textContent, '<signed initial/>');
  assert.equal(JSON.parse(boot.textContent).csrfToken, 'csrf');
  pending[1]({ status: 200, data: { state: 'next', csrfToken: 'next' } });
  await retry;
  assert.equal(component.busy, false);
  assert.equal(envelope.textContent, 'next');
  assert.equal(JSON.parse(boot.textContent).csrfToken, 'next');
});

test('a throwing bridge releases the pending action for a retry', async () => {
  const { p, component } = applicationComponent();
  p.sandbox.MilpaLive.transport = () => { throw new Error('Offline'); };
  await component.act('save', {});
  assert.equal(component.error, 'Offline');
  assert.equal(component.busy, false);
});

test('a successful generic action without replacement HTML still renews its signed envelope', async () => {
  const { p, component, envelope } = applicationComponent();
  p.sandbox.MilpaLive.transport = () => ({ status: 200, data: { state: '<signed next/>' } });
  await component.act('toggle', {});
  assert.equal(envelope.textContent, '<signed next/>');
});


test('storage none keeps edits ephemeral and remounts the server value without touching browser stores', async () => {
  const p = page();
  let reads = 0, writes = 0, removals = 0;
  p.sandbox.localStorage = {
    getItem() { reads++; return JSON.stringify({ value: 'obsolete draft', checked: true }); },
    setItem() { writes++; },
    removeItem() { removals++; },
  };
  p.load(LOCAL);
  const factories = Object.fromEntries(p.startAlpine());
  for (const [factory, key, value, edit] of [['milpaField', 'value', 'server title', 'local edit'], ['milpaCheckbox', 'checked', false, true]]) {
    const options = { componentId: 'form', storage: 'none', initialState: { [key]: value } };
    const field = factories[factory](options);
    await field.init();
    assert.equal(field[key], value);
    await field.change(edit);
    await field.blur();
    assert.equal(field[key], edit, 'typing still changes local UI state');
    const remount = factories[factory](options);
    await remount.init();
    assert.equal(remount[key], value, 'the server wins on remount');
    await field.reset(value);
    assert.equal(field[key], value);
  }
  assert.deepEqual([reads, writes, removals], [0, 0, 0]);
  const remembered = factories.milpaField({ componentId: 'form' });
  await remembered.init();
  assert.equal(remembered.value, 'obsolete draft', 'positive control: default local memory remains active');
  await remembered.change('remember me');
  await remembered.reset();
  assert.deepEqual([reads, writes, removals], [1, 1, 1]);
});

test('Wave B remote factories: dataTable sortMark and storage none, autocomplete init/error, checkbox remote', async () => {
  const boot = { textContent: JSON.stringify({ endpoint: '/live', sessionId: 's', csrfToken: 't' }) };
  const p = page({ 'milpa-live-boot': boot });
  let reads = 0, writes = 0;
  p.sandbox.localStorage = { getItem() { reads++; return null; }, setItem() { writes++; } };
  p.load(LOCAL);
  p.load(REMOTE);
  const factories = Object.fromEntries(p.startAlpine());

  const dt = factories.milpaDataTable({
    componentId: 'tbl',
    persistKey: 'tbl-key',
    storage: 'none',
    initialState: { sortBy: 'name', sortDirection: 'desc' },
  });
  dt.init();
  dt.remember();
  assert.equal(dt.sortMark('name'), '↓');
  assert.equal(dt.sortMark('other'), '');
  assert.deepEqual([reads, writes], [0, 0], 'storage: none skips browser storage in remote dataTable');

  const ac = factories.milpaAutocomplete({
    componentId: 'ac',
    initialState: { error: 'Required' },
  });
  assert.equal(typeof ac.init, 'function');
  assert.equal(ac.error, 'Required');

  const sent = [];
  p.sandbox.MilpaLive.transport = (b, body) => {
    sent.push(body);
    return { status: 200, data: { state: '<signed next/>', data: { checked: true, error: null }, effects: [] } };
  };
  const cb = factories.milpaCheckboxRemote({ componentId: 'chk', initialState: { checked: false } });
  const env = { textContent: '<signed init/>' };
  cb.$root = { querySelector: () => env, contains: () => false };
  await cb.toggle(true);
  assert.equal(sent.length, 1);
  assert.equal(sent[0].action, 'change');
  assert.equal(sent[0].payload.checked, true);
  assert.equal(cb.checked, true);
  assert.equal(env.textContent, '<signed next/>');
});

// Minimal DOM tree helper for testing non-destructive keyed DOM morphing in Node without external deps.
function makeEl(tag, attrs = {}, children = []) {
  const attrMap = new Map(Object.entries(attrs).map(([k, v]) => [k, String(v)]));
  const el = {
    nodeType: 1,
    tagName: tag.toUpperCase(),
    parentNode: null,
    childNodes: [],
    value: attrs.value ?? '',
    open: Object.prototype.hasOwnProperty.call(attrs, 'open'),
    get attributes() {
      return Array.from(attrMap.entries()).map(([name, value]) => ({ name, value }));
    },
    get firstChild() { return this.childNodes[0] || null; },
    get nextSibling() {
      if (!this.parentNode) { return null; }
      const idx = this.parentNode.childNodes.indexOf(this);
      return idx >= 0 ? (this.parentNode.childNodes[idx + 1] || null) : null;
    },
    get textContent() {
      return this.childNodes.map((c) => (c.nodeType === 3 ? c.nodeValue : c.textContent)).join('');
    },
    set textContent(v) {
      this.childNodes = [makeText(String(v))];
      this.childNodes[0].parentNode = this;
    },
    getAttribute(name) { return attrMap.has(name) ? attrMap.get(name) : null; },
    hasAttribute(name) { return attrMap.has(name); },
    setAttribute(name, val) { attrMap.set(name, String(val)); if (name === 'open') { this.open = true; } },
    removeAttribute(name) { attrMap.delete(name); if (name === 'open') { this.open = false; } },
    insertBefore(child, ref) {
      if (child.parentNode) { child.parentNode.removeChild(child); }
      child.parentNode = this;
      const idx = ref ? this.childNodes.indexOf(ref) : -1;
      if (idx === -1) { this.childNodes.push(child); } else { this.childNodes.splice(idx, 0, child); }
      return child;
    },
    removeChild(child) {
      const idx = this.childNodes.indexOf(child);
      if (idx >= 0) { this.childNodes.splice(idx, 1); child.parentNode = null; }
      return child;
    },
    replaceChild(next, prev) {
      const idx = this.childNodes.indexOf(prev);
      if (idx >= 0) { next.parentNode = this; prev.parentNode = null; this.childNodes[idx] = next; }
      return prev;
    },
    cloneNode() {
      return makeEl(this.tagName, Object.fromEntries(attrMap), this.childNodes.map((c) => c.cloneNode(true)));
    },
  };
  for (const child of children) {
    el.insertBefore(child, null);
  }
  return el;
}

function makeText(text) {
  return {
    nodeType: 3,
    nodeValue: String(text),
    parentNode: null,
    get nextSibling() {
      if (!this.parentNode) { return null; }
      const idx = this.parentNode.childNodes.indexOf(this);
      return idx >= 0 ? (this.parentNode.childNodes[idx + 1] || null) : null;
    },
    cloneNode() { return makeText(this.nodeValue); },
  };
}

test('non-destructive DOM morphing preserves focused inputs, uncontrolled open <details>, and keyed element identity', () => {
  const p = page();
  p.load(LOCAL);
  p.load(REMOTE);

  const focusedInput = makeEl('input', { id: 'search', value: 'user typing...' });
  const uncontrolledDetails = makeEl('details', { id: 'notes', open: '' }, [makeEl('summary', {}, [makeText('Notes')])]);
  const controlledDetails = makeEl('details', { id: 'server-disc', 'data-milpa-controlled': 'true' }, [makeEl('summary', {}, [makeText('Server')])]);
  const cardA = makeEl('div', { 'data-milpa-key': 'a' }, [makeText('Card A')]);
  const cardB = makeEl('div', { 'data-milpa-key': 'b' }, [makeText('Card B')]);
  const existing = makeEl('section', { 'data-state': 'v1' }, [focusedInput, uncontrolledDetails, controlledDetails, cardA, cardB]);

  // Mark search input as activeElement.
  p.sandbox.document.activeElement = focusedInput;

  const incoming = makeEl('section', { 'data-state': 'v2' }, [
    makeEl('input', { id: 'search', value: 'stale-server-value', placeholder: 'Filter' }),
    makeEl('details', { id: 'notes' }, [makeEl('summary', {}, [makeText('Notes updated')])]),
    makeEl('details', { id: 'server-disc', 'data-milpa-controlled': 'true', open: 'open' }, [makeEl('summary', {}, [makeText('Server')])]),
    makeEl('div', { 'data-milpa-key': 'b' }, [makeText('Card B updated')]),
    makeEl('div', { 'data-milpa-key': 'a' }, [makeText('Card A')]),
  ]);

  p.sandbox.window.MilpaLive.morph(existing, incoming);

  assert.equal(existing.getAttribute('data-state'), 'v2');
  assert.equal(existing.childNodes[0], focusedInput, 'focused input keeps exact DOM node identity');
  assert.equal(focusedInput.value, 'user typing...', 'focused input value is not clobbered while typing');
  assert.equal(focusedInput.getAttribute('placeholder'), 'Filter', 'non-value attributes still sync');
  assert.equal(uncontrolledDetails.hasAttribute('open'), true, 'uncontrolled <details open> stays open');
  assert.equal(controlledDetails.hasAttribute('open'), true, 'server-controlled <details> follows server open attribute');
  assert.equal(controlledDetails.open, true);
  assert.equal(existing.childNodes[3], cardB, 'keyed element B moved without destroying its DOM node');
  assert.equal(existing.childNodes[4], cardA, 'keyed element A kept its DOM node');
  assert.equal(cardB.textContent, 'Card B updated');
});

test('a child whose declared configuration changed is mounted again; one that did not is left alone', () => {
  const p = page();
  p.load(LOCAL);
  p.load(REMOTE);
  const child = (id, config) => {
    const el = makeEl('div', { id, 'x-data': 'milpaField', 'data-milpa-config': config });
    const write = el.setAttribute;
    el.written = [];
    el.setAttribute = function (name, value) { this.written.push([name, value]); write.call(this, name, value); };
    return el;
  };
  const changed = child('a', '{"value":"old"}');
  const same = child('b', '{"value":"kept"}');
  const existing = makeEl('section', {}, [changed, same]);

  p.sandbox.window.MilpaLive.morph(existing, makeEl('section', {}, [child('a', '{"value":"new"}'), child('b', '{"value":"kept"}')]));

  assert.deepEqual(changed.written, [['data-milpa-config', '{"value":"new"}'], ['x-data', 'milpaField']],
    'Alpine re-reads a scope when x-data is written, and the new configuration is already there');
  assert.deepEqual(same.written, []);
});

test('a component root whose declared configuration changed is replaced, not patched', async () => {
  const { p, component, root } = applicationComponent();
  const attributes = (config) => ({ 'x-data': 'milpaDataTable', 'data-milpa-config': config, 'data-milpa-component-id': 'task' });
  const outcome = async (config) => {
    const mounted = Object.assign(makeEl('div', attributes('{"page":1}')), { contains: () => false, querySelector: root.querySelector });
    const incoming = makeEl('div', attributes(config));
    const writes = [];
    Object.defineProperty(mounted, 'outerHTML', { set(html) { writes.push(html); }, get: () => '' });
    p.sandbox.document.createElement = () => ({ content: { firstElementChild: incoming, querySelector: (s) => (s.startsWith('script') ? null : incoming) } });
    p.sandbox.document.querySelector = (s) => (s.includes('data-milpa-component-id') ? mounted : null);
    p.sandbox.window.MilpaLive.transport = () => ({ status: 200, data: { html: '<div next/>', effects: [] } });
    await component.act('sort', {});
    return writes;
  };
  assert.deepEqual(await outcome('{"page":2}'), ['<div next/>'], 'Alpine mounts the new state');
  assert.deepEqual(await outcome('{"page":1}'), [], 'the same configuration is morphed in place');
});
