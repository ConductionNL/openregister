// scripts.js <path>...: JS files (decoded bytes) a warm load of each page fetches
const { chromium } = require('playwright')
;(async () => {
  const b = await chromium.launch(); const c = await b.newContext({ baseURL: 'http://localhost:8081', viewport: { width: 1920, height: 1080 } })
  const p = await c.newPage(); await p.goto('/index.php/login'); await p.fill('#user','admin'); await p.fill('#password','admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
  for (const path of process.argv.slice(2)) {
    await p.goto(path); await p.waitForTimeout(2500)
    const rows = await p.evaluate(() => performance.getEntriesByType('resource').filter(e => /\.m?js(\?|$)/.test(e.name)).map(e => [e.decodedBodySize, Math.round(e.startTime), e.name.split('/').pop().split('?')[0]]))
    rows.sort((a,b)=>b[0]-a[0]); const tot = rows.reduce((s,r)=>s+r[0],0)
    console.log(`\n${path} ${rows.length} files ${(tot/1e6).toFixed(2)} MB`)
    for (const r of rows.filter(r=>/openregister/.test(r[2])).slice(0,25)) console.log(String(r[0]).padStart(9), String(r[1]).padStart(5), r[2])
  }
  await b.close()
})()
