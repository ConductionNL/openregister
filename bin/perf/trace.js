// trace.js <runs> <path>...: main-thread self time by trace event name per warm load (median over runs)
const { chromium } = require('playwright')
;(async()=>{ const runs=Number(process.argv[2]); const b=await chromium.launch(); const c=await b.newContext({baseURL:'http://localhost:8081',viewport:{width:1920,height:1080}}); const p=await c.newPage()
 await p.goto('/index.php/login'); await p.fill('#user','admin'); await p.fill('#password','admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
 for (const path of process.argv.slice(3)) { await p.goto(path); await p.waitForTimeout(2000); const per=[]
  for (let i=0;i<runs;i++){ await b.startTracing(p,{categories:['devtools.timeline','v8','disabled-by-default-devtools.timeline']}); await p.goto(path,{waitUntil:'load'}); await p.waitForTimeout(1500)
   const buf=await b.stopTracing(); const ev=JSON.parse(buf.toString()).traceEvents
   const nav=ev.find(e=>e.name==='TracingStartedInBrowser'); 
   // renderer main thread = thread with most 'RunTask' X events for the page pid of CrRendererMain
   const tn=ev.filter(e=>e.name==='thread_name'&&e.args&&e.args.name==='CrRendererMain'); const counts=new Map()
   for(const t of tn){ const k=t.pid+':'+t.tid; counts.set(k, ev.filter(e=>e.pid===t.pid&&e.tid===t.tid&&e.ph==='X').length) }
   const [main]=[...counts].sort((a,b)=>b[1]-a[1])[0][0].split(':').map(Number)
   const key=[...counts].sort((a,b)=>b[1]-a[1])[0][0]; const [pid,tid]=key.split(':').map(Number)
   const xs=ev.filter(e=>e.pid===pid&&e.tid===tid&&e.ph==='X'&&e.dur).sort((a,b)=>a.ts-b.ts||b.dur-a.dur)
   // self time: subtract children (nested by ts/dur)
   const self=new Map(); const stack=[]
   for(const e of xs){ while(stack.length&&stack[stack.length-1].end<=e.ts) stack.pop(); const par=stack[stack.length-1]; if(par){ self.set(par.name,(self.get(par.name)||0)-e.dur) } self.set(e.name,(self.get(e.name)||0)+e.dur); stack.push({name:e.name,end:e.ts+e.dur}) }
   per.push(self) }
  const names=new Set(per.flatMap(m=>[...m.keys()])); const rows=[]
  for(const n of names){ const v=per.map(m=>(m.get(n)||0)/1000).sort((a,b)=>a-b)[Math.floor(per.length/2)]; if(v>=4) rows.push([n,v]) }
  rows.sort((a,b)=>b[1]-a[1]); console.log('\n'+path+'  total self '+Math.round(rows.reduce((s,r)=>s+r[1],0))); for(const [n,v] of rows.slice(0,18)) console.log(v.toFixed(0).padStart(6),n) }
 await b.close() })().catch(e=>{console.error(e);process.exit(1)})
