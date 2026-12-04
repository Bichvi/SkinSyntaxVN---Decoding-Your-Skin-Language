const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const sandbox={URL,URLSearchParams};vm.runInNewContext(fs.readFileSync('frontend/public/assets/js/site-preview-contract.js','utf8'),sandbox);
const c=sandbox.skinSyntaxSitePreviewContract,scope='https://fixture.test/app/';
for(const route of Object.keys(c.routes)){
  const extra=route==='chitiet'?'&id=7':route==='cam_nang_bai_viet'?'&slug=article':'';
  assert.ok(c.page(scope+'index.php?r='+route+extra,scope),route);
}
for(const query of ['r=xulydathang','r=dathang','r=vnpay_return','r=payment_autocheck','auth=login',
 'r=hoso&action=delete','r=thanhtoan&token=secret','r=lichsuchat&api=1','r=account_avatar','r=ai_chat_api',
 'r=admin_reports','r=dangxuat','r=chitiet','r=chitiet&id=1&id=2','r=home&r=home','r=home&unknown=1']){
  assert.equal(c.page(scope+'index.php?'+query,scope),null,query);
}
assert.equal(c.page('https://other.test/app/index.php?r=hoso',scope),null);
assert.equal(c.page('https://fixture.test/index.php?r=hoso',scope),null);
assert.equal(c.page(scope,scope).key,'r=home');
const a=c.page(scope+'index.php?r=timkiem&q=serum',scope),b=c.page(scope+'index.php?q=serum&r=timkiem&__ss_site_fresh=1',scope);
assert.equal(a.key,b.key);assert.equal(b.fresh,true);
assert.notEqual(a.key,c.page(scope+'index.php?r=timkiem&q=cream',scope).key);
console.log('PASS all customer display routes, canonical filters, fresh bypass and transaction/auth/API rejection');
