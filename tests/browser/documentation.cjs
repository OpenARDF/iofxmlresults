// Run the same visitor checks against the source checkout and the installed ZIP.
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');
const path = require('node:path');

async function checkDirectorGuide(page) {
  const doc = page.locator('.iofxmlresults-doc');
  assert.match(await doc.locator('h1').innerText(), /Event Director/);
  const archive = await doc.getByRole('link', { name: 'Download the practice files' }).getAttribute('href');
  const url = new URL(archive, page.url());
  assert.equal(url.origin, new URL(page.url()).origin);
  const download = await page.request.get(url.href);
  assert.equal(download.status(), 200, url.href);
  const expected = await fs.readFile(path.resolve(__dirname, '../../docs/examples/practice-files.zip'));
  assert.ok((await download.body()).equals(expected), 'The link serves this release’s practice ZIP');

  const images = await doc.locator('img').evaluateAll(nodes => nodes.map(img => img.src));
  assert.ok(images.length >= 4);
  for (const image of images) {
    assert.equal(new URL(image).origin, url.origin);
    const response = await page.request.get(image);
    assert.equal(response.status(), 200, image);
    assert.match(response.headers()['content-type'], /^image\//);
  }
  assert.equal(await doc.locator('a[href="https://wordpress.org/documentation/article/media-library-screen/"]').count(), 1);
  assert.ok(await doc.locator('a[href="#post-your-results"]').count());
  assert.deepEqual(await doc.locator('a[href^="#"]').evaluateAll(links =>
    links.filter(a => !document.getElementById(a.hash.slice(1))).map(a => a.hash)), []);

  // The target must be rendered on this WordPress page, including its section, even with plain permalinks.
  const original = new URL(page.url());
  await doc.locator('a[href$="#maintain-magnetic-north"]').click();
  await page.waitForURL('**#maintain-magnetic-north');
  const target = new URL(page.url());
  assert.equal(target.origin + target.pathname, original.origin + original.pathname);
  assert.equal(target.searchParams.get('page_id'), original.searchParams.get('page_id'));
  assert.match(await doc.locator('h1').innerText(), /WordPress Administrator/);
  assert.equal(await doc.locator('#maintain-magnetic-north').count(), 1);
}

module.exports = { checkDirectorGuide };
