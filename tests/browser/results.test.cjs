const { before, after, test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const os = require('node:os');
const path = require('node:path');
const { randomBytes } = require('node:crypto');
const { spawn } = require('node:child_process');
const { once } = require('node:events');
const { chromium } = require('playwright-core');
const { checkDirectorGuide } = require('./documentation.cjs');

const root = path.resolve(__dirname, '../..');
const port = Number(process.env.IOF_TEST_PORT || 9495);
const base = 'http://127.0.0.1:' + port;
const pages = new Map();
let browser, server, temp;
const password = randomBytes(24).toString('hex');

before(async () => {
  temp = await fs.mkdtemp(path.join(os.tmpdir(), 'iof-browser-'));
  const blueprint = path.join(temp, 'blueprint.json');
  // The default CI theme comes with WordPress. A local parent/child pair can
  // be mounted to run the same reader tasks with a site's own styles.
  const themes = process.env.IOF_TEST_THEMES;
  const theme = process.env.IOF_TEST_THEME;
  const mounts = [];
  if (themes && theme) {
    for (const entry of await fs.readdir(themes, { withFileTypes: true })) {
      if (entry.isDirectory()) mounts.push('--mount=' + path.join(themes, entry.name) + ':/wordpress/wp-content/themes/' + entry.name);
    }
  }
  await fs.writeFile(blueprint, JSON.stringify({ steps: [
    // Keep background updates from putting the disposable site into maintenance mode during browser tests.
    { step: 'defineWpConfigConsts', consts: { AUTOMATIC_UPDATER_DISABLED: true } },
    ...(themes && theme ? [{ step: 'activateTheme', themeFolderName: theme }] : []),
    { step: 'activatePlugin', pluginPath: 'iofxmlresults/iofxmlresults.php' },
    { step: 'runPHP', code: "<?php define('IOF_BROWSER_FIXTURES', true); require '/wordpress/wp-content/plugins/iofxmlresults/tests/browser/seed.php'; wp_set_password('" + password + "', 1);" }
  ] }));
  const pkg = require.resolve('@wp-playground/cli/package.json');
  server = spawn(process.execPath, [path.join(path.dirname(pkg), 'wp-playground.js'), 'server',
    '--port=' + port, '--wp=7.1.5', '--php=8.4', '--workers=6',
    ...mounts, '--mount=' + root + ':/wordpress/wp-content/plugins/iofxmlresults', '--blueprint=' + blueprint],
    { stdio: ['ignore', 'inherit', 'inherit'] });
  const ready = Date.now() + 180000;
  // The shared-course page is seeded last, after the publication and CourseData attachments.
  while (!pages.has('shared-course-diagram')) {
    if (server.exitCode !== null || Date.now() > ready) throw new Error('WordPress fixtures did not start');
    try {
      const response = await fetch(base + '/?rest_route=/wp/v2/pages&per_page=100&_fields=id,slug');
      if (response.ok) for (const item of await response.json()) pages.set(item.slug, item.id);
    } catch (error) { if (error.name !== 'TypeError') throw error; }
    if (!pages.has('shared-course-diagram')) await new Promise(resolve => setTimeout(resolve, 500));
  }
  browser = await chromium.launch({ executablePath: process.env.CHROME_BIN });
});

after(async () => {
  if (browser) await browser.close();
  if (server && server.exitCode === null) {
    const stopped = once(server, 'exit');
    server.kill();
    await stopped;
  }
  if (temp) await fs.rm(temp, { recursive: true, force: true });
});

async function visit(t, slug, options = {}) {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ...options });
  t.after(() => context.close());
  const page = await context.newPage();
  page.setDefaultTimeout(4500);
  await page.goto(base + '/?page_id=' + pages.get(slug));
  return page;
}
const region = (page, name) => page.getByRole('region', { name, exact: true });
const runner = (scope, name) => scope.getByRole('button', { name, exact: true });
async function detail(scope, name, key = 'Enter') {
  const button = runner(scope, name);
  if (key === 'tap') await button.tap(); else await button.press(key);
  assert.equal(await button.getAttribute('aria-expanded'), 'true');
  return scope.locator('[id="' + await button.getAttribute('aria-controls') + '"]');
}
async function screenshot(page, name, anchor) {
  if (!process.env.IOF_SCREENSHOTS) return;
  await page.evaluate(() => document.fonts.ready);
  await anchor.evaluate(el => el.scrollIntoView({ block: 'start', behavior: 'instant' }));
  await page.waitForTimeout(500); // Allow Chrome to rasterize newly scrolled tables.
  await fs.mkdir(process.env.IOF_SCREENSHOTS, { recursive: true });
  await page.screenshot({ path: path.join(process.env.IOF_SCREENSHOTS, name + '.png') });
}

test('documentation shortcode serves the practice ZIP, images, anchors and a linked guide', async t => {
  const page = await visit(t, 'director-guide');
  await checkDirectorGuide(page);
});

test('documentation shortcode index, cross-guide links and cached embeds stay on the correct page', async t => {
  const page = await visit(t, 'guide-index');
  const doc = page.locator('.iofxmlresults-doc');
  const index = new URL(page.url());
  await doc.getByRole('link', { name: 'Start the first exercise' }).click();
  await page.waitForURL('**#try-one-file-on-a-draft-post');
  assert.equal(await doc.locator('#try-one-file-on-a-draft-post').count(), 1);
  assert.equal(new URL(page.url()).pathname, index.pathname);
  await page.reload();
  await checkDirectorGuide(page);
  await doc.getByRole('link', { name: 'Developer Reference', exact: true }).first().click();
  await page.waitForSelector('.iofxmlresults-doc #shortcode-reference');
  assert.equal(await doc.locator('h1').innerText(), 'Developer Reference');
  assert.equal(new URL(page.url()).pathname, index.pathname);
  // Only the bundled public guides may be selected by a reader.
  for (const value of ['results-display-plan', '../README', 'unknown']) {
    index.searchParams.set('iof_guide', value);
    await page.goto(index.href);
    assert.equal(await doc.locator('h1').innerText(), 'Publishing orienteering results on WordPress');
  }
});

test('documentation shortcode resolves every linked heading in the index and three guides', async t => {
  const page = await visit(t, 'guide-index');
  const doc = page.locator('.iofxmlresults-doc');
  // Load each destination once, then check the fragments against its rendered IDs.
  const index = new URL(page.url());
  const archive = await doc.locator('a[href$="practice-files.zip"]').evaluate(a => a.href);
  const guides = ['event-director-guide', 'wordpress-administrator-guide', 'developer-reference'];
  const ids = new Map();
  const links = [];
  for (const guide of ['', ...guides]) {
    if (guide) {
      const url = new URL(index);
      url.searchParams.set('iof_guide', guide);
      await page.goto(url.href);
    }
    assert.equal(await doc.locator('h1').count(), 1);
    ids.set(guide, await doc.locator('[id]').evaluateAll(nodes => nodes.map(node => node.id)));
    const hrefs = await doc.locator('a[href]').evaluateAll(nodes => nodes.map(node => node.href));
    for (const href of hrefs) {
      const url = new URL(href);
      if (url.pathname.endsWith('.zip')) {
        assert.equal(href, archive);
        continue;
      }
      if (url.origin !== index.origin) continue;
      assert.equal(url.pathname, index.pathname, href);
      assert.equal(url.searchParams.get('page_id'), index.searchParams.get('page_id'), href);
      links.push(url);
    }
  }
  for (const url of links) {
    const target = ids.get(url.searchParams.get('iof_guide') || '');
    assert.ok(target && (!url.hash || target.includes(url.hash.slice(1))), url.href);
  }
});

test('fixed course, keyboard expansion, control 7, finish and course ideal', async t => {
  const page = await visit(t, 'fixed');
  const view = region(page, 'Test Forest (Nov 2026)');
  const splits = await detail(view, 'Runner Alpha');
  const toSeven = scope => scope.getByRole('row').filter({ has: page.getByRole('cell', { name: '7 (36)', exact: true }) }).first();
  assert.deepEqual((await toSeven(splits).getByRole('cell').allTextContents()).slice(3), ['5:07', '23:59', '2']);
  const beta = await detail(view, 'Runner Beta');
  assert.deepEqual((await toSeven(beta).getByRole('cell').allTextContents()).slice(3), ['4:42', '45:23', '1']);
  assert.ok(await runner(view, 'Runner Beta').evaluate(el => el.matches(':focus-visible') && getComputedStyle(el).outlineStyle !== 'none'));
  await runner(view, 'Runner Beta').press('Space');
  assert.match(await splits.innerText(), /Finish[\s\S]*4:04/);
  const comparison = view.locator('.iofxmlresults-course-splits').first();
  assert.match(await comparison.innerText(), /Runner Beta/);
  assert.match(await comparison.innerText(), /38:30/);
  await comparison.getByRole('button', { name: 'Hide cumulative times' }).click();
  assert.equal(await view.getByRole('button', { name: 'Hide cumulative times' }).count(), 2);
  await runner(view, 'Runner Alpha').press('Space');
  assert.equal(await runner(view, 'Runner Alpha').getAttribute('aria-expanded'), 'false');
  await screenshot(page, 'fixed-desktop', view.locator('.iof-event-header'));
});

test('search, clear, original places, independent embeds and XML downloads', async t => {
  const page = await visit(t, 'both');
  const [fixed, radio] = await page.getByRole('searchbox', { name: 'Filter results' }).all();
  assert.ok(fixed && radio, 'each embed exposes its own results filter');
  const forest = region(page, 'Test Forest (Nov 2026)');
  await fixed.fill('bEtA');
  assert.equal(await runner(forest, 'Runner Alpha').count(), 0);
  assert.match(await runner(forest, 'Runner Beta').locator('xpath=ancestor::tr').innerText(), /\b2\b/);
  assert.equal(await radio.inputValue(), '');
  assert.equal(await runner(page, 'Long Runner 1').count(), 1);
  await fixed.fill('no such runner');
  assert.equal(await forest.getByText('No matching results.').isVisible(), true);
  await forest.getByRole('button', { name: 'Clear filter' }).click();
  assert.equal(await forest.locator('.iof-expand[aria-expanded=false]').count(), 7);
  const links = await page.getByRole('link', { name: 'Download sanitized XML' }).all();
  assert.equal(links.length, 2);
  for (const [i, link] of links.entries()) {
    assert.equal(await link.getAttribute('download'), 'results.xml');
    const payload = await link.getAttribute('href');
    assert.ok(payload.startsWith('data:application/xml;base64,'));
    const xml = Buffer.from(payload.split(',')[1], 'base64').toString();
    assert.match(xml, i ? /Eno 2m practice/ : /Test Forest/);
    assert.doesNotMatch(xml, /ControlCard|SplitTime|PersonId|BirthDate/);
  }
});

test('phone radio routes, class-local places and viewport containment', async t => {
  const page = await visit(t, 'radio', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const view = page.locator('.iofxmlresults-modern');
  const first = await detail(view, 'Long Runner 1', 'tap');
  assert.match(await first.innerText(), /Additional/);
  const leg = first.getByRole('row').filter({ hasText: '224' }).filter({ hasText: '67' });
  assert.match(await leg.innerText(), /2:01[\s\S]*\b1\b/);
  const second = await detail(view, 'Long Runner 2', 'tap');
  assert.match(await second.innerText(), /Finish[\s\S]*0:15/);
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  await screenshot(page, 'radio-phone', runner(view, 'Long Runner 1'));
});

// These exports have one continuous path per runner. Check the plotted vertices
// as well as the labels, so a missing segment cannot pass as a complete route.
async function checkEventRoute(view, name, controls) {
  const pane = await detail(view, name);
  const svg = pane.getByRole('img', { name: 'Course route map for ' + name, exact: true });
  assert.ok(await svg.isVisible(), name);
  const route = await svg.evaluate(el => {
    // Only direct text children mark controls. The north arrow has its own label.
    const markers = Array.from(el.querySelectorAll(':scope > text'));
    const paths = Array.from(el.querySelectorAll('polyline'), line => line.getAttribute('points').split(' '));
    return {
      labels: markers.map(label => label.textContent),
      positions: markers.map(label => {
        const circle = label.previousElementSibling;
        return circle.getAttribute('cx') + ',' + circle.getAttribute('cy');
      }),
      paths
    };
  });
  assert.deepEqual(route.labels, controls, name + ' route');
  assert.equal(route.paths.length, 1, name + ' continuous path');
  assert.deepEqual(route.paths[0].slice(1, -1), route.positions, name + ' visits between Start and Finish');
  return pane;
}

test('Eno 2m keeps the stray punches in splits and out of the Long route', async t => {
  const view = region(await visit(t, 'eno-2m'), 'Eno2m 26-12-05b');
  assert.equal(await view.locator('.iof-runner-route svg').count(), 8);
  assert.deepEqual(await view.locator('[data-label="Foxes scored"]').allTextContents(), ['5', '5', '4', '4', '4', '3', '2', '1']);
  const pane = await checkEventRoute(view, 'Radio Runner 01', ['Fox-1', 'Fox-2', 'Fox-4', 'Fox-5', 'Fox-3', 'Beacon']);
  const extra = pane.getByRole('row').filter({ hasText: 'Additional' });
  assert.deepEqual(await extra.locator('[data-label="Control"]').allTextContents(), ['67', '76']);
});

test('Eno Score-O renders all 40 routes in recorded order and deducts penalties', async t => {
  const view = region(await visit(t, 'eno-score'), 'Eno Score-O');
  const xml = await fs.readFile(path.join(root, 'tests/fixtures/events/eno-score-results.xml'), 'utf8');
  // Read the SI-Droid export directly. A code flagged Additional can also have
  // a legitimate scored visit, so filtering by code alone would lose punches.
  const expected = await view.evaluate((_, source) => {
    const doc = new DOMParser().parseFromString(source, 'application/xml');
    return Array.from(doc.querySelectorAll('PersonResult'), person => ({
      name: person.querySelector('Given').textContent + ' ' + person.querySelector('Family').textContent,
      codes: Array.from(person.querySelectorAll('SplitTime:not([status="Additional"]) ControlCode'), el => el.textContent)
    }));
  }, xml);
  assert.equal(expected.length, 40);
  assert.equal(await view.locator('.iofxmlresults-route-svg').count(), 40);
  for (const { name, codes } of expected) await checkEventRoute(view, name, codes);
  for (const [name, scores] of [
    ['Score Runner 07', ['Net 106', 'Score 110', 'Penalty 4']],
    ['Score Runner 40', ['Net 0', 'Score 46', 'Penalty 46']]
  ]) {
    const row = runner(view, name).locator('xpath=ancestor::tr');
    assert.deepEqual(await row.locator('.iof-score').allTextContents(), scores);
  }
});

test('Gray Owl separates the five fixed courses and keeps the Sprint duplicate off the route', async t => {
  const view = region(await visit(t, 'gray-owl'), 'Gray Owl Radio-O and Orienteering 26-12-12');
  assert.equal(await view.locator('.iof-result').count(), 19);
  assert.equal(await view.locator('.iof-course-diagram svg').count(), 9);
  assert.equal(await view.locator('.iof-runner-route svg').count(), 8);
  assert.deepEqual(await view.locator('.iof-category:has(.iof-comparison)').evaluateAll(nodes => nodes.map(n => n.dataset.className)),
    ['Blue', 'Brown', 'Green', 'Red', 'Tan']);
  assert.deepEqual(await view.locator('[data-label="Foxes scored"]').allTextContents(), ['3', '4', '4', '5', '10', '10', '10', '10']);
  // Blue visits 44 and 46 twice, in distinct positions on its fixed course.
  const fixed = await detail(view, 'Owl Runner 05');
  assert.deepEqual(await fixed.locator('tbody [data-label="Control"]').allTextContents(),
    ['1 (41)', '2 (49)', '3 (43)', '4 (46)', '5 (44)', '6 (42)', '7 (47)', '8 (44)', '9 (45)', '10 (48)', '11 (46)', '12 (40)', '13 (99)', 'Finish']);
  const sprint = view.locator('[data-class-name="Radio Sprint"]');
  const pane = await checkEventRoute(sprint, 'Owl Runner 16',
    ['172', '173', '175', '171', '174', '121', '143', '142', '145', '144', '141', '99']);
  const extra = pane.getByRole('row').filter({ hasText: 'Additional' });
  assert.deepEqual(await extra.locator('[data-label="Control"]').allTextContents(), ['142']);
  assert.equal(await extra.locator('[data-label="Total"]').textContent(), '11:44');
  assert.equal(await pane.getByRole('row').filter({ hasText: 'Finish' }).locator('[data-label="From"]').textContent(), '99');
});

test('radio detection keeps fixed comparisons and separates extra punches in a mixed block', async t => {
  const page = await visit(t, 'mixed-radio');
  const view = region(page, 'Club Radio-O and Foot-O');
  assert.deepEqual(await view.locator('[data-label="Foxes scored"]').allTextContents(), ['2', '2']);
  assert.equal(await view.locator('[data-class-name="Sprint"] .iof-comparison').count(), 1);
  assert.equal(await view.locator('[data-class-name="Score-O"] .iof-score').first().textContent(), 'Net 20');
  const splits = await detail(view, 'Loops');
  // SI-Droid can append an earlier duplicate at the end of the XML.
  const finish = splits.getByRole('row').filter({ hasText: 'Finish' });
  assert.deepEqual((await finish.getByRole('cell').allTextContents()).slice(0, 5), ['99', 'Finish', '–', '0:10', '3:20']);
  assert.equal(await splits.getByRole('row').filter({ hasText: 'Additional' }).count(), 1);
});

test('CourseData conflicts are explained to editors only, including on cache hits', async t => {
  const page = await visit(t, 'checked-pair');
  const warning = page.locator('.iofxmlresults-course-warning');
  // A matched course with no date can also have a separate magnetic north notice.
  const courseReport = warning.filter({ hasText: 'CourseData checks' });
  const dateNotice = warning.filter({ hasText: 'No event date was supplied' });
  const figures = page.locator('figure.iof-course-diagram');
  const go = slug => page.goto(base + '/?page_id=' + pages.get(slug));
  for (const slug of ['checked-pair', 'legacy-pair', 'wrong-pair']) {
    await go(slug);
    assert.equal(await warning.count(), 0);
    assert.equal(await figures.count(), slug === 'wrong-pair' ? 0 : 1);
    assert.equal(await page.locator('[data-class-name="Sprint"] .iof-comparison').count(), 1);
  }
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  for (const slug of ['checked-pair', 'legacy-pair', 'wrong-pair']) {
    await go(slug);
    const report = await courseReport.innerText();
    assert.equal(await dateNotice.count(), slug === 'wrong-pair' ? 0 : 1);
    assert.match(report, /2\. Sprint.*99.*180/);
    assert.match(report, /3\. Open.*Radio Sprint/);
    if (slug === 'wrong-pair') {
      assert.match(report, /Other <b>event<\/b>.*Club Radio-O and Foot-O/);
      assert.equal(await warning.locator('b').count(), 0);
    }
  }
  await go('sprint-route');
  assert.match(await courseReport.innerText(), /Medium.*coordinates/);
});

test('block and shortcode choose results independently for each XML class', async t => {
  const page = await visit(t, 'per-class');
  const views = page.locator('.iofxmlresults-modern');
  assert.equal(await views.count(), 2);
  for (const view of await views.all()) {
    assert.equal(await view.locator('[data-class-name="80m 3"] [data-label="Foxes scored"]').count(), 0);
    assert.equal(await view.locator('[data-class-name="Sprint"] .iof-comparison').count(), 1);
    assert.equal(await view.locator('[data-class-name="Open"] [data-label="Foxes scored"]').count(), 1);
    assert.equal(await view.locator('[data-class-name="Score-O"] [data-label="Foxes scored"]').count(), 1);
  }
});

test('Sprint block and legacy shortcode show both wrong-loop punches and one scored fox', async t => {
  for (const slug of ['sprint-route', 'sprint-route-shortcode']) {
    const page = await visit(t, slug, { viewport: { width: 390, height: 844 } });
    const view = page.locator('.iofxmlresults-modern');
    const standing = runner(view, 'Crossed loops').locator('xpath=ancestor::tr');
    assert.equal(await standing.locator('[data-label="Route order"]').textContent(), 'Fox-2F, Sp, Fox-1, Fox-2F, B');
    assert.equal(await standing.locator('[data-label="Foxes scored"]').textContent(), '1');
    const splits = await detail(view, 'Crossed loops');
    const route = splits.getByRole('img', { name: 'Course route map for Crossed loops' });
    assert.ok(await route.isVisible());
    assert.equal(await route.locator('polyline.slow').count(), 1);
    assert.equal(await route.locator('polyline.fast').count(), 1);
    assert.equal(await route.locator('polyline.finish').count(), 1);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  }
});

test('Score-O scores, absent scores, ties and different leg positions', async t => {
  const page = await visit(t, 'score');
  for (const [name, time, place] of [['Runner Ash', '1:00', '1'], ['Runner Birch', '1:00', '1'], ['Runner Drift', '1:15', '3']]) {
    const row = (await detail(page, name)).getByRole('row').filter({ hasText: '31' }).filter({ hasText: '42' });
    assert.match(await row.first().innerText(), new RegExp(time + '[\\s\\S]*\\b' + place + '\\b'));
  }
  const standing = name => runner(page, name).locator('xpath=ancestor::tr');
  assert.deepEqual(await standing('Runner Elm').locator('.iof-score').allTextContents(), ['Gross 10', 'Penalty 10', 'Net 0']);
  assert.equal(await standing('Runner Fern').locator('td[data-label="Points"]').textContent(), '–');
  assert.match(await runner(page, 'Runner Fern').locator('xpath=ancestor::tr').innerText(), /DNS/);
  assert.equal(await page.getByText('Ideal time:').count(), 0);
});

test('Score-O searches whole directed pairs and compares ranked times even when filtered', async t => {
  const page = await visit(t, 'score');
  const search = page.locator('.iof-filter input');
  const names = page.locator('.iof-expand:visible');
  assert.equal(await page.locator('[data-label="Punch order"]').first().textContent(), '31, 42, 53, 64');
  for (const term of ['31, 42', '31,42']) {
    await search.fill(term);
    assert.deepEqual(await names.allTextContents(), ['Runner Ash', 'Runner Birch', 'Runner Drift']);
  }
  await search.fill('1, 4');
  assert.equal(await names.count(), 0);
  await search.fill('42, 31');
  assert.deepEqual(await names.allTextContents(), ['Runner Cedar']);
  await search.fill('Runner Ash');
  const splits = await detail(page, 'Runner Ash');
  const rank = splits.locator('tbody tr').filter({ hasText: '42' }).first().locator('.iof-leg-place');
  const popup = page.locator('.iof-leg-comparison');
  await rank.hover();
  await popup.waitFor();
  assert.equal(await popup.locator('caption').textContent(), '31 → 42');
  assert.deepEqual(await popup.locator('tbody tr').evaluateAll(rows => rows.map(row => Array.from(row.cells, c => c.textContent))),
    [['1', 'Runner Ash', '1:00'], ['1', 'Runner Birch', '1:00'], ['3', 'Runner Drift', '1:15']]);
  await page.mouse.move(0, 0);
  await popup.waitFor({ state: 'hidden' });
  await rank.press('Enter');
  await popup.waitFor();
  await page.keyboard.press('Escape');
  await popup.waitFor({ state: 'hidden' });
  assert.equal(await rank.getAttribute('aria-expanded'), 'false');
});

test('a leg comparison opens by touch, fits on a phone and closes on an outside tap', async t => {
  const page = await visit(t, 'score', { viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
  const splits = await detail(page, 'Runner Ash', 'tap');
  const button = splits.locator('tbody tr').filter({ hasText: '42' }).first().locator('.iof-leg-place');
  await button.tap();
  const popup = page.locator('.iof-leg-comparison');
  await popup.waitFor();
  const box = await popup.boundingBox();
  assert.ok(box.x >= 0 && box.x + box.width <= 390 && box.y >= 0 && box.y + box.height <= 844);
  await page.touchscreen.tap(3, 3);
  await popup.waitFor({ state: 'hidden' });
});

test('runner routes fit alongside splits on wide pages and stack on phones', async t => {
  for (const [slug, name] of [['upstream-reversed', 'Runner Tango'], ['sprint-route', 'Crossed loops']]) {
    const page = await visit(t, slug, { hasTouch: true });
    const pane = await detail(page, name, 'tap');
    const splits = pane.locator('.iof-leg-table');
    const map = pane.getByRole('img', { name: 'Course route map for ' + name });
    let box = await splits.boundingBox();
    let route = await map.boundingBox();
    assert.ok(route.x >= box.x + box.width && route.y < box.y + box.height, slug);
    await page.setViewportSize({ width: 390, height: 844 });
    box = await splits.boundingBox();
    route = await map.boundingBox();
    assert.ok(route.y >= box.y + box.height && route.x + route.width <= 391, slug);
  }
});

test('long punch lists and block-style theme tables keep the route next to the split cells', async t => {
  for (const [slug, name] of [['upstream-reversed', 'Runner Tango'], ['sprint-route', 'Crossed loops']]) {
    const page = await visit(t, slug, { viewport: { width: 1560, height: 900 } });
    // Emulate a theme that makes tables scroll and gives every cell a high-specificity nowrap rule.
    await page.addStyleTag({ content: `
      table:not(#custom-table) { display: block; max-width: 100%; overflow-x: auto; }
      table:not(#custom-table) :is(th, td) { white-space: nowrap; }
    ` });
    await runner(page, name).evaluate(button => {
      const row = button.closest('tr');
      row.querySelector('[data-label="Runtime"]').textContent = '1:53:27';
      row.lastElementChild.textContent = Array.from({ length: 48 }, (_, i) => i + 31).join(', ');
    });
    const pane = await detail(page, name);
    const table = pane.locator('xpath=ancestor::table[contains(@class, "iof-standings")]');
    const cells = pane.locator('.iof-leg-table tbody');
    const map = pane.getByRole('img', { name: 'Course route map for ' + name });
    for (const width of [1560, 390]) {
      await page.setViewportSize({ width, height: 900 });
      const grid = await cells.boundingBox();
      const route = await map.boundingBox();
      const bounds = await table.boundingBox();
      assert.ok(await table.evaluate(el => el.scrollWidth <= el.clientWidth + 1), slug + ' at ' + width);
      assert.ok(route.x + route.width <= bounds.x + bounds.width + 1, slug);
      assert.equal(await pane.evaluate(detail => {
        const runtime = document.createRange();
        runtime.selectNodeContents(detail.previousElementSibling.querySelector('[data-label="Runtime"]'));
        return runtime.getClientRects().length;
      }), 1, slug + ' runtime');
      if (width === 1560) {
        // A block table can be much wider than its cells, so measure the visible grid.
        const gap = route.x - (grid.x + grid.width);
        assert.ok(gap >= 0 && gap <= 24 && route.y < grid.y + grid.height, slug + ' gap ' + gap);
      } else {
        assert.ok(route.y >= grid.y + grid.height - 1, slug);
      }
    }
  }
});

test('warm-cache order selection and a per-class override', async t => {
  const page = await visit(t, 'orders');
  for (let read = 0; read < 2; read++) {
    const embeds = page.locator('.iofxmlresults-modern');
    assert.equal(await embeds.count(), 2);
    assert.equal(await embeds.first().locator('.iofxmlresults-course-splits').count(), 1);
    assert.equal(await embeds.last().locator('.iofxmlresults-course-splits').count(), 0);
    assert.match(await (await detail(embeds.last(), 'Runner Drift')).innerText(), /31[\s\S]*42[\s\S]*1:15/);
    await page.reload();
  }
  await page.goto(base + '/?page_id=' + pages.get('mixed'));
  const tables = page.locator('.iofxmlresults-course-splits');
  assert.equal(await tables.count(), 1);
  assert.match(await tables.innerText(), /02_Yellow/);
});

test('all visibility settings and usable server HTML without JavaScript', async t => {
  const page = await visit(t, 'summary', { javaScriptEnabled: false });
  assert.equal(await page.locator('.iofxmlresults-modern').getByRole('searchbox').count(), 0);
  assert.match(await page.locator('.iofxmlresults-modern').innerText(), /Long Runner 1/);
  assert.equal(await page.getByRole('columnheader', { name: 'Leg time', exact: true }).count(), 0);
  await page.goto(base + '/?page_id=' + pages.get('splits'));
  assert.match(await page.locator('.iofxmlresults-modern').innerText(), /Long Runner 1[\s\S]*7:51/);
  assert.equal(await page.getByRole('columnheader', { name: 'Runtime', exact: true }).count(), 0);
  await page.goto(base + '/?page_id=' + pages.get('neither'));
  assert.equal(await page.locator('.iofxmlresults-modern table').count(), 0);
  await page.goto(base);
  assert.equal(await page.locator('.iofxmlresults-summary-table').count(), 3);
  assert.equal(await page.locator('.iofxmlresults-modern').count(), 0);
});

test('block editor server preview agrees with the published page', async t => {
  const page = await visit(t, 'fixed');
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('fixed') + '&action=edit');
  const preview = page.frameLocator('iframe[name="editor-canvas"]').locator('.iofxmlresults-modern');
  await preview.waitFor({ timeout: 25000 });
  assert.match(await preview.innerText(), /Runner Alpha/);
  assert.match(await preview.innerText(), /38:30/);
  // Open the block inspector just as an editor would, then exercise a server re-render.
  await page.keyboard.press('Escape');
  await preview.getByRole('heading').first().click();
  const layout = page.getByLabel('Results layout');
  await layout.selectOption('classic');
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await canvas.locator('.iofxmlresults-summary-table').first().waitFor();
  // With no category fields in Classic tables, the numbering explanation would be misleading.
  await page.getByRole('button', { name: 'Advanced', exact: true }).click();
  assert.equal(await page.getByText(/Each category corresponds to a class/).count(), 0);
  await layout.selectOption('modern');
  await preview.waitFor();
  await page.getByLabel('Control order by category', { exact: true }).waitFor();
  await page.getByLabel('Course order', { exact: true }).selectOption('any');
  await preview.getByRole('columnheader', { name: 'Punch order' }).first().waitFor();
  assert.equal(await preview.locator('.iof-comparison').count(), 0);
});

test('fixed on a phone and radio on desktop remain readable at narrow widths', async t => {
  for (const [slug, width, height] of [['fixed', 390, 844], ['radio', 1440, 900]]) {
    const page = await visit(t, slug, { viewport: { width, height }, isMobile: width === 390, hasTouch: width === 390 });
    const view = page.locator('.iofxmlresults-modern');
    await view.getByRole('heading').first().evaluate(el => el.scrollIntoView({ block: 'start' }));
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
    await screenshot(page, slug + (width === 390 ? '-phone' : '-desktop'), view.locator('.iof-event-header'));
    if (slug === 'fixed') {
      const comparison = view.locator('.iofxmlresults-splits-wrap').first();
      assert.ok(await comparison.evaluate(el => el.scrollWidth > el.clientWidth));
      await detail(view, 'Runner Alpha', 'tap');
    }
    await page.setViewportSize({ width: 320, height: 680 });
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
  }
});

test('long competitor names, duplicate names and bibs survive a narrow embed', async t => {
  const page = await visit(t, 'names', { viewport: { width: 320, height: 680 } });
  const matches = runner(page, 'Alexandria Montgomery-Winterbottom del Campo Sørensen');
  await matches.first().waitFor();
  assert.equal(await matches.count(), 2, await page.locator('main').innerText());
  for (const [index, bib] of ['0042', '0043'].entries()) {
    const button = matches.nth(index);
    assert.match(await button.locator('xpath=ancestor::tr').innerText(), new RegExp('Bib ' + bib));
    await button.press('Enter');
    assert.match(await page.locator('[id="' + await button.getAttribute('aria-controls') + '"]').innerText(), /Finish/);
  }
  assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1));
});

test('SI-Droid tablet standings and every split agree with its two native HTML reports', async t => {
  const page = await visit(t, 'tablet-score');
  const folder = path.join(root, 'tests/fixtures/si-droid-score');
  const reports = await Promise.all(['standings.html', 'splits.html'].map(file => fs.readFile(path.join(folder, file), 'utf8')));
  const results = await page.evaluate(([standings, splits]) => {
    const parse = html => new DOMParser().parseFromString(html, 'text/html');
    const summary = parse(standings);
    return Array.from(parse(splits).querySelectorAll('tr.rr1a'), row => {
      const name = row.querySelector('.name').textContent;
      const official = Array.from(summary.querySelectorAll('td.name')).find(td => td.textContent === name).parentElement;
      const times = row.nextElementSibling;
      const texts = (scope, selector) => Array.from(scope.querySelectorAll(selector), el => el.textContent.trim());
      return {
        name, place: official.querySelector('.pos').textContent, points: parseInt(official.querySelector('.time').textContent, 10),
        runtime: official.querySelector('.loss').textContent.replace(/[()]/g, '').replace(/^0(?=\d:)/, ''),
        controls: texts(row, 'td.c_tt'), totals: texts(times, 'td.c_ct'), legs: texts(times, 'td.c_cs')
      };
    });
  }, reports);
  assert.deepEqual(results.map(r => [r.name, r.place, r.points]), [['ReviewA', '1', 60], ['ReviewB', '2', 50]]);
  for (const expected of results) {
    const row = runner(page, expected.name).locator('xpath=ancestor::tr');
    assert.equal(await row.locator('[data-label="Place"]').textContent(), expected.place);
    assert.equal(await row.locator('[data-label="Runtime"]').textContent(), expected.runtime);
    assert.ok((await row.locator('.iof-score').allTextContents()).includes('Net ' + expected.points), expected.name + ' points after the penalty');
    const legs = (await detail(page, expected.name)).locator('.iof-leg-table tbody');
    assert.deepEqual(await legs.locator('[data-label="Control"]').allTextContents(), expected.controls);
    assert.deepEqual(await legs.locator('[data-label="Total"]').allTextContents(), expected.totals);
    assert.deepEqual(await legs.locator('[data-label="Leg time"]').allTextContents(), expected.legs);
  }
  await page.goto(base + '/?page_id=' + pages.get('other-score'));
  const other = runner(page, 'ReviewB').locator('xpath=ancestor::tr');
  assert.deepEqual(await other.locator('.iof-score').allTextContents(), ['Score 60', 'Penalty 10']);
});

test('paired Eno publication supplies every result and every split, independently of XML entrants', async t => {
  const page = await visit(t, 'published-eno');
  const view = page.locator('.iofxmlresults-modern');
  const data = JSON.parse(await fs.readFile(path.join(root, 'tests/fixtures/radio-eno-public.json'), 'utf8'));
  assert.match(await view.locator('dl').innerText(), /Published results\s+8\s+Categories\s+3/i);
  assert.equal(await view.locator('.iof-publication-notice').textContent(), data.publicationNotice);
  assert.equal(await view.locator('.iof-result').count(), 8);
  await screenshot(page, 'published-eno-desktop', view);
  for (const category of data.categories) {
    const group = view.locator('.iof-category').filter({ has: page.getByRole('heading', { name: category.name + ' (' + category.results.length + ')', exact: true }) });
    for (const result of category.results) {
      const row = runner(group, result.competitor).locator('xpath=ancestor::tr');
      for (const [label, value] of Object.entries({ Place: result.place, Status: result.status, Points: result.points, Runtime: result.runtime, 'Punch order': result.punches })) {
        assert.equal((await row.locator('td[data-label="' + label + '"]').textContent()).trim(), value);
      }
      const splits = (await detail(group, result.competitor)).locator('.iof-leg-table tbody tr');
      assert.deepEqual(await splits.evaluateAll(rows => rows.map(tr => Array.from(tr.cells, td => td.textContent))), result.splits.map(s =>
        [s.from, s.control, s.status, s.legTime, s.cumulativeTime, s.legPlace || '–']));
    }
  }
  const payload = await view.getByRole('link', { name: 'Download sanitized XML' }).getAttribute('href');
  const xml = Buffer.from(payload.split(',')[1], 'base64').toString();
  assert.equal(xml.match(/<PersonResult>/g).length, data.resultCount);
  assert.doesNotMatch(xml, /ControlCode|ControlCard|personId|SplitTime/);
  assert.equal(await view.locator('.iof-awards').count(), 0);
});

test('only an explicit XML-only selection exposes all entrants when a publication is unavailable', async t => {
  const page = await visit(t, 'eno-xml-shortcode');
  const view = page.locator('.iofxmlresults-modern');
  const original = await view.innerText();
  assert.match(original, /Entrants\s+10/);
  for (const slug of ['wrong-publication', 'malformed-publication']) {
    await page.goto(base + '/?page_id=' + pages.get(slug));
    await page.getByText('Published results are temporarily unavailable.', { exact: true }).waitFor();
    assert.equal(await view.count(), 0);
    assert.doesNotMatch(await page.content(), /Long Runner|iof-download|<table[^>]+iof-standings|iof-artifacts/);
    assert.equal(await page.locator('.iofxmlresults-publication-warning').count(), 0);
  }
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  for (const [slug, reason] of [['wrong-publication', /event name or start/i], ['malformed-publication', /invalid JSON/i]]) {
    await page.goto(base + '/?page_id=' + pages.get(slug));
    assert.match(await page.locator('.iofxmlresults-publication-warning').innerText(), reason);
    assert.equal(await view.count(), 0);
  }
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('wrong-publication') + '&action=edit');
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  await canvas.locator('.iofxmlresults-publication-warning').waitFor({ timeout: 25000 });
  await page.keyboard.press('Escape');
  await canvas.locator('.iofxmlresults-publication-warning').click();
  await page.getByRole('button', { name: 'Radio-Oracle publication and event files', exact: true }).click();
  await page.getByRole('button', { name: 'Remove public results JSON' }).click();
  await canvas.locator('.iofxmlresults-publication-warning').waitFor({ state: 'detached' });
  await runner(canvas, 'Long Runner 3').waitFor();
  assert.equal(await canvas.locator('.iof-download').count(), 0);
  const source = await fs.readFile(path.join(root, 'tests/fixtures/radio-eno-public.json'), 'utf8');
  const upload = await page.evaluate(async bytes => {
    const form = new FormData();
    form.append('file', new File([bytes], 'review-event-page.json', { type: 'application/json' }));
    return await window.wp.apiFetch({ path: '/wp/v2/media', method: 'POST', body: form });
  }, source);
  assert.equal(upload.mime_type, 'application/json');
  assert.deepEqual(await (await page.request.get(upload.source_url)).json(), { privateIOFSource: true });
  await page.getByRole('button', { name: 'Select public results JSON' }).click();
  await page.getByRole('tab', { name: 'Media Library' }).click();
  await page.getByRole('checkbox', { name: /review-event-page/ }).click();
  await page.locator('.media-button-select').click();
  await canvas.getByText('Published results', { exact: true }).waitFor();
});

test('an editor can preview JSON uploaded to its draft page before publishing it', async t => {
  const page = await visit(t, 'published-eno');
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('published-eno') + '&action=edit');
  const source = await fs.readFile(path.join(root, 'tests/fixtures/radio-eno-public.json'), 'utf8');
  const rendered = await page.evaluate(async ({ data, post }) => {
    const api = window.wp.apiFetch;
    const saved = await api({ path: '/wp/v2/pages/' + post + '?context=edit' });
    const attrs = window.wp.blocks.parse(saved.content.raw)[0].attributes;
    const draft = await api({ path: '/wp/v2/pages', method: 'POST', data: { status: 'draft', title: 'Draft upload' } });
    const form = new FormData();
    form.append('file', new File([data], 'draft-publication.json', { type: 'application/json' }));
    form.append('post', String(draft.id));
    const media = await api({ path: '/wp/v2/media', method: 'POST', body: form });
    const preview = post_id => api({ path: '/wp/v2/block-renderer/iofxmlresults/results', method: 'POST',
      data: { context: 'edit', post_id, attributes: { ...attrs, publicationId: media.id } } });
    return [(await preview(draft.id)).rendered, (await preview(post)).rendered];
  }, { data: source, post: pages.get('published-eno') });
  assert.match(rendered[0], /Published results/);
  assert.match(rendered[0], /Fox-1/);
  assert.doesNotMatch(rendered[1], /Fox-1/);
  assert.match(rendered[1], /attachment is unavailable/);
});

test('awards, duplicate names and explicit artifact attachments survive the shortcode', async t => {
  const page = await visit(t, 'eno-assets');
  const view = page.locator('.iofxmlresults-modern');
  assert.equal(await runner(view, 'Long Runner 1').count(), 2);
  assert.match(await view.innerText(), /Bib 009/);
  assert.equal(await view.getByRole('heading', { name: 'Long category final (2)' }).count(), 1);
  assert.equal(await view.getByRole('heading', { name: 'Region 2 awards' }).count(), 1);
  assert.match(await view.innerText(), /National awards[\s\S]*Gold[\s\S]*Review Club[\s\S]*04:03:00/i);
  assert.doesNotMatch(await view.innerHTML(), /Person ID|P02/);
  for (const [label, expected] of [['Printable HTML', 'Eno printable review'], ['Split results PDF', '%PDF-'], ['Split results CSV', 'Competitor,Place']]) {
    const response = await page.request.get(await view.getByRole('link', { name: label, exact: true }).getAttribute('href'));
    assert.equal(response.status(), 200);
    assert.ok((await response.text()).includes(expected));
    if (label === 'Split results PDF') {
      assert.deepEqual(await response.body(), await fs.readFile(path.join(root, 'tests/fixtures/radio-example-splits.pdf')));
    }
  }
  const diagram = view.getByRole('link', { name: /course diagram/i });
  const response = await page.request.get(await diagram.getAttribute('href'));
  assert.equal((await response.body()).subarray(1, 4).toString(), 'PNG');
  await page.goto(base + '/?page_id=' + pages.get('eno-absent-assets'));
  assert.equal(await view.getByRole('link').count(), 0);
});

test('a selected publication stays authoritative across layout changes and legacy shortcodes', async t => {
  const page = await visit(t, 'publication-choices', { javaScriptEnabled: false });
  for (let i = 0; i < 2; i++) {
    assert.equal(await page.locator('.iof-result').count(), 8);
    assert.equal(await page.locator('.iofxmlresults-publication-unavailable').count(), 3);
    assert.doesNotMatch(await page.content(), /Long Runner 3|iof-download|1000001/);
    if (!i) await page.reload();
  }
});

test('warm results follow same-path file corrections, replacement and removal', async t => {
  const page = await visit(t, 'publication-cache');
  const [cold, warm, corrected, wrong, replacement, removed, deleted] = JSON.parse(await page.locator('pre').innerText());
  assert.match(cold, /Fox-1/);
  assert.equal(warm, cold);
  assert.match(corrected, /Long Winner 1/);
  assert.match(wrong, /Published results are temporarily unavailable/);
  assert.doesNotMatch(wrong, /Fox-1/);
  assert.match(replacement, /Review Club/);
  assert.match(removed, /Long Runner 3/);
  assert.doesNotMatch(removed, /Fox-1/);
  assert.match(deleted, /Published results are temporarily unavailable/);
  assert.doesNotMatch(deleted, /Runner|Fox-1/);
});

test('per-course diagrams in the published block and classic splits-only shortcode', async t => {
  const page = await visit(t, 'course-diagrams', { viewport: { width: 375, height: 812 }, javaScriptEnabled: false });
  const radio = page.locator('.iof-category').first();
  assert.match(await radio.locator('h4').innerText(), /Long category final/);
  const diagram = radio.locator('figure');
  assert.equal(await page.locator('.iofxmlresults-modern figure.iof-course-diagram').count(), 1);
  assert.equal(await diagram.locator('svg line').count(), 4);
  assert.match(await diagram.innerText(), /Fox B → Fox A → Finish Beacon/);
  assert.match(await diagram.innerText(), /445 m/);
  assert.equal(await radio.locator('figure ~ table.iof-standings').count(), 1);
  const score = page.locator('.iofxmlresults-course-splits figure');
  assert.equal(await score.count(), 1);
  assert.equal(await score.locator('svg line').count(), 0);
  assert.equal(await score.getByRole('img', { name: 'Course diagram — East' }).count(), 1);
  assert.ok((await diagram.boundingBox()).width <= 375);
  // In these courses every label fits centered. Measure the rendered text relative to its marker.
  const labels = await page.locator('figure.iof-course-diagram svg g text').evaluateAll(nodes => nodes.map(node => {
    const box = node.getBBox();
    return { name: node.textContent, center: box.x + box.width / 2 };
  }));
  assert.ok(labels.length > 0);
  for (const label of labels) assert.ok(Math.abs(label.center) <= 1, label.name + ' should be centered on its marker');
  assert.match(await diagram.innerText(), /Organizer’s course figures · Length 500 m · Climb 12 m · Effective length 620 m/);
  await screenshot(page, 'course-diagram-phone', diagram);
  const supplied = await visit(t, 'supplied-course-diagram');
  assert.equal(await supplied.locator('figure.iof-course-diagram img').count(), 1);
  assert.match(await supplied.locator('figure.iof-course-diagram img').getAttribute('src'), /East.*\.svg$/);
  assert.equal(await supplied.locator('figure.iof-course-diagram svg').count(), 0);
  const assigned = await visit(t, 'assigned-course-image');
  assert.match(await assigned.locator('figure.iof-course-diagram img').getAttribute('src'), /course.*\.png$/);
  const shared = await visit(t, 'shared-course-diagram');
  const figure = shared.locator('.iof-course-diagram');
  assert.equal(await figure.count(), 1);
  for (const name of ['Western assembly area', 'Eastern finish and timing tent']) {
    const withinDiagram = await figure.getByText(name, { exact: true }).evaluate(label => {
      const text = label.getBoundingClientRect();
      const svg = label.ownerSVGElement.getBoundingClientRect();
      return text.left >= svg.left && text.right <= svg.right;
    });
    assert.ok(withinDiagram, name + ' should fit inside the diagram');
  }
  const search = shared.getByRole('searchbox', { name: 'Filter results' });
  await search.fill('Short Runner');
  assert.equal(await figure.locator('..').getAttribute('data-class-name'), 'Short');
  await search.fill('');
  assert.equal(await figure.locator('..').getAttribute('data-class-name'), 'Long');
  const cache = await visit(t, 'course-cache');
  assert.deepEqual(JSON.parse(await cache.locator('pre').innerText()), [true, true, true, true]);
});

test('the editor can remove and reselect the CourseData attachment and change diagram type', async t => {
  const page = await visit(t, 'course-diagrams');
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get('course-diagrams') + '&action=edit');
  const view = page.frameLocator('iframe[name="editor-canvas"]').locator('.iofxmlresults-modern');
  await view.locator('figure svg').waitFor({ timeout: 25000 });
  await page.keyboard.press('Escape');
  await view.getByRole('heading').first().click();
  await page.getByRole('button', { name: 'Remove CourseData XML' }).waitFor();
  const order = page.getByLabel('Ideal radio route by category');
  assert.equal(await order.isVisible(), false);
  await page.getByRole('button', { name: 'Advanced', exact: true }).click();
  const categoryHelp = page.getByText(/Each category corresponds to a class in the results XML file.*starting with 1/);
  await categoryHelp.waitFor();
  for (const label of ['Control order', 'Results format', 'Diagram type', 'Ideal radio route', 'Diagram image ID']) {
    await page.getByLabel(label + ' by category', { exact: true }).waitFor();
  }
  await page.getByText(/Enter 2=any to let runners in the second category/).waitFor();
  await page.getByText(/Enter 2=456 to assign Media Library image 456/).waitFor();
  const caption = view.locator('figure figcaption');
  // The XML also declares 500 m and 12 m climb, but there are no terrain profiles for these edits.
  for (const [ids, length] of [['41 42 B', 667], ['42 41 B', 445]]) {
    await order.fill('1=' + ids);
    await caption.getByText('Horizontal length ' + length + ' m', { exact: true }).waitFor();
    assert.doesNotMatch(await caption.innerText(), /Climb|Effective length/);
  }
  await page.getByRole('button', { name: 'Remove CourseData XML' }).click();
  await view.locator('figure').waitFor({ state: 'detached' });
  // Results settings still use XML category numbers without an attached course.
  assert.equal(await order.count(), 0);
  assert.equal(await categoryHelp.isVisible(), true);
  await page.getByRole('button', { name: 'Select CourseData XML' }).click();
  const dialog = page.getByRole('dialog').last();
  await dialog.getByRole('tab', { name: 'Media Library' }).click();
  await dialog.getByRole('searchbox').fill('course-diagrams');
  await dialog.locator('.attachment').filter({ hasText: 'course-diagrams.xml' }).first().click();
  await dialog.locator('.media-button-select').click();
  const courseFigure = view.locator('figure.iof-course-diagram');
  await courseFigure.locator('svg line').first().waitFor({ state: 'attached' });
  await page.getByLabel('Diagram course type').selectOption('score');
  await courseFigure.locator('svg line').first().waitFor({ state: 'detached' });
  await courseFigure.locator('svg polygon').waitFor();
  assert.equal(await view.locator('.iof-runner-route').count(), 0);
});

test('paired Score-O XML works through a block and a reversed shortcode', async t => {
  const classic = await visit(t, 'upstream-classic');
  const runnerRow = classic.locator('.iofxmlresults-score-row').filter({ hasText: 'Runner Tango' });
  assert.equal(await runnerRow.locator('.points').textContent(), '22');
  const toggle = runnerRow.getByRole('button', { name: 'Tap here' });
  // The accessible name changes once the disclosure opens.
  const paneId = await toggle.getAttribute('aria-controls');
  await toggle.press('Enter');
  const pane = classic.locator('[id="' + paneId + '"]');
  assert.ok(await pane.getByRole('img', { name: 'Course route map for Runner Tango' }).isVisible());
  assert.match(await pane.innerText(), /Additional punches: \*39/);

  const reversed = await visit(t, 'upstream-reversed');
  const view = region(reversed, 'Test Score-O (Dec 2026)');
  assert.equal(await view.getByRole('link', { name: 'Download sanitized XML' }).count(), 0);
  const detailPane = await detail(view, 'Runner Tango');
  assert.ok(await detailPane.getByRole('img', { name: 'Course route map for Runner Tango' }).isVisible());
  assert.doesNotMatch(await detailPane.innerText(), /Additional/);
});

// Use the vector between two controls so the comparison is independent of fit and translation.
async function northGeometry(view) {
  return view.evaluate(section => {
    const course = section.querySelector('.iof-course-diagram svg');
    const path = section.querySelector('.iofxmlresults-route-svg polyline');
    const markers = Array.from(course.querySelectorAll('g:not(.iofxmlresults-north-arrow)'),
      node => node.transform.baseVal.getItem(0).matrix);
    const angle = (x, y) => Math.atan2(y, x) * 180 / Math.PI;
    const a = path.points.getItem(1), b = path.points.getItem(2);
    return {
      course: angle(markers[2].e - markers[1].e, markers[2].f - markers[1].f),
      route: angle(b.x - a.x, b.y - a.y),
      points: path.getAttribute('points'),
      standings: Array.from(section.querySelectorAll('.iof-result'), row => row.textContent),
      caption: section.querySelector('.iof-course-diagram figcaption span').textContent,
      arrows: Array.from(section.querySelectorAll('[data-north]'), arrow => arrow.dataset.north)
    };
  });
}

test('true and magnetic embeds keep independent orientations on cold and warm reads', async t => {
  const page = await visit(t, 'north-pair');
  for (let pass = 0; pass < 2; pass++) {
    if (pass) await page.reload();
    const sections = page.locator('.iofxmlresults-modern');
    const original = await northGeometry(sections.first());
    const magnetic = await northGeometry(sections.nth(1));
    assert.deepEqual(original.arrows, Array(4).fill('true'));
    assert.deepEqual(magnetic.arrows, Array(4).fill('magnetic'));
    assert.equal(magnetic.caption, 'Magnetic north up (9.3°W)');
    assert.equal(original.caption, 'True north up');
    assert.deepEqual(magnetic.standings, original.standings);
    // About 9.3 degrees west at this North Carolina course. SVG y increases downward.
    for (const key of ['route', 'course']) {
      const difference = (magnetic[key] - original[key] + 360) % 360;
      assert.ok(Math.abs(difference - 9.3) < 0.7, key + ' rotation ' + difference);
    }
    const classic = page.locator('.iofxmlresults-container');
    assert.equal(await classic.count(), 2);
    for (const [i, expected] of [magnetic, original].entries()) {
      const shortcode = classic.nth(i);
      assert.equal(await shortcode.locator('[data-north="' + expected.arrows[0] + '"]').count(), 4);
      assert.equal(await shortcode.locator('.iof-course-diagram figcaption span').first().textContent(), expected.caption);
      assert.equal(await shortcode.locator('.iofxmlresults-route-svg polyline').first().getAttribute('points'), expected.points);
    }
  }
});

async function editNorthPage(page, slug) {
  await page.goto(base + '/wp-login.php');
  await page.locator('#user_login').fill('admin');
  await page.locator('#user_pass').fill(password);
  await page.locator('#wp-submit').click();
  return openNorthEditor(page, slug);
}

async function openNorthEditor(page, slug) {
  await page.goto(base + '/wp-admin/post.php?post=' + pages.get(slug) + '&action=edit');
  const canvas = page.frameLocator('iframe[name="editor-canvas"]');
  const view = canvas.locator('.iofxmlresults-modern');
  await view.waitFor({ timeout: 25000 });
  await page.keyboard.press('Escape');
  await view.getByRole('heading').first().click();
  return canvas;
}

test('the magnetic north block defaults on and preserves a saved true north choice', async t => {
  const slug = 'north-editor';
  const page = await visit(t, slug);
  const published = page.locator('.iofxmlresults-modern');
  const magnetic = await northGeometry(published);
  assert.deepEqual(magnetic.arrows, Array(4).fill('magnetic'));
  const canvas = await editNorthPage(page, slug);
  const view = canvas.locator('.iofxmlresults-modern');
  const toggle = page.getByLabel('Magnetic north up', { exact: true });
  assert.equal(await toggle.isChecked(), true);
  assert.deepEqual(await northGeometry(view), magnetic);
  if (process.env.IOF_SCREENSHOTS) {
    await fs.mkdir(process.env.IOF_SCREENSHOTS, { recursive: true });
    await toggle.evaluate(input => input.scrollIntoView({ block: 'center' }));
    await page.screenshot({ path: path.join(process.env.IOF_SCREENSHOTS, 'magnetic-editor.png') });
  }

  // WordPress omits default attributes when saving. An explicit false must survive reopening.
  await toggle.click();
  await view.locator('.iof-course-diagram [data-north="true"]').waitFor();
  const trueNorth = await northGeometry(view);
  assert.deepEqual(trueNorth.arrows, Array(4).fill('true'));
  assert.notEqual(trueNorth.points, magnetic.points);
  await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
  await page.goto(base + '/?page_id=' + pages.get(slug));
  assert.deepEqual(await northGeometry(published), trueNorth);
  await openNorthEditor(page, slug);
  assert.equal(await toggle.isChecked(), false);
  assert.deepEqual(await northGeometry(view), trueNorth);

  await toggle.click();
  await view.locator('.iof-course-diagram [data-north="magnetic"]').waitFor();
  await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
  await page.goto(base + '/?page_id=' + pages.get(slug));
  assert.deepEqual(await northGeometry(published), magnetic);
  await page.setViewportSize({ width: 1440, height: 1250 });
  await detail(published, 'Runner Sierra');
  await screenshot(page, 'magnetic-north', published.locator('figure.iof-course-diagram'));
});

test('WMM expiration freezes magnetic geometry and warns only in the block controls and editor preview', async t => {
  const last = await visit(t, 'north-last');
  const page = await visit(t, 'north-future');
  const geometry = await northGeometry(last.locator('.iofxmlresults-modern'));
  assert.deepEqual(geometry.arrows, Array(4).fill('magnetic'));
  assert.match(geometry.caption, /^Magnetic north up \(\d+\.\d°W\)$/);
  assert.deepEqual(await northGeometry(page.locator('.iofxmlresults-modern')), geometry);
  assert.equal(await page.locator('.iofxmlresults-course-warning').count(), 0);
  const expired = /World Magnetic Model .*has expired/i;
  assert.equal(await page.getByText(expired).count(), 0);
  // WordPress also announces notices in a separate screen-reader region.
  const warning = page.getByRole('tabpanel', { name: 'Block' }).getByText(expired);

  // Simulate the UTC boundary only in this test's editor, leaving system time untouched.
  await page.clock.setFixedTime(new Date('2029-12-31T23:59:59Z'));
  const canvas = await editNorthPage(page, 'north-future');
  await canvas.getByText(/2029-12-31/).waitFor();
  await page.getByLabel('Magnetic north up', { exact: true }).waitFor();
  assert.equal(await warning.count(), 0);
  await page.clock.setFixedTime(new Date('2030-01-01T00:00:00Z'));
  await openNorthEditor(page, 'north-future');
  await warning.waitFor();
  assert.match(await warning.innerText(), /update.*WMM/i);
  assert.match(await warning.innerText(), /December 31, 2029/);
  assert.deepEqual(await northGeometry(canvas.locator('.iofxmlresults-modern')), geometry);
  if (process.env.IOF_SCREENSHOTS) {
    await warning.evaluate(node => node.scrollIntoView({ block: 'center' }));
    await page.screenshot({ path: path.join(process.env.IOF_SCREENSHOTS, 'wmm-expired.png') });
  }
});

test('a map grid with one GPS fix keeps its route without a guessed arrow and explains why to editors', async t => {
  const page = await visit(t, 'north-grid');
  const pane = await detail(page, 'Runner Sierra');
  assert.ok(await pane.getByRole('img', { name: 'Course route map for Runner Sierra' }).isVisible());
  assert.equal(await page.locator('[data-north], .iofxmlresults-course-warning').count(), 0);
  assert.equal(await page.getByText(/9\.3°W/).count(), 0);
  const canvas = await editNorthPage(page, 'north-grid');
  await canvas.getByText(/declination.*9\.3°W.*orientation/i).waitFor();
  assert.equal(await canvas.locator('[data-north]').count(), 0);
});

test('privacy defaults, Advanced opt-in and a protected source migration survive reloads', async t => {
  const slug = 'privacy-source';
  const page = await visit(t, slug);
  const view = page.locator('.iofxmlresults-modern');
  const original = await fs.readFile(path.join(root, 'tests/fixture-results.xml'));
  assert.doesNotMatch(await view.innerHTML(), /1000001|iof-download|privacy-legacy\.xml/);
  const canvas = await editNorthPage(page, slug);
  const panel = page.getByRole('tabpanel', { name: 'Block' });
  const advanced = panel.getByRole('button', { name: 'Advanced', exact: true });
  if (await advanced.getAttribute('aria-expanded') !== 'true') await advanced.click();
  const cards = panel.getByLabel('Show SI card numbers', { exact: true });
  const download = panel.getByLabel('Allow sanitized XML download', { exact: true });
  for (const toggle of [cards, download]) assert.equal(await toggle.isChecked(), false);
  await cards.click();
  await canvas.getByText('Card 1000001', { exact: true }).waitFor();
  await download.click();
  await canvas.locator('.iof-download').waitFor();
  if (process.env.IOF_SCREENSHOTS) {
    await download.evaluate(input => input.scrollIntoView({ block: 'center' }));
    await page.screenshot({ path: path.join(process.env.IOF_SCREENSHOTS, 'privacy-options.png') });
  }
  await page.evaluate(() => wp.data.dispatch('core/editor').savePost());
  const saved = await page.evaluate(async id => {
    const post = await wp.apiFetch({ path: '/wp/v2/pages/' + id + '?context=edit' });
    const attrs = wp.blocks.parse(post.content.raw)[0].attributes;
    return wp.apiFetch({ path: '/wp/v2/media/' + attrs.attachmentId });
  }, pages.get(slug));
  const visitor = await visit(t, slug);
  const content = visitor.locator('.iofxmlresults-modern');
  const before = await content.innerHTML();
  assert.match(before, /1000001/);
  const file = visitor.waitForEvent('download');
  await visitor.getByRole('link', { name: 'Download sanitized XML' }).click();
  const body = await fs.readFile(await (await file).path(), 'utf8');
  assert.match(body, /Runner Alpha/);
  assert.doesNotMatch(body, /1000001|ControlCard|StartTime|SplitTime/);
  assert.deepEqual(await (await visitor.request.get(saved.source_url)).body(), original);

  await page.goto(base + '/wp-admin/tools.php?page=iofxmlresults-privacy');
  await page.locator('select[name=source_page]').selectOption(String(pages.get(slug)));
  await page.getByRole('button', { name: 'Review sources' }).click();
  const protect = page.getByRole('button', { name: 'Protect listed sources' });
  await protect.waitFor();
  assert.match(await page.locator('.widefat').innerText(), /privacy-legacy\.xml/);
  await protect.click();
  await page.getByText(/All listed sources were verified/).waitFor();
  assert.equal(await (await visitor.request.get(saved.source_url)).text(), '<PrivateIOFSource/>');
  const backup = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Download original' }).click();
  assert.deepEqual(await fs.readFile(await (await backup).path()), original);
  await page.getByRole('button', { name: 'Clear results caches' }).click();
  await page.getByText(/Results caches cleared/).waitFor();
  await visitor.reload();
  assert.equal(await content.innerHTML(), before);
  const media = await visitor.request.get(base + '/?rest_route=/wp/v2/media/' + saved.id);
  assert.doesNotMatch(await media.text(), /_iofxmlresults_source_v1|1000001|Runner Alpha/);
});

test('an administrator protects a post and recovers its source from Media after deleting the post', async t => {
  const editor = await visit(t, 'fixed');
  await editNorthPage(editor, 'fixed');
  const admin = await editor.context().newPage();
  admin.setDefaultTimeout(8000);
  await admin.goto(base + '/wp-admin/tools.php?page=iofxmlresults-privacy');
  const postId = await admin.getByRole('option', { name: /Legacy results post/ }).getAttribute('value');
  await admin.locator('select[name=source_page]').selectOption(postId);
  await admin.getByRole('button', { name: 'Review sources' }).click();
  const row = admin.locator('.widefat tbody tr').filter({ hasText: 'legacy-post.xml' });
  const id = (await row.locator('td').first().innerText()).split(' ')[0];
  await admin.getByRole('button', { name: 'Protect listed sources' }).click();
  await admin.getByText(/All listed sources were verified/).waitFor();
  await editor.evaluate(id => wp.apiFetch({ path: '/wp/v2/posts/' + id + '?force=true', method: 'DELETE' }), postId);
  const visitor = await visit(t, 'fixed');
  const original = await fs.readFile(path.join(root, 'tests/fixture-results.xml'));
  const edit = base + '/wp-admin/post.php?post=' + id + '&action=edit';
  await admin.goto(edit);
  const direct = admin.getByRole('link', { name: 'Download original', exact: true });
  const url = await direct.getAttribute('href');
  assert.equal((await visitor.request.get(url)).ok(), false);
  const unsigned = new URL(url);
  unsigned.searchParams.delete('_wpnonce');
  assert.equal((await admin.request.get(unsigned.href)).status(), 403);
  const file = admin.waitForEvent('download');
  await direct.click();
  assert.deepEqual(await fs.readFile(await (await file).path()), original);
  await admin.goto(base + '/wp-admin/upload.php?mode=list&s=legacy-post');
  const listLink = admin.getByRole('link', { name: 'Download original', exact: true });
  assert.deepEqual(await (await admin.request.get(await listLink.getAttribute('href'))).body(), original);
});

test('WordPress uploads keep original XML private and reject unrelated files', async t => {
  const page = await visit(t, 'fixed');
  await editNorthPage(page, 'fixed');
  const source = await fs.readFile(path.join(root, 'tests/fixture-results.xml'), 'utf8');
  const result = await page.evaluate(async ({ source, post }) => {
    async function upload(name, data) {
      const body = new FormData();
      body.append('file', new File([data], name, { type: 'application/xml' }));
      return wp.apiFetch({ path: '/wp/v2/media', method: 'POST', body });
    }
    const media = await upload('private-test.xml', source);
    let rejected = false;
    try { await upload('invalid-fixture.xml', '<unrelated/>'); } catch { rejected = true; }
    const preview = await wp.apiFetch({ path: '/wp/v2/block-renderer/iofxmlresults/results', method: 'POST',
      data: { context: 'edit', post_id: post, attributes: { attachmentId: media.id, layout: 'modern' } } });
    return { preview: preview.rendered, url: media.source_url, rejected };
  }, { source, post: pages.get('fixed') });
  assert.equal(result.rejected, true);
  assert.match(result.preview, /Runner Alpha/);
  assert.doesNotMatch(result.preview, /1000001|iof-download/);
  const visitor = await visit(t, 'fixed');
  assert.equal(await (await visitor.request.get(result.url)).text(), '<PrivateIOFSource/>');
});
