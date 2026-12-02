// metrics.js <runs> <path>...: CDP Performance metrics per warm load (median)
const { chromium } = require('playwright')
;(async()=>{ const runs=Number(process.argv[2]); const b=await chromium.launch(); const c=await b.newContext({baseURL:'http://localhost:8081',viewport:{width:1920,height:1080}}); const p=await c.newPage()
 await p.goto('/index.php/login'); await p.fill('#user','admin'); await p.fill('#password','admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
 const cdp=await c.newCDPSession(p); await cdp.send('Performance.enable')
 const get=async()=>Object.fromEntries((await cdp.send('Performance.getMetrics')).metrics.map(m=>[m.name,m.value]))
 for (const path of process.argv.slice(3)) { await p.goto(path); await p.waitForTimeout(2000); const rows=[]
  for(let i=0;i<runs;i++){ const a=await get(); await p.goto(path,{waitUntil:'load'}); await p.waitForTimeout(1800); const z=await get()
   const d=k=>Math.round((z[k]||0)*1000); rows.push({task:d('TaskDuration'),script:d('ScriptDuration'),recalc:d('RecalcStyleDuration'),layout:d('LayoutDuration'),nodes:z.Nodes}) }
  const med=k=>rows.map(r=>r[k]).sort((x,y)=>x-y)[Math.floor(rows.length/2)]
  console.log(path.padEnd(45), ['task','script','recalc','layout','nodes'].map(k=>k+'='+med(k)).join(' ')) }
 await b.close() })().catch(e=>{console.error(e);process.exit(1)})
