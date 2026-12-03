/* Secondary recommendation sections never delay the primary server document. */
(() => {
 const script=document.querySelector('[data-home-graph-request]');
 if(!script)return;
 const slots=[...document.querySelectorAll('[data-home-graph-slot]')];
 let flight=null,done=false,activeController,waiting=false,generation=0,revoked=false;
 const secondary=document.querySelector('[data-home-sections-request]');
 document.addEventListener('home-secondary:settled',()=>{if(waiting){waiting=false;load()}});
 document.addEventListener('home-secondary:refreshing',()=>{
  if(revoked||(!done&&!flight&&!waiting))return;
  generation++;done=false;waiting=true;activeController?.abort();
 });
 navigator.serviceWorker?.addEventListener('message',event=>{
  if(event.data?.type!=='skinsyntax-private-clear')return;
  revoked=true;done=true;waiting=false;activeController?.abort();
  slots.forEach(slot=>{if(slot.querySelector('[data-home-graph-placeholder]'))slot.replaceChildren();slot.setAttribute('aria-busy','false')});
 });
 async function load(){
  if(done||flight)return flight;
  if(secondary && secondary.dataset.settled!=='1'){
   waiting=true;document.dispatchEvent(new CustomEvent('home-secondary:need'));return;
  }
  const mine=generation,controller=new AbortController();const timer=setTimeout(()=>controller.abort(),15000);
  activeController=controller;
  slots.forEach(slot=>slot.setAttribute('aria-busy','true'));
  flight=(async()=>{
   try{
    const url=new URL(script.dataset.url,location.href),ids=new Set();
    for(const [key,value] of [...url.searchParams])if(/^exclude\[\d*\]$/.test(key)){ids.add(value);url.searchParams.delete(key)}
    document.querySelectorAll('[data-home-secondary] .product-card a[href]').forEach(a=>{
     const target=new URL(a.href,location.href),id=target.searchParams.get('id');if(target.searchParams.get('r')==='chitiet'&&id)ids.add(id);
    });
    [...ids].slice(0,80).forEach(id=>url.searchParams.append('exclude[]',id));
    const response=await fetch(url,{credentials:'same-origin',cache:'no-store',signal:controller.signal});
    if(!response.ok)throw Error('Recommendations unavailable');
    const data=await response.json();
    if(done||mine!==generation)return;
    if(!data.sections||!['seen','skin','concern'].every(key=>typeof data.sections[key]==='string'))throw Error('Invalid recommendations');
    for(const slot of slots){
     if(slot.contains(document.activeElement) && document.activeElement.matches('input,textarea,select,[contenteditable="true"]'))continue;
     const documentFragment=new DOMParser().parseFromString(data.sections[slot.dataset.homeGraphSlot],'text/html');
     documentFragment.querySelectorAll('script,iframe,object,embed,base').forEach(node=>node.remove());
     slot.replaceChildren(...documentFragment.body.childNodes);
    }
    done=true;document.dispatchEvent(new CustomEvent('home-graph:ready'));
   }catch{
    if(done||mine!==generation)return;
    for(const slot of slots.filter(slot=>slot.querySelector('[data-home-graph-placeholder]'))){
     const message=document.createElement('p');message.className='text-muted';message.textContent='Chưa tải được gợi ý chăm sóc da.';
     const retry=document.createElement('button');retry.type='button';retry.className='btn btn-outline-success btn-sm';retry.textContent='Thử lại';
     retry.addEventListener('click',load);slot.replaceChildren(message,retry);
    }
   }finally{clearTimeout(timer);flight=null;activeController=null;slots.forEach(slot=>slot.setAttribute('aria-busy','false'));if(waiting&&secondary?.dataset.settled==='1'&&!revoked){waiting=false;load()}}
  })();return flight;
 }
 const placeholders=document.querySelectorAll('[data-home-graph-placeholder]');
 if('IntersectionObserver' in window){
  const observer=new IntersectionObserver(entries=>{if(entries.some(entry=>entry.isIntersecting)){observer.disconnect();load();}},{rootMargin:'200px'});
  placeholders.forEach(node=>observer.observe(node));
 }else window.addEventListener('load',load,{once:true});
})();
