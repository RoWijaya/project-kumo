// Exercise a clean, disposable schema through the same PHP routes used by Kumo.
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

(async () => {
  const browser = await chromium.launch({channel:'chrome'});
  const origin = process.env.KUMO_TEST_ORIGIN;
  const url = route => new URL(route, origin).href;
  async function signIn(username) {
    const context = await browser.newContext({reducedMotion:'reduce'});
    await context.route(/^https:\/\//, route => route.abort());
    const request = context.request;
    async function token() {
      return (await (await request.get(url('/assets/backend/csrf_token.php'))).json()).csrf_token;
    }
    const login = await request.post(url('/assets/backend/login.php'), {
      form: {email:username,password:process.env.KUMO_TEST_PASSWORD,csrf_token:await token()},maxRedirects:0
    });
    assert.match(login.headers().location, /homepage\.php$/);
    const csrf = await token();
    const post = (endpoint, form) => request.post(url(endpoint), {form:{csrf_token:csrf,...form},maxRedirects:0});
    const page = await context.newPage();
    page.setDefaultTimeout(60000);
    page.setDefaultNavigationTimeout(90000);
    page.on('dialog', dialog => dialog.accept());
    return {context,page,post,csrf,request};
  }
  try {
    const owner = await signIn('owner_fixture');
    const other = await signIn('reader_fixture');
    const {page,post,request,csrf} = owner;
    const workSetup = await other.request.post(url('/assets/backend/setup_sky.php'), {
      headers: {'X-CSRF-Token': other.csrf},
      data: {stage:'work', industry:'Design', occupation:'Designer', responsibilities:['Client reviews']}
    });
    assert.equal((await workSetup.json()).success,true);
    assert.match(await (await other.request.get(url('/Main/homepage.php'))).text(),/Client reviews/);
    const get = route => page.goto(url(route), {waitUntil:'domcontentloaded'});
    const tokenHeaders = {'X-CSRF-Token':csrf};
    assert.equal((await request.post(url('/assets/backend/setup_sky.php'), {headers:tokenHeaders,data:{stage:'skip'}})).status(),200);
    assert.equal((await post('/assets/backend/complete_tour.php',{})).status(),200);
    const create = await post('/assets/backend/create_cloud.php',{name:'Lab notebook',location:'root'});
    assert.equal(create.status(),201);
    const cloud = (await create.json()).id;
    const home = '/Main/homepage.php?cloud_id=' + cloud;
    const manage = '/Main/manage_cloud.php?id=' + cloud;
    await get(home);
    await page.getByRole('link',{name:'Manage Cloud'}).click();
    await page.getByLabel('Cloud name').fill('Field biology');
    await page.getByLabel('Cloud color').selectOption('purple');
    await page.getByRole('button',{name:'Save changes'}).click();
    await page.getByRole('heading',{name:'Field biology',exact:true}).waitFor();
    await get('/Main/homepage.php');
    assert.equal(await page.locator('.cloud-card-item').filter({hasText:'Field biology'}).getAttribute('data-color'),'purple');
    await get(home);
    assert.equal((await other.request.get(url(manage))).status(),404);
    console.log('PASS create, rename and isolate Cloud');
    await page.getByRole('link',{name:/New note/}).click();
    await page.getByLabel('Note title').fill('Microscope setup');
    await page.getByRole('textbox',{name:'Note content'}).fill('Step one');
    await page.getByRole('button',{name:'Save note'}).click();
    await page.getByLabel('Note title').fill('Microscope calibration');
    await page.getByRole('button',{name:'Save note'}).click();
    await get(home+'#notebook');
    await page.getByRole('searchbox',{name:'Search note titles'}).fill('calibration');
    await page.getByRole('search',{name:'Find a note'}).getByRole('button').click();
    await page.locator('.cloud-note-link').filter({hasText:'Microscope calibration'}).click();
    assert.equal(await page.getByRole('textbox',{name:'Note content'}).innerText(),'Step one');
    assert.equal((await post(manage,{action:'delete',confirm:'yes'})).status(),422);
    await page.getByRole('button',{name:'Delete',exact:true}).click();
    assert.equal(await page.locator('.cloud-note-link').count(),0);
    console.log('PASS private note create, edit, search, reopen and delete; occupied Cloud deletion refused');
    const add = page.locator('.task-add-form');
    await add.locator('[name=title]').fill('Prepare lab report');
    await add.getByLabel('Task due date').fill('2026-12-08');
    await add.getByRole('button',{name:'Add Task'}).click();
    const row = page.locator('.task-list .task-row').first();
    await row.getByLabel('Task title').fill('Submit lab report');
    await row.getByRole('button',{name:'Save',exact:true}).click();
    await get('/Main/calendar.php?month=2026-12');
    await page.getByRole('link',{name:'Submit lab report'}).waitFor();
    await page.getByRole('link',{name:'Final exams'}).waitFor();
    await page.getByRole('link',{name:'Next month'}).click();
    await page.getByRole('heading',{name:'January 2027'}).waitFor();
    await page.getByRole('link',{name:'Final exams'}).waitFor();
    assert.equal(await page.getByRole('link',{name:'Submit lab report'}).count(),0);
    await page.getByRole('link',{name:'Previous month'}).click();
    for(const width of [1280,768,390]){
      await page.setViewportSize({width,height:844});
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
      if (process.env.KUMO_TEST_SCREENSHOTS) {
        await page.screenshot({path:path.join(process.env.KUMO_TEST_SCREENSHOTS,'calendar-'+width+'.png')});
      }
    }
    const foreign = await other.request.get(url('/Main/calendar.php?month=2026-12'));
    assert.doesNotMatch(await foreign.text(),/Submit lab report|Final exams/);
    await page.getByRole('link',{name:'Submit lab report'}).click();
    assert.match(page.url(),/#task-\d+$/);
    assert.equal(await page.locator(':target .task-label').innerText(),'Submit lab report');
    await Promise.all([page.waitForNavigation(),row.getByRole('checkbox').click()]);
    await page.getByRole('link',{name:'Completed',exact:true}).click();
    assert.ok(await row.getByRole('checkbox').isChecked());
    await Promise.all([page.waitForNavigation(),row.getByRole('checkbox').click()]);
    assert.equal(await row.getByRole('checkbox').isChecked(),false);
    await row.getByRole('button',{name:/Delete/}).click();
    assert.equal(await page.locator('.task-list .task-row').count(),0);
    await get(manage);
    await page.getByRole('checkbox').check();
    await page.getByRole('button',{name:'Delete Cloud'}).click();
    assert.equal((await request.get(url(manage))).status(),404);
    console.log('PASS month and year navigation, academic range, linked deadlines, task CRUD, complete/reopen and empty Cloud deletion');
    await page.setViewportSize({width:1280,height:844});
    await get('/Main/homepage.php');
    await page.getByRole('button',{name:'Arrange Your Sky'}).click();
    const editor=page.locator('#sky-editor');
    await editor.locator('[data-add-widget=clock]').click();
    await editor.locator('[data-add-widget=tasks]').click();
    await editor.locator('[data-index="1"]').dragTo(editor.locator('[data-index="0"]'));
    assert.match(await editor.locator('[data-index="0"]').innerText(),/Tasks/);
    await page.setViewportSize({width:390,height:844});
    await editor.locator('[aria-label="Move Clock up"]').click();
    assert.match(await editor.locator('[data-index="0"]').innerText(),/Clock/);
    await editor.locator('[aria-label="Move Tasks up"]').click();
    await editor.locator('[data-size]').first().selectOption('wide');
    await page.route('**/save_widgets.php',route=>route.abort(),{times:1});
    await editor.locator('#sky-save').click();
    await page.waitForFunction(()=>!document.querySelector('#sky-save').disabled);
    assert.equal(await editor.locator('[data-index]').count(),2);
    assert.equal(await editor.locator('[data-size]').first().inputValue(),'wide');
    assert.match(await page.locator('#sky-save-status').innerText(),/fetch|network|try again/i);
    await Promise.all([page.waitForNavigation(),editor.locator('#sky-save').click()]);
    const pref=await post('/assets/backend/save_preferences.php',{theme:'dark',show_clouds:1,first_section:'clouds'});
    assert.equal(pref.status(),200);
    const profile=await post('/assets/backend/update_profile.php',{full_name:'Workspace Reviewer'});
    assert.equal(profile.status(),200);
    const fresh=await signIn('owner_fixture');
    await fresh.page.goto(url('/Main/homepage.php'));
    const widgets=fresh.page.locator('.sky-widgets article');
    assert.equal(await widgets.count(),2);
    assert.match(await widgets.first().getAttribute('class'),/sky-size-wide/);
    assert.match(await widgets.first().innerText(),/Tasks/i);
    const otherHome = await other.request.get(url('/Main/homepage.php'));
    assert.doesNotMatch(await otherHome.text(),/<section class="sky-widgets"/);
    assert.equal(await fresh.page.locator('meta[name=kumo-theme]').getAttribute('content'),'dark');
    assert.equal(await fresh.page.locator('.user-display-name').innerText(),'Workspace Reviewer');
    await fresh.page.getByRole('button',{name:'Arrange Your Sky'}).click();
    await fresh.page.locator('#sky-reset').click();
    await Promise.all([fresh.page.waitForNavigation(),fresh.page.locator('#sky-save').click()]);
    assert.equal(await fresh.page.locator('.sky-widgets article').count(),0);
    assert.equal(await fresh.page.locator('meta[name=kumo-theme]').getAttribute('content'),'dark');
    console.log('PASS widget add, move, size, save, fresh login and restore with retained appearance');
  } finally {
    await browser.close();
  }
})().catch(error=>{console.error(error);process.exitCode=1;});
