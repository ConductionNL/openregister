// node capture.js <path> <url-regex> -> prints the matching request body (json) of a warm load
const { chromium } = require('playwright');
(async () => {
  const base = 'http://localhost:8081';
  const b = await chromium.launch(); const ctx = await b.newContext(); const p = await ctx.newPage();
  await p.goto(base + '/login'); await p.fill('#user', 'admin'); await p.fill('#password', 'admin');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  const re = new RegExp(process.argv[3]); const out = [];
  p.on('request', r => { if (re.test(r.url())) out.push({ m: r.method(), u: r.url().replace(base, ''), body: r.postData() }); });
  await p.goto(base + process.argv[2]); await p.waitForLoadState('networkidle');
  const cookies = await ctx.cookies(); const tok = await p.evaluate(() => OC.requestToken);
  console.log(JSON.stringify({ out, cookie: cookies.map(c => c.name + '=' + c.value).join('; '), tok }));
  await b.close();
})();
