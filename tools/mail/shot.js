const {chromium}=require('playwright');
const theme=process.argv[2]||'light';
(async()=>{
const b=await chromium.launch();
const pages=[['Personal','/index.php/settings/user'],['Security','/index.php/settings/user/security'],['Appearance','/index.php/settings/user/theming']];
for(const phone of [false,true]){
const c=await b.newContext({viewport:phone?{width:390,height:844}:{width:1440,height:1000}});const p=await c.newPage();p.setDefaultTimeout(60000);
await p.goto('http://127.0.0.1:8099/login');
await p.fill('input[name=user]','admin');await p.fill('input[name=password]','admin');await p.click('button[type=submit]');await p.waitForURL(/apps/);
for(const [n,u] of (phone?[pages[0]]:pages)){
 await p.goto('http://127.0.0.1:8099'+u);await p.waitForTimeout(4000);
 await p.screenshot({path:`real-${phone?'Phone':n}-${theme}.png`});
}
await c.close();}
await b.close();})().catch(e=>{console.log('ERR',e.message);process.exit(1)});
