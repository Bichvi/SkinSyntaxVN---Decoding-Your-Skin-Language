/* Sanitized display snapshots only. Raw authenticated HTTP responses are never persisted. */
self.skinSyntaxCreateSavedPreview = (profile='admin') => {
  const site=profile==='site', namespace='skinsyntax-'+profile, meta='ss-'+profile;
  const scope=self.registration.scope, contract=site?self.skinSyntaxSitePreviewContract:self.skinSyntaxAdminPreviewContract;
  const cacheName=namespace+'-preview-v1:'+new URL(scope).pathname;
  const assets=new URL(self.skinSyntaxAssetPath || 'assets/',scope);
  const imageCacheName='skinsyntax-site-product-images-v1';
  let epoch=0,writes=Promise.resolve(),purging=false;
  const escape=s=>String(s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  async function context() {
    // Without Cookie Store, fail closed to normal server navigation.
    try {const c=await self.cookieStore?.get('ss_'+profile+'_context');return /^[a-f0-9]{64}$/.test(c?.value||'')?c.value:'';} catch {return '';}
  }
  async function cacheAssets(links=[]) {
    const cache=await caches.open(CACHE_NAME);
    const fixed=['js/'+profile+'-preview-contract.js?v=1','js/admin-preview.js?v=7','css/admin-preview.css?v=3'];
    async function asset(raw,fonts=true){
      try{
        const url=new URL(raw,assets);
        if(url.origin!==assets.origin || !url.pathname.startsWith(assets.pathname))return;
        // Recovery code must not be imported from a previous worker's cache.
        const critical=/\/js\/(?:admin-preview|(?:admin|site)-preview-contract)\.js$/.test(url.pathname);
        const hit=await cache.match(url.href),previous=hit||critical?null:await caches.match?.(url.href);
        const response=hit||previous||await fetch(url,{cache:critical?'reload':'default',signal:AbortSignal.timeout(4000)});
        if(!response.ok || response.redirected)return;
        if(!hit)await cache.put(url.href,response.clone());
        if(fonts && url.pathname.endsWith('.css'))await Promise.all([...((await response.text()).matchAll(/url\(\s*["']?([^)'"\s]+)/g))].map(m=>asset(new URL(m[1],url),false)));
      }catch{}
    }
    await Promise.all([...links,...fixed.map(p=>new URL(p,assets).href)].map(p=>asset(p)));
  }
  async function key(ctx,page) {
    const hash=await crypto.subtle.digest('SHA-256',new TextEncoder().encode(page.key));
    return new URL('__ss_'+profile+'_preview__/'+ctx+'/'+Array.from(new Uint8Array(hash),x=>x.toString(16).padStart(2,'0')).join(''),scope).href;
  }
  function publicImage(raw){
    try{const u=new URL(raw);return u.protocol==='https:' && u.hostname==='media.hcdn.vn'
      && /^\/(?:catalog|wysiwyg)\//.test(u.pathname) && !u.username && !u.password?u.href:null;}catch{return null;}
  }
  async function warmImages(images=[]){
    if(!site)return;
    const cache=await caches.open(imageCacheName);
    await Promise.all([...new Set(images.map(publicImage).filter(Boolean))].slice(0,24).map(async url=>{
      try{
        const old=await cache.match(url);
        if(old && Date.now()-Number(old.headers.get('X-SS-Image-Saved'))<contract.maxAge)return;
        const reply=await fetch(url,{mode:'cors',credentials:'omit',signal:AbortSignal.timeout(4000)});
        if(!reply.ok || reply.redirected || !/^image\//i.test(reply.headers.get('Content-Type')||''))return;
        const declared=Number(reply.headers.get('Content-Length')||0);if(declared>1024*1024)return;
        // Bound even chunked CDN responses; opaque responses are never stored.
        const reader=reply.body.getReader(),chunks=[];let size=0;
        while(true){const part=await reader.read();if(part.done)break;size+=part.value.byteLength;
          if(size>1024*1024){await reader.cancel();return;}chunks.push(part.value);}
        const bytes=new Uint8Array(size);let offset=0;for(const chunk of chunks){bytes.set(chunk,offset);offset+=chunk.byteLength;}
        await cache.put(url,new Response(bytes,{headers:{'Content-Type':reply.headers.get('Content-Type'),'Content-Length':String(size),'X-SS-Image-Saved':String(Date.now())}}));
      }catch{/* Missing CDN images must not block saved text or live navigation. */}
    }));
    const entries=await Promise.all((await cache.keys()).map(async key=>{const r=await cache.match(key);return {key,size:Number(r.headers.get('Content-Length')),saved:Number(r.headers.get('X-SS-Image-Saved'))};}));
    entries.sort((a,b)=>a.saved-b.saved);let bytes=entries.reduce((n,e)=>n+e.size,0),count=entries.length;
    for(const e of entries)if(count>60 || bytes>12000000 || Date.now()-e.saved>=contract.maxAge){await cache.delete(e.key);bytes-=e.size;count--;}
  }
  function handleImage(event,url){
    if(!site || event.request.method!=='GET' || event.request.destination!=='image' || !publicImage(url.href))return false;
    event.respondWith((async()=>{const cache=await caches.open(imageCacheName),hit=await cache.match(url.href);
      if(hit && Date.now()-Number(hit.headers.get('X-SS-Image-Saved'))<contract.maxAge)return hit;
      if(hit)await cache.delete(url.href);return fetch(event.request);
    })());return true;
  }
  async function notifyClear(keepContext='',version=epoch) {
    const windows=await self.clients.matchAll({type:'window'});
    if(keepContext && (version!==epoch || keepContext!==await context()))return;
    windows.forEach(c=>c.postMessage({type:namespace+'-preview-revoked',keepContext}));
  }
  function purge(notify=true) {
    epoch++;purging=true;
    writes=writes.catch(()=>{}).then(()=>caches.delete(cacheName)).finally(()=>{purging=false;});
    return writes.then(()=>notify?notifyClear():undefined);
  }
  function valid(data) {
    if(typeof data.body!=='string' || data.body.length>contract.maxBody || !data.body.includes(site?'page-shell':'admin-main')) return false;
    if(/<(?:script|form|input|textarea|select|button|iframe|object|embed|base)\b|\son[a-z]+\s*=|\ssrcdoc\s*=|javascript\s*:/i.test(data.body)) return false;
    return Array.isArray(data.styles) && data.styles.length<40 && data.styles.every(s=>typeof s==='string' && s.length<150000 && !/<\/style/i.test(s));
  }
  async function store(source,data,version) {
    const actual=contract.page(source.url,scope), supplied=contract.page(data.url,scope),ctx=await context();
    // WindowClient.url can retain the document's creation URL after pushState.
    // Filters may change within this display route; record identities may not.
    const sameDocument=actual && supplied && actual.route===supplied.route &&
      ['id','slug','ma_live','order_id','ma_don_hang'].every(k=>new URL(actual.url||source.url).searchParams.get(k)===new URL(supplied.url||data.url).searchParams.get(k));
    if(version!==epoch || !sameDocument || ctx!==data.context || !ctx || !valid(data)) return false;
    const links=(data.links||[]).filter(raw=>{try{const u=new URL(raw,scope);return u.origin===assets.origin && u.pathname.startsWith(assets.pathname) && u.pathname.endsWith('.css');}catch{return false;}}).slice(0,20);
    const record={context:ctx,url:supplied.url,label:supplied.label,savedAt:Date.now(),body:data.body,
      styles:data.styles,links,theme:data.theme==='dark'?'dark':'light',collapsed:!!data.collapsed};
    const cache=await caches.open(cacheName);
    if(version!==epoch || ctx!==await context()) return false;
    await cache.put(await key(ctx,supplied),Response.json(record));
    const requests=await cache.keys();let bytes=0;
    const entries=await Promise.all(requests.map(async request=>{const response=await cache.match(request);const text=await response.text(),size=new TextEncoder().encode(text).byteLength;bytes+=size;let value;try{value=JSON.parse(text);}catch{}return{request,value,size};}));
    entries.sort((a,b)=>(a.value?.savedAt||0)-(b.value?.savedAt||0));
    let count=entries.length;
    for(const e of entries) if(e.value?.context!==ctx || Date.now()-(e.value?.savedAt||0)>contract.maxAge || count>contract.maxEntries || bytes>contract.maxBytes){await cache.delete(e.request);bytes-=e.size;count--;}
    return true;
  }
  async function read(ctx,page) {
    if(!ctx || purging) return null;
    const version=epoch;
    try {
      // Atomic cache reads can use the previous complete snapshot while a
      // background save is pending. Revocation below still wins every race.
      const cache=await caches.open(cacheName),response=await cache.match(await key(ctx,page));
      if(!response)return null;
      const r=await response.json(),age=Date.now()-r.savedAt;
      if(r.context!==ctx || age<0 || age>=contract.maxAge || !valid(r)){await cache.delete(await key(ctx,page));return null;}
      const current=await context();
      if(version!==epoch || purging || ctx!==current)return null;
      return r;
    } catch {return null;}
  }
  function render(record,ctx,page) {
    const r=record||{body:'<main class="admin-preview-empty"><h1>Trang này chưa có bản lưu</h1><p>Kết nối mạng để mở trang lần đầu.</p></main>',styles:[],links:[new URL('css/admin-preview.css?v=3',assets).href],savedAt:0,theme:'light'};
    // Existing snapshots may still reference the old full-width notice CSS.
    const previewStyle=new URL('css/admin-preview.css?v=3',assets);
    const links=[...r.links.filter(h=>{try{return new URL(h,assets).pathname!==previewStyle.pathname;}catch{return false;}}),previewStyle.href];
    const html='<!doctype html><html lang="vi" data-theme="'+r.theme+'"'+(r.collapsed?' class="sidebar-is-collapsed"':'')+'><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'+
      '<meta name="'+meta+'-context" content="'+escape(ctx)+'"><meta name="'+meta+'-snapshot" content="'+r.savedAt+'"><title>'+escape(page.label)+' · Bản đã lưu</title>'+
      links.map(h=>'<link rel="stylesheet" href="'+escape(h)+'">').join('')+r.styles.map(s=>'<style>'+s+'</style>').join('')+'</head><body class="'+(site?'site-body site-saved-view':'admin-body')+'">'+r.body+
      '<script src="'+assets.href+'js/'+profile+'-preview-contract.js?v=1" defer></script><script src="'+assets.href+'js/admin-preview.js?v=7" data-'+profile+'-preview-client data-base="'+escape(scope)+'" defer></script></body></html>';
    return new Response(html,{status:200,headers:{'Content-Type':'text/html; charset=utf-8','Cache-Control':'private, no-store',[site?'X-SS-Site-Preview':'X-SS-Admin-Preview']:'1','X-Content-Type-Options':'nosniff'}});
  }
  function beforeFetch(event,url) {
    const route=url.searchParams.get('r')||'';
    const inlineLogin=route==='xulydangnhap' && event.request.method==='POST'
      && (event.request.headers.get('X-Requested-With')||'').toLowerCase()==='xmlhttprequest';
    const auth=!inlineLogin && (/auth|oauth|dangnhap|dangxuat|xulydangky|callback|logout/.test(route) || url.searchParams.has('auth'));
    const passive=new Set(['product_view_activate','search_event','home_quick_profile','video_watch_heartbeat','video_watch_start','api_live_ping']);
    const mutation=site?event.request.method!=='GET' && !passive.has(route):event.request.method!=='GET' && /^(admin_|staff_)/.test(route);
    const legacyAction=site && event.request.mode==='navigate' && /^(?:xoa_|capnhat_|huydon|apdung_|bo_|favorite_toggle|chon_hoso_da|tao_hoso_da)/.test(route);
    if(auth || mutation || legacyAction)event.waitUntil(purge(auth));
  }
  function handleNavigation(event,url) {
    if(event.request.method!=='GET' || event.request.mode!=='navigate')return false;
    const page=contract.page(url,scope);
    if(!page || page.fresh)return false;
    event.respondWith((async()=>{
      const ctx=await context(),record=await read(ctx,page);
      if(!ctx)return fetch(event.request);
      if(record)return render(record,ctx,page);
      try{return await fetch(event.request);}catch{return render(null,ctx,page);}
    })());
    return true;
  }
  self.addEventListener('message',event=>{
    const data=event.data,source=event.source;
    if(!source || source.type!=='window' || new URL(source.url).origin!==new URL(scope).origin)return;
    if(data?.type===namespace+'-preview-purge' || data?.type==='skinsyntax-private-clear'){
      event.waitUntil(purge().then(()=>event.ports[0]?.postMessage({ok:true})));return;
    }
    if(data?.type===namespace+'-snapshot'){
      const version=epoch;
      writes=writes.catch(()=>{}).then(()=>store(source,data,version));
      // Asset warming must not hold the private-write queue and delay navigation.
      event.waitUntil(writes.then(async ok=>{if(ok)await Promise.all([cacheAssets([...(Array.isArray(data.links)?data.links:[]),...(site&&Array.isArray(data.images)?data.images.slice(0,24):[])]),warmImages(Array.isArray(data.images)?data.images:[])]);ok=ok && version===epoch && data.context===await context();event.ports[0]?.postMessage({ok});}).catch(()=>event.ports[0]?.postMessage({ok:false})));
    }
    if(data?.type===namespace+'-preview-sync') event.waitUntil((async()=>{
      const ctx=await context();if(ctx!==data.context || !ctx)return;
      const version=++epoch;writes=writes.catch(()=>{}).then(async()=>{
        if(version!==epoch || ctx!==await context())return;
        const cache=await caches.open(cacheName);
        for(const request of await cache.keys()){
          const r=await (await cache.match(request)).json();
          if(version!==epoch || ctx!==await context())return;
          if(r.context!==ctx)await cache.delete(request);
        }
      });await writes;
      if(version!==epoch || ctx!==await context())return event.ports[0]?.postMessage({ok:false});
      await notifyClear(ctx,version);event.ports[0]?.postMessage({ok:true});
    })().catch(()=>event.ports[0]?.postMessage({ok:false})));
    if(data?.type===namespace+'-preview-list') event.waitUntil((async()=>{
      const ctx=await context();if(!ctx || ctx!==data.context)return event.ports[0]?.postMessage({pages:[]});
      await writes;const cache=await caches.open(cacheName),pages=[];
      for(const request of await cache.keys()){const r=await (await cache.match(request)).json();if(r.context===ctx && Date.now()-r.savedAt<contract.maxAge)pages.push({url:r.url,label:r.label});}
      event.ports[0]?.postMessage({pages});
    })().catch(()=>event.ports[0]?.postMessage({pages:[]})));
  });
  async function precache(){
    // Keep existing saved views styled across a static-cache version upgrade.
    const links=[];
    try{const cache=await caches.open(cacheName);for(const request of (await cache.keys()).slice(0,contract.maxEntries)){
      const record=await(await cache.match(request)).json();if(Array.isArray(record.links))links.push(...record.links);
    }}catch{/* Corrupt snapshots must not prevent worker installation. */}
    await cacheAssets([...new Set(links)]);
  }
  return {beforeFetch,handleNavigation,handleImage,precache};
};
self.skinSyntaxAdminPreview=self.skinSyntaxCreateSavedPreview();
