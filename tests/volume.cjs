// Local HTTP rendering baseline, with SQL fixture sizes set by run_sharing.py.
const assert = require('node:assert/strict');
const { request } = require('playwright');

(async () => {
  const client = await request.newContext({baseURL:process.env.KUMO_TEST_ORIGIN});
  try {
    const token = (await (await client.get('/assets/backend/csrf_token.php')).json()).csrf_token;
    const login = await client.post('/assets/backend/login.php',{maxRedirects:0,form:{
      csrf_token:token,email:'owner_fixture',password:process.env.KUMO_TEST_PASSWORD
    }});
    assert.match(login.headers().location,/homepage\.php$/);
    for (const route of ['/Main/homepage.php','/Main/calendar.php?month=2026-12']) {
      const times = [];
      let bytes = 0;
      for (let i = 0; i <= 20; i++) {
        const start = performance.now();
        const response = await client.get(route);
        assert.equal(response.status(),200);
        const body = await response.body();
        bytes = body.length;
        if (i) times.push(performance.now()-start);
        await response.dispose();
      }
      times.sort((a,b)=>a-b);
      console.log(route, '20 warm serial requests; median', Math.round((times[9]+times[10])/2),
        'ms; p95',Math.round(times[18]),'ms; final HTML',bytes,'bytes');
    }
  } finally { await client.dispose(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
