// incl.js <path> <from> <to> [loads]: inclusive CPU time per source module (unminified build), from module markers in the served js
const { chromium } = require('playwright'); const fs = require('fs')
const JSDIR = process.env.JSDIR || '/tmp/js-nomin'
const [path, from, to] = [process.argv[2], Number(process.argv[3]||0), Number(process.argv[4]||5000)]; const loads = Number(process.argv[5]||3)
const markers = new Map()
function modAt(url, line) {
  const f = url.split('/').pop().split('?')[0]; if (!/^openregister/.test(f)) return null
  if (!markers.has(f)) { const arr = []; let lines; try { lines = fs.readFileSync(JSDIR+'/'+f,'utf8').split('\n') } catch { lines = [] }
    lines.forEach((l,i)=>{ const m = l.match(/^;\/\/ (\.\/\S+)/) || l.match(/^\/\*\*\*\/ "(\.\/[^"]+)"/) || l.match(/^\/\/ CONCATENATED MODULE: (\.\/\S+)/); if (m) arr.push([i, m[1]]) }); markers.set(f, arr) }
  const arr = markers.get(f); let lo=0, hi=arr.length-1, r=null; while(lo<=hi){const mid=(lo+hi)>>1; if(arr[mid][0]<=line){r=arr[mid][1];lo=mid+1}else hi=mid-1}
  return r && r.replace(/^\.\/node_modules\//,'').replace(/^@conduction\/nextcloud-vue\/dist\/esm\//,'ncvue/')
}
;(async()=>{
  const b = await chromium.launch(); const c = await b.newContext({ baseURL:'http://localhost:8081', viewport:{width:1920,height:1080} }); const p = await c.newPage()
  await p.goto('/index.php/login'); await p.fill('#user','admin'); await p.fill('#password','admin'); await p.click('button[type=submit]'); await p.waitForURL(/apps/)
  await p.goto(path); await p.waitForTimeout(2000)
  const cdp = await c.newCDPSession(p); await cdp.send('Profiler.enable'); await cdp.send('Profiler.setSamplingInterval',{interval:200})
  const incl = new Map()
  for (let i=0;i<loads;i++){
    await cdp.send('Profiler.start'); await p.goto(path,{waitUntil:'load'}); await p.waitForTimeout(1500)
    const {profile} = await cdp.send('Profiler.stop'); const navStart = await p.evaluate(()=>performance.timeOrigin)
    const nodes = new Map(profile.nodes.map(n=>[n.id,n])); const parent = new Map(); for (const n of profile.nodes) for (const ch of (n.children||[])) parent.set(ch, n.id)
    let t = profile.startTime
    for (let k=0;k<profile.samples.length;k++){ t += profile.timeDeltas[k]; const ms = (t - profile.startTime)/1000; const dt = (profile.timeDeltas[k+1]||0)/1000
      if (ms<from||ms>to) continue; const seen = new Set(); let id = profile.samples[k]
      while (id){ const n = nodes.get(id); const cf = n.callFrame; const m = modAt(cf.url, cf.lineNumber); if (m && !seen.has(m)) { seen.add(m) }
        id = parent.get(id) }
      for (const m of seen) incl.set(m,(incl.get(m)||0)+dt) }
  }
  const rows=[...incl].filter(([m])=>!/^(@vue|vue-router|pinia|@vueuse)/.test(m)).sort((a,b)=>b[1]-a[1]).slice(0, Number(process.env.TOP||45))
  for (const [m,v] of rows) console.log((v/loads).toFixed(1).padStart(7),'ms',m)
  await b.close() })().catch(e=>{console.error(e);process.exit(1)})
