const { chromium } = require('C:/Users/GIGABYTE/AppData/Local/npm-cache/_npx/9833c18b2d85bc59/node_modules/playwright');
const { execFileSync } = require('node:child_process');
const B='http://localhost:8194';
const mg=(js,db='skinsyntax_g4x')=>{const out=execFileSync('docker',['exec','-i','sst-mongo','mongosh','--quiet',db,'--file','/dev/stdin'],{input:`print("@@"+EJSON.stringify((function(){return (${js})})()))`,encoding:'utf8',env:{...process.env,MSYS_NO_PATHCONV:'1'}});return JSON.parse(out.slice(out.lastIndexOf('@@')+2).trim());};
async function open(email, base=B){
  const browser=await chromium.launch({channel:'chrome',headless:true});
  const ctx=await browser.newContext({viewport:{width:1366,height:900},locale:'vi-VN',serviceWorkers:'block'});const p=await ctx.newPage();p.setDefaultTimeout(20000);
  const go=async(r,q='')=>{for(let i=0;i<3;i++){try{return await p.goto(`${base}/index.php?r=${r}${q}`,{waitUntil:'domcontentloaded',timeout:60000});}catch(e){await p.waitForTimeout(1500);}}};
  if(email){await go('dangnhap');
  await p.evaluate(async(email)=>{const f=[...document.querySelectorAll('form')].find((x)=>/xulydangnhap/.test(x.getAttribute('action')||x.outerHTML));const fd=new FormData(f);const em=[...f.querySelectorAll('input')].find((i)=>/email|login|tai|user/i.test(i.name));fd.set(em.name,email);fd.set(f.querySelector('input[type=password]').name,'Abcd@1234');await fetch('/index.php?r=xulydangnhap',{method:'POST',body:fd,credentials:'same-origin'});},email);}
  return {browser,ctx,p,go};
}
const txt=async(p)=>(await p.innerText('body')).replace(/\s+/g,' ').trim();
module.exports={open,mg,txt,B};
const {execFileSync:_ex}=require('node:child_process');
module.exports.flushx=()=>{_ex('docker',['exec','sst-redis','redis-cli','-n','5','FLUSHDB']);_ex('docker',['exec','sst-g4x','sh','-c','rm -rf /tmp/skinsyntax-query-cache/*']);};
module.exports.bad=(c,src='san_pham')=>{module.exports.mg(`db.getCollection('${c}').drop()`);module.exports.mg(`db.createView('${c}','${src}',[{$addFields:{boom:{$divide:[1,{$subtract:[1,1]}]}}}])`);};
module.exports.restore=(c)=>{module.exports.mg(`db.getCollection('${c}').drop()`);_ex('docker',['exec','-i','sst-mongo','mongosh','--quiet','skinsyntax','--file','/dev/stdin'],{input:`db.${c}.aggregate([{$out:{db:'skinsyntax_g4x',coll:'${c}'}}]).toArray()`,encoding:'utf8'});module.exports.flushx();};
module.exports.run=(stmts)=>module.exports.mg(`(function(){${stmts};return 1})()`);
