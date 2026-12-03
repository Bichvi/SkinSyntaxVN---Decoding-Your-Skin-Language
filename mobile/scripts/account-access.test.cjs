/* global __dirname */
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { runInNewContext } = require('node:vm');
const test = require('node:test');
const ts = require('typescript');

function load(relative, require, extra = {}) {
  const file = join(__dirname, '..', relative), exports = {};
  const code = ts.transpileModule(readFileSync(file, 'utf8'), {compilerOptions:{module:ts.ModuleKind.CommonJS}}).outputText;
  runInNewContext(code, {exports, require, URL, URLSearchParams, Request, Response, Headers, AbortController, AbortSignal,
    setTimeout, clearTimeout, ...extra}, {filename:file});
  return exports;
}
const ok = payload => Response.json(payload);
function bff(fetch) {
  return load('app/api/mobile+api.ts', () => ({routes:{mobileApi:'mobile_api'},buildApiUrl:()=> 'http://fixture.invalid/index.php?r=mobile_api'}), {fetch});
}
const webRequest = (action, method='GET', cookie='') => new Request('http://mobile.fixture/api/mobile?action='+action, {
  method,headers:{origin:'http://mobile.fixture',...(cookie?{cookie:'ss_mobile_session='+cookie}:{}),...(method==='POST'?{'content-type':'application/json'}:{})},...(method==='POST'?{body:'{}'}:{}),
});
test('Mobile web BFF removes bearer from JSON and keeps HttpOnly login cookie',async()=>{
  const token='a'.repeat(43), route=bff(async()=>ok({ok:true,token,user:{id:'fixture'}}));
  const response=await route.POST(webRequest('auth.login','POST'));
  assert.equal(response.status,200);assert.equal((await response.json()).token,undefined);
  assert.match(response.headers.get('set-cookie'),/HttpOnly; SameSite=Strict/);
});
test('Mobile web BFF expires revoked bearer cookie and preserves backend denial',async()=>{
  let forwarded='';const route=bff(async(_url,options)=>{forwarded=options.headers.Authorization;return Response.json({ok:false,code:'authentication_required'},{status:401});});
  const response=await route.GET(webRequest('auth.me','GET','a'.repeat(43)));
  assert.equal(forwarded,'Bearer '+'a'.repeat(43));assert.equal(response.status,401);
  assert.match(response.headers.get('set-cookie'),/Max-Age=0/);
});
test('Mobile web disabled login cannot issue cookie; normal account response remains intact',async()=>{
  const denied=await bff(async()=>Response.json({ok:false,code:'account_disabled'},{status:403})).POST(webRequest('auth.login','POST'));
  assert.equal(denied.status,403);assert.equal(denied.headers.get('set-cookie'),null);
  const normal=await bff(async()=>ok({ok:true,user:{id:'normal'}})).GET(webRequest('auth.me','GET','b'.repeat(43)));
  assert.equal(normal.status,200);assert.equal((await normal.json()).user.id,'normal');assert.equal(normal.headers.get('set-cookie'),null);
});
test('Native Mobile API dispatches revoked-token 401 and supports secure token cleanup',async()=>{
  let saved=null, deleted=0, revoked=0, authorization='';
  const store={setItemAsync:async(_k,v)=>{saved=v;},getItemAsync:async()=>saved,deleteItemAsync:async()=>{saved=null;deleted++;}};
  const api=load('src/services/mobileApi.ts',id=>id==='expo-secure-store'?store:id==='react-native'?{Platform:{OS:'android'}}:{routes:{mobileApi:'mobile_api'},buildApiUrl:()=> 'http://fixture.invalid/index.php'},
    {fetch:async(_url,opts)=>{authorization=opts.headers.Authorization;return Response.json({ok:false,code:'authentication_required'},{status:401});}});
  await api.persistAccessToken('fixture-bearer');
  api.subscribeToUnauthorized(()=>{revoked++;void api.forgetAccessToken();});
  await assert.rejects(api.mobileApiRequest('auth.me'),e=>e.status===401);
  assert.equal(authorization,'Bearer fixture-bearer');assert.equal(revoked,1);assert.equal(deleted,1);assert.equal(saved,null);
});
test('Native Mobile disabled login keeps 403 distinct from existing-session revocation',async()=>{
  let revoked=0;
  const api=load('src/services/mobileApi.ts',id=>id==='react-native'?{Platform:{OS:'android'}}:id==='expo-secure-store'?{}:{routes:{mobileApi:'mobile_api'},buildApiUrl:()=> 'http://fixture.invalid/index.php'},
    {fetch:async()=>Response.json({ok:false,code:'account_disabled'},{status:403})});
  api.subscribeToUnauthorized(()=>revoked++);
  await assert.rejects(api.mobileApiRequest('auth.login',{method:'POST',body:{email:'fixture@example.test',password:'synthetic'},token:null}),e=>e.status===403&&e.code==='account_disabled');
  assert.equal(revoked,0);
});
