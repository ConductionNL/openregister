// usage: node replay.js <path> [n] -> each API request of the page re-sent alone, n times, median ms
const { chromium } = require('playwright');
(async () => {
  const base = 'http://localhost:8081'; const path = process.argv[2]; const n = +(process.argv[3] || 9);
  const filt = process.env.FILTER ? new RegExp(process.env.FILTER) : null;
  const b = await chromium.launch(); const ctx = await b.newContext({ viewport: { width: 1920, height: 1080 } });
  const p = await ctx.newPage();
  await p.goto(base + '/login'); await p.fill('#user', 'admin'); await p.fill('#password', 'admin');
  await Promise.all([p.waitForNavigation(), p.click('button[type=submit]')]);
  let reqs = [];
  p.on('request', r => { const u = r.url(); if ((r.resourceType()==='fetch'||r.resourceType()==='xhr') && !/heartbeat/.test(u)) reqs.push({ m: r.method(), u: u.replace(base, ''), body: r.postData(), h: r.headers() }); });
  await p.goto(base + path); await p.waitForLoadState('networkidle'); reqs = [];
  await p.goto(base + path); await p.waitForLoadState('networkidle');
  await p.waitForTimeout(500);
  const seen = new Set();
  for (const r of reqs) {
    const key = r.m + r.u + (r.body||''); if (seen.has(key)) continue; seen.add(key);
    if (filt && !filt.test(r.u)) continue;
    const ts = await p.evaluate(async ({ r, n }) => {
      const out = [];
      for (let i = 0; i < n + 1; i++) {
        const t0 = performance.now();
        const res = await fetch(r.u, { method: r.m, body: r.body || undefined, headers: { 'Content-Type': 'application/json', 'requesttoken': OC.requestToken, 'OCS-APIREQUEST': 'true', 'Accept': 'application/json' } });
        await res.text(); if (i) out.push(performance.now() - t0);
      }
      out.sort((a, b) => a - b); return out[Math.floor(out.length / 2)];
    }, { r, n });
    console.log(Math.round(ts) + 'ms', r.m, r.u.slice(0, 150), r.body ? r.body.length + 'B body' : '');
  }
  await b.close();
})();
