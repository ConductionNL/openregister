const {chromium}=require('playwright');
(async()=>{
const b=await chromium.launch();const c=await b.newContext({viewport:{width:1440,height:1000}});const p=await c.newPage();
p.setDefaultTimeout(90000);
await p.goto('http://127.0.0.1:8099/login');
await p.fill('input[name=user]','admin');await p.fill('input[name=password]','admin');await p.click('button[type=submit]');
await p.waitForURL(/apps/);
await p.goto('http://127.0.0.1:8099/index.php/apps/tasks/');
await p.waitForSelector('.task-item, .task-body',{timeout:90000}).catch(e=>console.log('nolist'));
await p.waitForTimeout(3000);
await p.screenshot({path:'real-tasks.png'});
const bp=await c.newPage();
await bp.goto('file:///root/ds/preview/screens/boards/conduction-TaList.html');await bp.waitForTimeout(2500);
await bp.screenshot({path:'board-tasks.png'});
await b.close();})().catch(e=>{console.log('ERR',e.message);process.exit(1)});
