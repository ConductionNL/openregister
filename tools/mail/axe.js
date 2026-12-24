const {chromium}=require('playwright');const fs=require('fs');
const axe=fs.readFileSync('/root/tq/node_modules/axe-core/axe.min.js','utf8');
(async()=>{const b=await chromium.launch();const c=await b.newContext({viewport:{width:1440,height:1000}});const p=await c.newPage();
await p.goto('http://127.0.0.1:8099/login');await p.fill('input[name=user]','admin');await p.fill('input[name=password]','admin');await p.click('button[type=submit]');await p.waitForURL(/apps/);
for(const u of ['/index.php/settings/user','/index.php/settings/user/security','/index.php/settings/user/theming']){
await p.goto('http://127.0.0.1:8099'+u);await p.waitForTimeout(3500);await p.evaluate(axe);
const r=await p.evaluate(()=>axe.run(document,{runOnly:['wcag2a','wcag2aa','wcag21aa','wcag22aa']}));
console.log(u,'violations:',r.violations.map(v=>v.id+'('+v.nodes.length+')'+(v.id==='color-contrast'?v.nodes.slice(0,3).map(n=>n.target[0]).join('|'):'')).join(', ')||'none');}
await b.close();})();
