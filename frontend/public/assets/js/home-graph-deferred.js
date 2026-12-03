/* Secondary recommendation sections never delay the primary server document. */
(() => {
 const script=document.querySelector('[data-home-graph-request]');
 if(!script)return;
 const slots=[...document.querySelectorAll('[data-home-graph-slot]')];
 let flight=null,done=false,activeController;
 navigator.serviceWorker?.addEventListener('message',event=>{
  if(event.data?.type!=='skinsyntax-private-clear' || !flight)return;
  done=true;activeController?.abort();
  slots.forEach(slot=>{if(slot.querySelector('[data-home-graph-placeholder]'))slot.replaceChildren();slot.setAttribute('aria-busy','false')});
 });
 async function load(){
  if(done||flight)return flight;
  const controller=new AbortController();const timer=setTimeout(()=>controller.abort(),15000);
  activeController=controller;
  slots.forEach(slot=>slot.setAttribute('aria-busy','true'));
  flight=(async()=>{
   try{
    const response=await fetch(script.dataset.url,{credentials:'same-origin',cache:'no-store',signal:controller.signal});
    if(!response.ok)throw Error('Recommendations unavailable');
    const data=await response.json();
    if(done)return;
    if(!data.sections||!['seen','skin','concern'].every(key=>typeof data.sections[key]==='string'))throw Error('Invalid recommendations');
    for(const slot of slots){
     if(slot.contains(document.activeElement) && document.activeElement.matches('input,textarea,select,[contenteditable="true"]'))continue;
     const documentFragment=new DOMParser().parseFromString(data.sections[slot.dataset.homeGraphSlot],'text/html');
     documentFragment.querySelectorAll('script,iframe,object,embed,base').forEach(node=>node.remove());
     slot.replaceChildren(...documentFragment.body.childNodes);
    }
    done=true;document.dispatchEvent(new CustomEvent('home-graph:ready'));
   }catch{
    if(done)return;
    for(const slot of slots.filter(slot=>slot.querySelector('[data-home-graph-placeholder]'))){
     const message=document.createElement('p');message.className='text-muted';message.textContent='Chưa tải được gợi ý chăm sóc da.';
     const retry=document.createElement('button');retry.type='button';retry.className='btn btn-outline-success btn-sm';retry.textContent='Thử lại';
     retry.addEventListener('click',load);slot.replaceChildren(message,retry);
    }
   }finally{clearTimeout(timer);flight=null;activeController=null;slots.forEach(slot=>slot.setAttribute('aria-busy','false'));}
  })();return flight;
 }
 const placeholders=document.querySelectorAll('[data-home-graph-placeholder]');
 if('IntersectionObserver' in window){
  const observer=new IntersectionObserver(entries=>{if(entries.some(entry=>entry.isIntersecting)){observer.disconnect();load();}},{rootMargin:'200px'});
  placeholders.forEach(node=>observer.observe(node));
 }else window.addEventListener('load',load,{once:true});
})();
