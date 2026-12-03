// Run through run_sharing.py against its disposable database and loopback server.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({ channel: 'chrome', headless: true });
  const origin = process.env.KUMO_TEST_ORIGIN;
  const url = path => new URL(path, origin).href;
  async function login(username) {
    const context = await browser.newContext();
    const page = await context.newPage();
    page.setDefaultTimeout(60000);
    page.setDefaultNavigationTimeout(90000);
    const token = (await (await context.request.get(url('/assets/backend/csrf_token.php'))).json()).csrf_token;
    const loginResponse = await context.request.post(url('/assets/backend/login.php'), {
      form: { csrf_token: token, email: username, password: process.env.KUMO_TEST_PASSWORD },
      maxRedirects: 0
    });
    assert.match(loginResponse.headers().location, /homepage\.php$/);
    return page;
  }
  async function open(page, path) {
    return page.goto(url(path), { waitUntil: 'domcontentloaded' });
  }
  try {
    const owner = await login('owner_fixture');
    const reader = await login('reader_fixture');
    // Use the local app normally. Remote editor dependencies are unnecessary for
    // the permission decision and are tested separately from the save handler.
    for (const page of [owner, reader]) {
      await page.route(/^https:\/\//, route => route.abort());
    }
    const note = '/Main/note_editor.php?note_id=1';
    const inbox = '/Main/shared_notes.php';
    await owner.addInitScript(() => {
      localStorage.setItem('kumoOnboardingComplete', '1');
      localStorage.setItem('kumoTourComplete', '1');
    });
    await open(owner, '/Main/homepage.php');
    await owner.getByRole('button', { name: 'Skip setup', exact: true }).click();
    await owner.locator('.tour-tooltip.active').waitFor();
    const completion = owner.waitForResponse(response => response.url().endsWith('/complete_tour.php'));
    await owner.getByRole('button', { name: 'Close tour' }).click();
    assert.equal((await completion).status(), 200);
    await owner.reload();
    assert.equal(await owner.locator('#onboarding-modal.active').count(), 0);
    console.log('PASS first-use setup and tour despite old browser flags; dismissal persisted');
    assert.equal((await open(reader, note)).status(), 404);
    await open(owner, note);
    await owner.getByRole('link', { name: 'Share', exact: true }).click();
    await owner.getByLabel('Kumo username').fill('reader_fixture');
    await owner.getByRole('button', { name: 'Send invitation' }).click();
    await open(reader, inbox);
    assert.equal(await reader.getByText('Invitation pending', { exact: false }).count(), 1);
    assert.equal((await open(reader, note)).status(), 404);
    await open(reader, inbox);
    await reader.getByRole('button', { name: 'Decline' }).click();
    assert.equal(await reader.getByRole('button', { name: 'Accept' }).count(), 0);
    await owner.getByLabel('Kumo username').fill('reader_fixture');
    await owner.getByRole('button', { name: 'Send invitation' }).click();
    await open(reader, inbox);
    await reader.getByRole('button', { name: 'Accept' }).click();
    if (process.env.KUMO_TEST_SCREENSHOTS) {
      const path = require('node:path');
      await owner.reload();
      await owner.screenshot({ path: path.join(process.env.KUMO_TEST_SCREENSHOTS, 'sharing-owner.png') });
      await reader.setViewportSize({ width: 390, height: 844 });
      await reader.screenshot({ path: path.join(process.env.KUMO_TEST_SCREENSHOTS, 'sharing-inbox-mobile.png') });
      assert.ok(await reader.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    }
    await reader.getByRole('link', { name: 'Open note' }).click();
    assert.equal(await reader.getByText('Original paragraph', { exact: true }).count(), 1);
    assert.equal(await reader.getByRole('button', { name: 'Save note' }).count(), 0);
    async function save(page, revision, content) {
      const token = (await (await page.request.get(url('/assets/backend/csrf_token.php'))).json()).csrf_token;
      return page.request.post(url('/assets/backend/save_note.php'), {
        form: { cloud_id: 1, note_id: 1, csrf_token: token, revision, title: 'Field notes', content }, maxRedirects: 0
      });
    }
    assert.equal((await save(reader, 1, 'viewer draft')).status(), 409);
    assert.equal((await open(reader, inbox + '?manage=1')).status(), 404);
    await owner.reload();
    await owner.getByLabel('Access for reader_fixture').selectOption('editor');
    await owner.getByRole('button', { name: 'Update access' }).click();
    await open(reader, note);
    await reader.getByRole('textbox', { name: 'Note content' }).fill('New paragraph');
    await reader.getByRole('button', { name: 'Save note' }).click();
    assert.match(reader.url(), /saved=1/);
    const conflict = await save(owner, 1, 'Recoverable draft');
    assert.equal(conflict.status(), 409);
    assert.match(await conflict.text(), /Recoverable draft/);
    await open(reader, note);
    assert.equal(await reader.getByText('New paragraph', { exact: true }).count(), 1);
    assert.equal((await open(reader, '/Main/note_editor.php?note_id=2')).status(), 404);
    await owner.getByRole('button', { name: 'Revoke' }).click();
    assert.equal((await open(reader, note)).status(), 404);
    assert.equal((await save(reader, 2, 'Revoked draft')).status(), 409);
    console.log('PASS private isolation, pending isolation, decline, reinvite, accept, view, viewer save denial, owner-only management, promotion, editor save, stale draft recovery, sibling isolation and revocation');
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
