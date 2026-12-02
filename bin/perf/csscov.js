// csscov.js <path>...: rule usage of OR's linked nextcloud-vue.css per page; writes used-rule ranges union to /tmp/ncv-used.json
const { chromium } = require('playwright'); const fs=require('fs')
;(async()=>{ const b=await chromium.launch(); const c=await b.newContext({baseURL:'http://localhost:8081',viewport:{width:1920,height:1080}}); const p=await c.newPage()
 await p.goto('/index.php/login'); await p.fill('#user','admin'); await p.fill('#password','admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
 const all=[]
 for (const path of process.argv.slice(2)) { await p.goto("about:blank"); await p.coverage.startCSSCoverage({resetOnNavigation:true}); await p.goto(path,{waitUntil:'load'}); await p.waitForTimeout(2500)
  const cov=await p.coverage.stopCSSCoverage(); const e=cov.find(x=>/nextcloud-vue\.css/.test(x.url)); if(!e){console.log(path,'no sheet');continue}
  const used=e.ranges.reduce((s,r)=>s+r.end-r.start,0); console.log(path.padEnd(50), 'used', used, 'of', e.text.length, (100*used/e.text.length).toFixed(1)+'%'); all.push(...e.ranges) }
 fs.writeFileSync('/tmp/ncv-used.json', JSON.stringify(all)); await b.close() })().catch(e=>{console.error(e);process.exit(1)})
