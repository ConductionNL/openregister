// hidden.js <path>...: elements built but display:none (per topmost hidden subtree), on warm OR pages; descends through display:contents.
// hidden.js <path>...: elements built but not rendered (no client rects), grouped by their nearest component-ish root
const { chromium } = require('playwright')
;(async () => { const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1920, height: 1080 } }); const p = await c.newPage()
 await p.goto('http://localhost:8081/index.php/login'); await p.fill('#user', 'admin'); await p.fill('#password', 'admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
 for (const path of process.argv.slice(2)) { await p.goto('http://localhost:8081' + path); await p.waitForTimeout(2500)
  const r = await p.evaluate(() => {
   const root = document.querySelector('#content-vue') || document.body
   const all = [...root.getElementsByTagName('*')]
   // topmost hidden elements: hidden themselves, parent visible
   const shown = (e) => e.getClientRects().length > 0 || getComputedStyle(e).display === 'contents'
   const vis = (e) => { for (let x = e; x && x !== root.parentElement; x = x.parentElement) { if (getComputedStyle(x).display === 'none') return false } return true }
   const tops = all.filter((e) => getComputedStyle(e).display !== 'contents' && !vis(e) && e.parentElement && vis(e.parentElement) && !['SCRIPT','STYLE','TEMPLATE','svg','path'].includes(e.tagName))
   const rows = tops.map((e) => ({ n: e.getElementsByTagName('*').length + 1, d: e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') + (e.className && typeof e.className === 'string' ? '.' + e.className.trim().split(/\s+/).slice(0, 2).join('.') : '') + (e.dataset.testid ? '[' + e.dataset.testid + ']' : '') }))
   rows.sort((a, b) => b.n - a.n)
   return { total: all.length, hidden: all.filter((e) => !vis(e)).length, top: rows.slice(0, 12) } })
  console.log(`\n${path} total=${r.total} hidden=${r.hidden}`); r.top.forEach((x) => console.log(String(x.n).padStart(5), x.d.slice(0, 120))) }
 await b.close() })()
