
/**
 * Run with Playwright and Chromium available: node --test tests/browser/live-confirmation.test.mjs
 * Real deferred runtimes, Alpine, native forms and editing, with inline code blocked by the policy of
 * greenhouse decisions/0675: a violation prints an error, and any console line fails the test it is in. The
 * vendored Alpine is the standard build, so the policy still lets it evaluate.
 * Only the signed wire is simulated.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency · Apache-2.0
 */
import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';

const { chromium } = createRequire(import.meta.url)('playwright');
const POLICY = "default-src 'self'; script-src 'self' 'unsafe-eval'; style-src 'self'; object-src 'none'; base-uri 'self'";
let browser;
before(async () => {
  browser = await chromium.launch({ executablePath: process.env.CHROMIUM_BIN });
});
after(async () => { await browser?.close(); });

function board(tag, attribute = 'value=""') {
  const field = tag === 'textarea' ? '<textarea id="entry" name="title"'
    : `<input id="entry" name="title" ${attribute}`;
  return `<main data-milpa-component-id="list" x-data="milpaComponent">
    <form id="create" @submit.prevent="dispatchAction" data-milpa-action="save">
      <label data-milpa-component-id="new" x-data="milpaField" data-milpa-config='{"storage":"none"}'>
        ${field} x-model="valueModel" @input="changeFromEvent" @blur="blur">${tag === 'textarea' ? '</textarea>' : ''}
      </label>
      <button type="submit">Save</button>
    </form>
    <form id="edit" @submit.prevent="dispatchAction" data-milpa-action="edit">
      <input id="other" name="title" value="">
    </form>
    <output id="count">0</output>
  </main>`;
}

async function open(t, tag = 'input') {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 }, hasTouch: true });
  t.after(() => page.close());
  const faults = [];
  page.on('pageerror', () => faults.push('page error'));
  page.on('console', event => faults.push(event.type()));
  const scripts = ['milpa-live.js', 'milpa-live-remote.js', 'vendor/alpine.min.js'];
  await page.route('**/*', route => {
    const file = new URL(route.request().url()).pathname.slice(1);
    if (scripts.includes(file)) {
      return route.fulfill({ path: fileURLToPath(new URL('../../resources/' + file, import.meta.url)) });
    }
    if (file !== '') return route.fulfill({ status: 204 });
    return route.fulfill({ contentType: 'text/html', headers: { 'Content-Security-Policy': POLICY }, body: `<!doctype html>
      <script id="milpa-live-boot" type="application/json">{"endpoint":"/live"}</script>
      ${scripts.map(file => `<script defer src="/${file}"></script>`).join('')}
      ${board(tag)}<script data-milpa-state="list" type="application/milpa+xhtml">initial</script>` });
  });
  await page.goto('http://live.test/');
  await page.evaluate(() => {
    window.root = document.querySelector('main');
    window.field = document.querySelector('#entry');
    window.pending = [];
    window.live = Alpine.$data(root);
    MilpaLive.transport = () => new Promise((resolve, reject) => pending.push({ resolve, reject }));
  });
  t.after(() => assert.deepEqual(faults, []));
  const field = page.locator('#entry');
  const submit = () => field.evaluate(el => el.form.requestSubmit());
  const reply = async (data = {}, status = 200, index = 0) => {
    await page.evaluate(({ status, index, data }) => {
      if (status) pending[index].resolve({ status, data });
      else pending[index].reject(new Error('offline'));
    }, { status, index, data: { html: board(tag), componentId: 'list', errors: [], ...data } });
    await page.evaluate(() => Alpine.nextTick());
  };
  const check = async expected => assert.ok(await page.evaluate(expected =>
    field === document.querySelector('#entry') && field.value === expected
    && Alpine.$data(field).value === expected, expected), 'DOM and Alpine agree');
  await field.fill('draft');
  return { page, field, submit, reply, check };
}

for (const method of ['click', 'Enter', 'requestSubmit', 'tap', 'textarea']) {
  test(`${method} clears the confirmed control and its local model`, async t => {
    const { page, field, submit, reply, check } = await open(t, method);
    if (method === 'Enter') await field.press('Enter');
    else if (method === 'click' || method === 'tap') await page.locator('button')[method]();
    else await submit();
    await reply();
    await check('');
    assert.ok(await page.evaluate(() => !Alpine.$data(field).dirty && !live.busy));
    if (!['click', 'tap'].includes(method)) assert.ok(await page.evaluate(() => document.activeElement === field));
  });
}

for (const tag of ['input', 'textarea']) {
  for (const edit of ['selected', 'blurred', 'same again', 'composing', 'committed', 'already composing']) {
    test(`${tag} protects a draft, ${edit}`, async t => {
      const { page, field, submit, reply, check } = await open(t, tag);
      const ime = type => field.evaluate((el, type) => el.dispatchEvent(new CompositionEvent(type, { bubbles: true })), type);
      if (edit === 'already composing') await ime('compositionstart');
      await submit();
      if (edit === 'composing' || edit === 'committed') await ime('compositionstart');
      if (edit === 'committed') await ime('compositionend');
      if (edit === 'same again') { await field.fill(''); await field.fill('draft'); }
      const newer = edit === 'selected' || edit === 'blurred';
      if (newer) await field.fill('next');
      if (edit === 'selected') await field.evaluate(el => el.setSelectionRange(1, 3, 'backward'));
      else await field.blur();
      await reply();
      await check(newer ? 'next' : 'draft');
      if (edit === 'selected') assert.ok(await page.evaluate(() => document.activeElement === field
        && field.selectionStart === 1 && field.selectionEnd === 3 && field.selectionDirection === 'backward'));
    });
  }
}

test('a second native submit is coalesced while busy', async t => {
  const { page, submit, reply, check } = await open(t);
  await submit();
  await submit();
  assert.equal(await page.evaluate(() => pending.length), 1);
  await reply();
  await check('');
});

for (const status of [0, 200, 409, 422]) {
  test(`reject ${status}, preserve through blur, then confirm a retry`, async t => {
    const { field, submit, reply, check } = await open(t);
    await submit();
    await field.blur();
    await reply({ errors: { title: 'invalid' } }, status);
    await check('draft');
    await field.focus();
    await submit();
    await reply({}, 200, 1);
    await check('');
  });
}

test('only an explicit reset of this submitted field can clear it', async t => {
  const { page, field, submit, reply, check } = await open(t);
  await submit();
  await reply({ html: board('input', '') });
  await check('draft');
  await page.locator('#other').fill('draft');
  await field.focus();
  await page.locator('#edit').evaluate(el => el.requestSubmit());
  await reply({ action: 'edit' }, 200, 1);
  await check('draft');
  assert.ok(await page.evaluate(() => document.querySelector('#other').value === ''));
});

test('a newer dispatch owns the render, signed state and token', async t => {
  const { page, field, submit, reply, check } = await open(t);
  await submit();
  await field.fill('next');
  // A host can unlock a retry before the old transport has settled.
  await page.evaluate(() => { live.busy = false; });
  await submit();
  await reply({ csrfToken: 'current', html: board('input').replace('>0<', '>2<') }, 200, 1);
  await field.fill('later');
  await field.blur();
  await reply({ csrfToken: 'stale', html: board('input').replace('>0<', '>1<')
    + '<script data-milpa-state="list" type="application/milpa+xhtml">stale</script>' });
  await check('later');
  assert.ok(await page.evaluate(() => document.querySelector('#count').textContent === '2'
    && MilpaLive.bootData().csrfToken === 'current'
    && document.querySelector('[data-milpa-state]').textContent === 'initial'));
});

test('a detached instance never writes to its successor with the same id', async t => {
  const { page, submit, reply } = await open(t);
  await submit();
  await page.evaluate(() => root.replaceWith(root.cloneNode(true)));
  await reply({ csrfToken: 'stale', html: board('input').replace('>0<', '>1<') });
  assert.ok(await page.evaluate(() => document.querySelector('#count').textContent === '0'
    && !MilpaLive.bootData().csrfToken));
});

test('ordinary morph still protects focus and reconciles on blur', async t => {
  const { page } = await open(t);
  assert.ok(await page.evaluate(() => {
    const incoming = field.cloneNode();
    MilpaLive.morph(field, incoming);
    if (field.value === '') return false;
    field.blur();
    MilpaLive.morph(field, incoming);
    return field.value === '';
  }));
});

test('a new instance of the same field owns its own draft', async t => {
  const { page, submit, reply } = await open(t);
  await submit();
  await page.evaluate(() => field.replaceWith(field.cloneNode()));
  await page.locator('#entry').fill('draft');
  await page.locator('#entry').blur();
  await reply();
  assert.ok(await page.evaluate(() => document.querySelector('#entry').value === 'draft'));
});

test('only the submitting form owns a name shared with a separate draft', async t => {
  const { page, field, submit, reply, check } = await open(t);
  await page.locator('#other').fill('draft');
  await field.focus();
  await submit();
  await reply();
  await check('');
  assert.ok(await page.evaluate(() => document.querySelector('#other').value === 'draft'));
});

test('a programmatic value change with no input event survives blur', async t => {
  const { page, field, submit, reply } = await open(t);
  await submit();
  await field.evaluate(el => { el.value = 'changed'; el.blur(); });
  await reply();
  assert.ok(await page.evaluate(() => field.value === 'changed'));
});

test('a validation render can rebind the field with a new initial value', async t => {
  const { field, submit, reply, check } = await open(t);
  await submit();
  await field.fill('next');
  await field.blur();
  await reply({ errors: { title: 'conflict' },
    html: board('input', 'value="draft"').replace('"storage":"none"', '"value":"draft","storage":"none"') });
  await check('next');
});

test('an edit survives a change of layout inside the same component', async t => {
  const { page, field, submit, reply } = await open(t);
  await submit();
  await field.fill('next');
  await field.blur();
  await reply({ html: board('input').replace('<label ', '<section><label ').replace('</label>', '</label></section>') });
  assert.ok(await page.evaluate(() => document.querySelector('#entry').value === 'next'));
});

test('a mismatched response cannot acknowledge this action', async t => {
  const { field, submit, reply, check } = await open(t);
  await submit();
  await field.blur();
  await reply({ action: 'unrelated' });
  await check('draft');
  await submit();
  await reply({ componentId: 'another' }, 200, 1);
  await check('draft');
});

test('an unrelated request keeps the ordinary reconciliation policy', async t => {
  const { page, field, reply } = await open(t);
  await field.blur();
  await page.evaluate(() => { live.act('refresh', {}); });
  await reply({ action: 'refresh' });
  assert.ok(await page.evaluate(() => field.value === ''));
});

test('a requested remount can move a draft only to the same owner', async t => {
  const { page, field, submit, reply } = await open(t);
  await submit();
  await field.fill('next');
  await field.blur();
  await reply({ html: board('input').replace('<main ', '<article ').replace('</main>', '</article>') });
  assert.ok(await page.evaluate(() => document.querySelector('#entry').value === 'next'));
});

test('a new field owner never inherits another draft', async t => {
  const { page, field, submit, reply } = await open(t);
  await submit();
  await field.fill('next');
  await field.blur();
  await reply({ html: board('input').replace('id="new"', 'id="separate"') });
  assert.ok(await page.evaluate(() => document.querySelector('#entry').value === ''));
});

test('a direct action needs one unambiguous matching value', async t => {
  const { page, reply, check } = await open(t);
  await page.evaluate(() => { live.act('save', { title: field.value }); });
  await reply();
  await check('draft');
  await page.evaluate(() => { document.querySelector('#edit').remove(); live.act('save', { title: field.value }); });
  await reply({}, 200, 1);
  await check('');
});

test('Chromium keeps a live IME composition through confirmation', async t => {
  const { page, field, submit, reply } = await open(t);
  const session = await page.context().newCDPSession(page);
  await field.fill('');
  await session.send('Input.imeSetComposition', { text: 'に', selectionStart: 1, selectionEnd: 1 });
  await submit();
  await reply();
  assert.ok(await page.evaluate(() => document.activeElement === field && field.value === 'に'));
  await session.send('Input.insertText', { text: '二' });
  assert.ok(await page.evaluate(() => field.value === '二'));
});
