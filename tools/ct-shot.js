const {chromium}=require('playwright');
(async()=>{
const b=await chromium.launch();const c=await b.newContext({viewport:{width:1440,height:1000}});const p=await c.newPage();
p.setDefaultTimeout(90000);
await p.goto('http://127.0.0.1:8099/login');
await p.fill('input[name=user]','admin');await p.fill('input[name=password]','admin');await p.click('button[type=submit]');
await p.waitForURL(/apps/);
await p.goto('http://127.0.0.1:8099/index.php/apps/contacts/');
await p.waitForSelector(".app-content-list-item",{timeout:90000}).catch(e=>console.log('nolist'));
await p.waitForTimeout(3000);
await p.screenshot({path:'real-list.png'});
const it=await p.$('.app-content-list-item'); if(it){await it.click();await p.waitForTimeout(3000);}
await p.screenshot({path:'real-contact.png'});
await p.screenshot({path:'real-contact.png'});const bp=await c.newPage();await bp.setViewportSize({width:1440,height:1000});
await bp.goto('file:///root/ds/preview/screens/boards/conduction-CtContact.html');await bp.waitForTimeout(2500);
const h=await bp.evaluate(()=>document.querySelector('.sc-board').getBoundingClientRect().height);console.log('board h',h);
await bp.screenshot({path:'board-contact.png',fullPage:true});
await b.close();})().catch(e=>{console.log('ERR',e.message);process.exit(1)});
