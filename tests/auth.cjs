const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { randomBytes } = require('node:crypto');

(async () => {
  const browser = await chromium.launch({channel:'chrome'});
  try {
    const base = process.env.KUMO_TEST_ORIGIN;
    const context = await browser.newContext({ reducedMotion:'reduce' });
    await context.route(/^https:\/\//, route => route.abort());
    const page = await context.newPage();
    page.setDefaultTimeout(60000);
    page.setDefaultNavigationTimeout(90000);
    const email = 'new-student@example.test';
    const password = 'Ka!' + randomBytes(6).toString('hex') + '7';
    const nextPassword = 'Rw!' + randomBytes(6).toString('hex') + '3';
    function delivery(route) {
      const html = fs.readFileSync(process.env.KUMO_TEST_MAIL_FILE,'utf8');
      const href = html.match(/href="([^"]+)"/)[1];
      assert.ok(href.startsWith(base + route));
      return href;
    }
    async function login(secret) {
      await page.goto(base+'/auth/login.html');
      await page.locator('[name=email]').fill(email);
      await page.locator('[name=password]').fill(secret);
      await Promise.all([page.waitForNavigation(),page.locator('button[type=submit]').click()]);
    }
    await page.goto(base+'/auth/register.html');
    for(const [name,value] of Object.entries({full_name:'Fresh Student',username:'fresh_student',email,password,confirm_password:password})) {
      await page.locator('[name="'+name+'"]').fill(value);
    }
    await page.waitForFunction(()=>Boolean(document.querySelector('input[name=csrf_token]')?.value));
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/Kumo/auth/verify-email.html?sent=1');
    const verify = delivery('/assets/backend/verify_email.php?token=');
    await login(password);
    assert.match(page.url(),/email_unverified/);
    await page.goto(verify);
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/auth/login.html?verified=1');
    await login(password);
    await page.locator('#onboarding-modal.active').waitFor();
    console.log('PASS browser registration, local SMTP receipt, unverified login refusal, email confirmation, verified login and first-use setup under /Kumo');
    const csrf = await page.locator('meta[name=csrf-token]').getAttribute('content');
    const setup = await page.request.post(base+'/assets/backend/setup_sky.php',{
      headers:{'X-CSRF-Token':csrf},data:{stage:'university',institution:'Sample University',major:'Biology',semester:'Spring',academic_year:'2027',classes:['Botany']}
    });
    assert.equal((await setup.json()).success,true);
    await page.reload();
    await page.locator('.tour-tooltip.active').waitFor();
    await page.getByRole('button',{name:'Close tour'}).click();
    assert.match(await page.locator('#cloud-tree').textContent(),/Botany/);
    await page.goto(base+'/auth/reset-password.html');
    await page.locator('[name=email]').fill(email);
    await page.waitForFunction(()=>Boolean(document.querySelector('input[name=csrf_token]')?.value));
    await Promise.all([page.waitForNavigation(),page.locator('button[type=submit]').click()]);
    const reset = delivery('/auth/new-password.php?token=');
    await page.goto(reset);
    await page.locator('[name=password]').fill(nextPassword);
    await page.locator('[name=confirm_password]').fill(nextPassword);
    await Promise.all([page.waitForNavigation(),page.locator('button[type=submit]').click()]);
    assert.match(page.url(),/reset=success/);
    const dashboard=await page.request.get(base+'/Main/homepage.php',{maxRedirects:0});
    assert.match(dashboard.headers().location,/login/);
    await login(nextPassword);
    assert.match(page.url(),/Main\/homepage.php/);
    console.log('PASS academic setup, automatic tour, password reset via local SMTP, previous session invalidation and login with new password');
  } finally { await browser.close(); }
})().catch(error=>{ console.error(String(error).replace(/token=[a-z0-9]+/ig,'token=[redacted]'));process.exitCode=1; });
