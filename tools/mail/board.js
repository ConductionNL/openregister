const {chromium}=require('playwright');
(async()=>{const b=await chromium.launch();
for(const [n,w,h] of [['MlInbox',1440,1000],['MlPhone',390,844],['MlCompose',1440,1000],['MlSettings',1440,1000],['MlInboxDark',1440,1000],['MlPhoneDark',390,844]]){
const c=await b.newContext({viewport:{width:w,height:h}});const p=await c.newPage();
await p.goto(`file:///root/ds/preview/screens/boards/conduction-${n}.html`);await p.waitForTimeout(2500);
const hh=await p.evaluate(()=>document.querySelector('.sc-board').getBoundingClientRect().height);console.log(n,hh);
await p.screenshot({path:`board-${n}.png`,fullPage:true});await c.close();}
await b.close();})();
