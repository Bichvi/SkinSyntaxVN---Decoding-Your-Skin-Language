const test=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),vm=require('node:vm');

for(const file of ['sw.js','backend/sw.js','frontend/public/sw.js']){
  for(const warm of [true,false])test(`${file}: ${warm?'prepared product wins':'cold product retains saved-page fallback'}`,()=>{
    const calls=[],handlers={},saved={beforeFetch:()=>calls.push('site-invalidation'),handleImage:()=>false,
      handleNavigation:()=>{calls.push('saved-navigation');return true;}};
    const self={registration:{scope:'https://shop.test/'},location:{origin:'https://shop.test'},
      addEventListener:(name,fn)=>{handlers[name]=fn;},skinSyntaxCreateSavedPreview:()=>saved,
      skinSyntaxAdminPreview:{beforeFetch:()=>calls.push('admin-invalidation'),handleNavigation:()=>false},
      skinSyntaxProductPrefetch:{handle:()=>{calls.push('product-prefetch');return warm;}}};
    vm.runInNewContext(fs.readFileSync(file,'utf8'),{self,URL,importScripts:()=>{}},{filename:file});
    handlers.fetch({request:{method:'GET',mode:'navigate',url:'https://shop.test/index.php?r=chitiet&id=18',headers:new Headers()}});
    assert.deepEqual(calls,warm?['admin-invalidation','site-invalidation','product-prefetch']:
      ['admin-invalidation','site-invalidation','product-prefetch','saved-navigation']);
  });
}
