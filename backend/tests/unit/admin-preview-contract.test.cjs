const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const sandbox={URL,URLSearchParams};vm.runInNewContext(fs.readFileSync('frontend/public/assets/js/admin-preview-contract.js','utf8'),sandbox);
const c=sandbox.skinSyntaxAdminPreviewContract,scope='https://fixture.test/app/';
for(const route of Object.keys(c.routes)) assert.ok(c.page(scope+'index.php?r='+route,scope));
for(const query of ['r=admin_reports&export=excel','r=admin_orders&detail=1','r=admin_delete','r=admin_ai_idol_health',
 'r=dangxuat','r=admin_reports&auth=login','r=admin_reports&r=admin_reports','r=admin_reports&unknown=1'])assert.equal(c.page(scope+'index.php?'+query,scope),null,query);
assert.equal(c.page('https://other.test/app/index.php?r=admin_reports',scope),null);
assert.equal(c.page('https://fixture.test/index.php?r=admin_reports',scope),null);
const a=c.page(scope+'index.php?r=admin_reports&start_date=2026-12-01',scope);
const b=c.page(scope+'index.php?start_date=2026-12-01&r=admin_reports&__ss_admin_fresh=1',scope);
assert.equal(a.key,b.key);assert.equal(b.fresh,true);
assert.notEqual(a.key,c.page(scope+'index.php?r=admin_reports&start_date=2026-12-02',scope).key);
console.log('PASS admin display allowlist, filter isolation, action/API/export/foreign-origin rejection');
