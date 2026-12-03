/* One intent manager for catalog cards and existing live product modals. */
(() => {
  'use strict';
  const marker=document.querySelector('[data-storefront-client]');
  const entries=new Map(), timers=new WeakMap();
  let issued=0;
  let revoked=false;
  let generation=0;
  let waitingForWorker=null;
  function eligible() {
    const c=navigator.connection;
    return !revoked && navigator.onLine && !document.hidden && !c?.saveData
      && !['slow-2g','2g','3g'].includes(c?.effectiveType)
      && !(c?.downlink && c.downlink<2) && !(c?.rtt && c.rtt>250)
      && !(navigator.deviceMemory && navigator.deviceMemory<=2)
      && !(navigator.hardwareConcurrency && navigator.hardwareConcurrency<=2);
  }
  function remember(id,load,{speculative=false}={}) {
    const startedGeneration=generation;
    const hit=entries.get(id);
    if(hit && Date.now()-hit.savedAt<120000){
      if(Date.now()-hit.savedAt>30000 && !hit.refresh && (!speculative || eligible())) {
        hit.refresh=Promise.resolve().then(load).then(value=>{
          if(value===null || value?.ok===false || startedGeneration!==generation)return;
          const next={savedAt:Date.now(),promise:Promise.resolve(value)};
          entries.set(id,next);
          document.dispatchEvent(new CustomEvent('skinsyntax-prefetch-updated',{detail:{id,value}}));
        }).catch(()=>{}).finally(()=>{hit.refresh=null});
      }
      return hit.promise;
    }
    if(speculative && (!eligible() || issued>=3))return Promise.resolve(null);
    if(speculative)issued++;
    const entry={savedAt:Date.now()};
    entry.promise=Promise.resolve().then(load).then(value=>{
      if(startedGeneration!==generation)return null;
      if((value===null || value?.ok===false) && entries.get(id)===entry)entries.delete(id);
      return value;
    }).catch(error=>{if(entries.get(id)===entry)entries.delete(id);throw error});
    entries.set(id,entry);
    while(entries.size>6)entries.delete(entries.keys().next().value);
    return entry.promise;
  }
  const cancel=target=>{clearTimeout(timers.get(target));timers.delete(target);if(waitingForWorker===target)waitingForWorker=null;};
  function schedule(target,load) {
    if(!target || timers.has(target) || !eligible())return;
    timers.set(target,setTimeout(()=>{timers.delete(target);Promise.resolve(load()).catch(()=>{});},2200));
  }
  window.SkinSyntaxProductPrefetch={remember,schedule,cancel,eligible};
  if(!marker || marker.dataset.prefetch==='off')return;
  const base=new URL(marker.dataset.base,location.href);
  const announce=()=>navigator.serviceWorker?.controller?.postMessage({type:'skinsyntax-prefetch-context',scope:marker.dataset.privateScope||''});
  announce();
  navigator.serviceWorker?.addEventListener('controllerchange',()=>{
    announce();
    const waiting=waitingForWorker;waitingForWorker=null;
    if(waiting?.isConnected)void prepare(waiting).catch(()=>{});
  });
  navigator.serviceWorker?.addEventListener('message',event=>{
    if(!['skinsyntax-private-clear','skinsyntax-prefetch-cleared'].includes(event.data?.type))return;
    if(event.data.type==='skinsyntax-private-clear')revoked=true;
    generation++;entries.clear();issued=0;
    document.querySelectorAll('[data-preview-ready]').forEach(node=>delete node.dataset.previewReady);
  });
  const card=target=>target?.closest?.('.product-card, .home-live-product-card, .rcm-product-card, .flash-product')
    || target?.closest?.('a[href*="r=chitiet"]');
  function linkFor(target) {return target?.matches('a')?target:target?.querySelector('a.name[href*="r=chitiet"],a[href*="r=chitiet"]')}
  function prepare(target,waitForWorker=true) {
    const link=linkFor(target);
    if(!eligible() || !link || !navigator.serviceWorker)return Promise.resolve(null);
    if(!navigator.serviceWorker.controller){if(waitForWorker)waitingForWorker=target;return Promise.resolve(null);}
    const url=new URL(link.href,location.href);
    if(url.origin!==base.origin || url.pathname!==base.pathname || url.searchParams.get('r')!=='chitiet'
      || !/^[a-zA-Z0-9_-]{1,64}$/.test(url.searchParams.get('id')||'')
      || [...url.searchParams.keys()].some(k=>!['r','id'].includes(k)))return Promise.resolve(null);
    return remember('product:'+url.searchParams.get('id'),async()=>{
      const startedGeneration=generation;
      const reply=await fetch(url,{credentials:'same-origin',priority:'low',headers:{Purpose:'prefetch','X-SS-Tab-Scope':marker.dataset.privateScope||''},
        signal:AbortSignal.timeout(globalThis.skinSyntaxStorefront?.navigationTimeoutMs || 45000)});
      if(!reply.ok || reply.headers.get('X-SS-Prefetch-Stored')!=='1')return null;
      const html=await reply.text();
      if(startedGeneration!==generation)return null;
      const doc=new DOMParser().parseFromString(html,'text/html');
      const source=doc.querySelector('#mainImage')?.getAttribute('src');
      if(source){const image=new Image();image.src=new URL(source,url).href;image.decode?.().catch(()=>{});}
      // A private response is reusable only when the worker accepted this scope.
      if(reply.headers.get('X-SS-Public-Page')==='1' || reply.headers.get('X-SS-Tab-Page')===marker.dataset.privateScope)target.dataset.previewReady='1';
      return {id:url.searchParams.get('id'),savedAt:Date.now(),image:source};
    },{speculative:true});
  }
  document.addEventListener('pointerover',event=>{
    const target=card(event.target);
    if(target && !target.contains(event.relatedTarget))schedule(target,()=>prepare(target));
  },{passive:true});
  document.addEventListener('pointerout',event=>{
    const target=card(event.target);
    if(target && !target.contains(event.relatedTarget))cancel(target);
  },{passive:true});
  document.addEventListener('focusin',event=>{const target=card(event.target);if(target)schedule(target,()=>prepare(target))});
  document.addEventListener('focusout',event=>{const target=card(event.target);if(target && !target.contains(event.relatedTarget))cancel(target)});
  document.addEventListener('pointerdown',event=>{
    if(event.pointerType==='touch'){const target=card(event.target);if(target)void prepare(target,false).catch(()=>{});}
  },{passive:true});
  window.addEventListener('pagehide',()=>{waitingForWorker=null;document.querySelectorAll('.product-card').forEach(cancel)});
})();
