/* Shopping content is usable before secondary ranking/catalog panels arrive. */
(() => {
 const script=document.querySelector('[data-home-sections-request]');if(!script)return;
 const slots=[...document.querySelectorAll('[data-home-secondary]')];let flight=null,done=false,controller,revoked=false,refreshQueued=false;
 const pending=new Map();
 function apply(){
  let changed=false;
  for(const [slot,html] of pending){
   const retry=document.activeElement?.closest?.('[data-home-secondary-retry]');
   if(!retry && (slot.contains(document.activeElement) || slot.matches(':hover')))continue;
   const doc=new DOMParser().parseFromString(html,'text/html');
   doc.querySelectorAll('script,iframe,object,embed,base').forEach(node=>node.remove());
   slot.replaceChildren(...doc.body.childNodes);slot.setAttribute('aria-busy','false');pending.delete(slot);changed=true;
  }
  if(!changed)return;
  document.dispatchEvent(new CustomEvent('home-secondary:ready'));
  document.dispatchEvent(new CustomEvent('home-graph:ready'));
 }
 document.addEventListener('focusout',()=>{if(pending.size)setTimeout(apply,0)});
 document.addEventListener('pointerout',()=>{if(pending.size)setTimeout(apply,0)},{passive:true});
 navigator.serviceWorker?.addEventListener('message',event=>{
  if(event.data?.type!=='skinsyntax-private-clear')return;
  revoked=true;done=true;controller?.abort();pending.clear();
  slots.forEach(slot=>{slot.querySelectorAll('[data-home-secondary-placeholder]').forEach(node=>node.remove());slot.setAttribute('aria-busy','false')});
 });
 async function load(){
  if(revoked||done||flight||document.hidden)return flight;
  controller=new AbortController();const timer=setTimeout(()=>controller.abort(),20000);
  flight=(async()=>{
   try{
    const response=await fetch(script.dataset.url,{credentials:'same-origin',cache:'no-store',priority:'low',signal:controller.signal});
    if(!response.ok)throw Error('Secondary panels unavailable');
    const data=await response.json();if(done)return;
    if(!data.sections || !slots.every(slot=>typeof data.sections[slot.dataset.homeSecondary]==='string'))throw Error('Invalid panels');
    slots.forEach(slot=>pending.set(slot,data.sections[slot.dataset.homeSecondary]));done=true;apply();
   }catch{
    if(done)return;
    for(const slot of slots){
     slot.querySelectorAll('[data-home-secondary-placeholder]').forEach(node=>node.remove());
     if(slot.querySelector('[data-home-secondary-retry]'))continue;
     const note=document.createElement('p');note.dataset.homeSecondaryRetry='';note.setAttribute('role','status');
     note.textContent='Chưa cập nhật được nội dung bổ sung. ';
     const retry=document.createElement('button');retry.type='button';retry.className='btn btn-sm btn-outline-success';retry.textContent='Thử lại';
     retry.addEventListener('click',()=>{slots.forEach(s=>s.querySelector('[data-home-secondary-retry]')?.remove());load()});note.append(retry);slot.append(note);
    }
   }finally{
    clearTimeout(timer);flight=null;slots.forEach(slot=>slot.setAttribute('aria-busy','false'));
    if(refreshQueued&&!revoked){refreshQueued=false;done=false;load()}
    else{script.dataset.settled='1';document.dispatchEvent(new CustomEvent('home-secondary:settled'))}
   }
  })();return flight;
 }
 document.addEventListener('home-secondary:need',load);
 document.addEventListener('storefront:revalidated',()=>{
  if(revoked)return;
  script.dataset.settled='';document.dispatchEvent(new CustomEvent('home-secondary:refreshing'));
  if(flight){refreshQueued=true;return;}
  done=false;load();
 });
 const near=()=>slots.some(slot=>{const r=slot.getBoundingClientRect();return r.bottom>0&&r.top<innerHeight+200});
 requestAnimationFrame(()=>requestAnimationFrame(()=>{
  if('IntersectionObserver'in window){
   const observer=new IntersectionObserver(entries=>{if(!document.hidden&&entries.some(e=>e.isIntersecting)){observer.disconnect();load()}},{rootMargin:'200px'});
   slots.forEach(slot=>observer.observe(slot));
  }else load();
 }));
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&(near()||script.dataset.settled===''))load()});
})();
