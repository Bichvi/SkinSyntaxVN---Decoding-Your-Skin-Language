/* One intent manager for catalog cards and existing live product modals. */
(() => {
  'use strict';
  const marker=document.querySelector('[data-storefront-client]');
  const entries=new Map(), timers=new WeakMap();
  let issued=0;
  function eligible() {
    const c=navigator.connection;
    return navigator.onLine && !document.hidden && !c?.saveData
      && !['slow-2g','2g','3g'].includes(c?.effectiveType)
      && !(c?.downlink && c.downlink<2) && !(c?.rtt && c.rtt>250)
      && !(navigator.deviceMemory && navigator.deviceMemory<=2)
      && !(navigator.hardwareConcurrency && navigator.hardwareConcurrency<=2);
  }
  function remember(id,load,{speculative=false}={}) {
    const hit=entries.get(id);
    if(hit && Date.now()-hit.savedAt<120000){
      if(Date.now()-hit.savedAt>30000 && !hit.refresh && (!speculative || eligible())) {
        hit.refresh=Promise.resolve().then(load).then(value=>{
          if(value===null || value?.ok===false)return;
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
      if(value===null || value?.ok===false)entries.delete(id);
      return value;
    }).catch(error=>{entries.delete(id);throw error});
    entries.set(id,entry);
    while(entries.size>6)entries.delete(entries.keys().next().value);
    return entry.promise;
  }
  const cancel=target=>{clearTimeout(timers.get(target));timers.delete(target)};
  function schedule(target,load) {
    if(!target || timers.has(target) || !eligible())return;
    timers.set(target,setTimeout(()=>{timers.delete(target);Promise.resolve(load()).catch(()=>{});},2200));
  }
  window.SkinSyntaxProductPrefetch={remember,schedule,cancel,eligible};
  if(!marker || marker.dataset.privateScope || marker.dataset.prefetch==='off')return;
  const base=new URL(marker.dataset.base,location.href);
  const card=target=>target?.closest?.('.product-card, a.home-live-product-card__name');
  function linkFor(target) {return target?.matches('a')?target:target?.querySelector('a.name[href*="r=chitiet"],a[href*="r=chitiet"]')}
  function prepare(target) {
    const link=linkFor(target);
    if(!eligible() || !navigator.serviceWorker?.controller || !link)return Promise.resolve(null);
    const url=new URL(link.href,location.href);
    if(url.origin!==base.origin || url.pathname!==base.pathname || url.searchParams.get('r')!=='chitiet'
      || !/^[a-zA-Z0-9_-]{1,64}$/.test(url.searchParams.get('id')||'')
      || [...url.searchParams.keys()].some(k=>!['r','id'].includes(k)))return Promise.resolve(null);
    return remember('product:'+url.searchParams.get('id'),async()=>{
      const reply=await fetch(url,{credentials:'same-origin',priority:'low',headers:{Purpose:'prefetch'},
        signal:AbortSignal.timeout(20000)});
      if(!reply.ok)return null;
      const html=await reply.text();
      const doc=new DOMParser().parseFromString(html,'text/html');
      const source=doc.querySelector('#mainImage')?.getAttribute('src');
      if(source){const image=new Image();image.src=new URL(source,url).href;image.decode?.().catch(()=>{});}
      target.dataset.previewReady='1';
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
    if(event.pointerType==='touch'){const target=card(event.target);if(target)void prepare(target).catch(()=>{});}
  },{passive:true});
  window.addEventListener('pagehide',()=>document.querySelectorAll('.product-card').forEach(cancel));
})();
