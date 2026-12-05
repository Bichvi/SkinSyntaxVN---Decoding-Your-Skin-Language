(() => {
  const marker=document.querySelector('[data-admin-preview-client],[data-site-preview-client]'),site=marker?.hasAttribute('data-site-preview-client');
  const profile=site?'site':'admin',namespace='skinsyntax-'+profile,meta='ss-'+profile,mainSelector=site?'main.page-shell':'.admin-main';
  const contract=site?globalThis.skinSyntaxSitePreviewContract:globalThis.skinSyntaxAdminPreviewContract;
  if(!marker || !contract || !('serviceWorker' in navigator))return;
  const scope=new URL(marker.dataset.base,location.href),page=contract.page(location.href,scope),
    ctx=document.querySelector('meta[name="'+meta+'-context"]')?.content||'',snapshot=document.querySelector('meta[name="'+meta+'-snapshot"]');
  if(!page || !/^[a-f0-9]{64}$/.test(ctx))return;
  const freshAttempt=new URL(location.href).searchParams.has('__ss_'+profile+'_fresh');
  let registration,observer,saveTimer,noticeTimer,request,disposed=false,lastSaved=0,notice,navigationPending=false;
  // Login/logout may rotate cookies while the outgoing document is still alive.
  // Hide its old display without interrupting that already-started navigation.
  if(window.navigation)window.navigation.addEventListener('navigate',event=>{
    if(event.destination.sameDocument)return;
    navigationPending=true;
    event.signal.addEventListener('abort',()=>{navigationPending=false;},{once:true});
  });
  // Browser-initiated navigation does not always emit a Navigation API event.
  window.addEventListener('beforeunload',()=>{navigationPending=true;});
  const cookie=()=>{try{return decodeURIComponent(document.cookie.match(new RegExp('(?:^|;\\s*)ss_'+profile+'_context=([^;]*)'))?.[1]||'');}catch{return '';}};
  const send=(data)=>new Promise(resolve=>{
    const worker=navigator.serviceWorker.controller||registration?.active;
    if(!worker)return resolve(null);
    const channel=new MessageChannel(),timer=setTimeout(()=>resolve(null),15000);
    channel.port1.onmessage=e=>{clearTimeout(timer);channel.port1.close();resolve(e.data);};
    worker.postMessage(data,[channel.port2]);
  });
  function dispose(){disposed=true;request?.abort();observer?.disconnect();clearTimeout(saveTimer);clearTimeout(noticeTimer);navigator.serviceWorker.removeEventListener('message',message);window.removeEventListener('online',online);window.removeEventListener('pageshow',show);window.removeEventListener('focus',show);document.removeEventListener('visibilitychange',visible);globalThis.cookieStore?.removeEventListener('change',show);}
  async function revoke(){
    if(disposed)return;dispose();
    // Remove the old account's display before any asynchronous recovery.
    document.body.replaceChildren();
    const url=new URL(location.href);url.searchParams.set('__ss_'+profile+'_fresh','1');
    const recoveryKey=namespace+'-preview-recovery:'+scope.pathname;
    const reload=()=>{
      try{sessionStorage.setItem(recoveryKey,JSON.stringify({context:cookie(),at:Date.now()}));}catch{}
      location.replace(url.href);
    };
    const main=document.createElement('main'),p=document.createElement('p'),retry=document.createElement('button'),home=document.createElement('a');
    main.className='admin-preview-empty';p.setAttribute('role','status');
    p.textContent=navigator.onLine?'Chưa tải được trang. Bạn có thể thử lại.':'Bạn đang ngoại tuyến. Kết nối mạng để tải lại trang.';
    retry.type='button';retry.textContent='Tải lại trang';retry.addEventListener('click',reload);
    home.href=scope.href;home.textContent='Về trang chủ';main.append(p,retry,home);
    // Fast online recovery navigates directly. Only a real failure/offline state
    // needs controls; never paint the previous account while recovery is pending.
    const showRecovery=()=>document.body.append(main);
    window.addEventListener('online',()=>{if(!navigationPending)reload();},{once:true});
    // A server/cookie failure must not create an automatic reload loop.
    let recent=false;
    try{const last=JSON.parse(sessionStorage.getItem(recoveryKey));recent=last?.context===cookie() && Date.now()-last.at<15000;}catch{recent=freshAttempt;}
    if(!navigator.onLine || (recent && !navigationPending))showRecovery();
    else setTimeout(showRecovery,8000);
    if(navigator.onLine && !recent && !navigationPending)reload();
  }
  function message(e){
    if(e.data?.type!==namespace+'-preview-revoked' || e.data.keepContext===ctx)return;
    // An old tab's delayed sync is not a revocation of the current cookie.
    if(e.data.keepContext && cookie()===ctx)return;
    revoke();
  }
  function show(e){if(e.type==='pageshow')navigationPending=false;if(cookie()!==ctx)revoke();else if(e.persisted && snapshot)refresh();}
  function visible(){if(document.visibilityState==='visible')show({});}
  function online(){if(snapshot)refresh();}
  navigator.serviceWorker.addEventListener('message',message);window.addEventListener('pageshow',show);window.addEventListener('online',online);window.addEventListener('focus',show);document.addEventListener('visibilitychange',visible);globalThis.cookieStore?.addEventListener('change',show);
  window.addEventListener('pagehide',()=>{request?.abort();observer?.disconnect();clearTimeout(saveTimer);},{once:true});
  const clean=new URL(location.href);clean.searchParams.delete('__ss_'+profile+'_fresh');if(clean.href!==location.href)history.replaceState(history.state,'',clean);
  function sanitize(){
    const clone=document.body.cloneNode(true);
    // Inert template contents and noscript text are not traversed by the normal
    // selector walk. Neither belongs in an executable-JavaScript saved view.
    clone.querySelectorAll('template,noscript').forEach(e=>e.remove());
    if(site){
      clone.querySelectorAll('.modal,.offcanvas,.modal-backdrop,.offcanvas-backdrop,[role="dialog"],#salesToast,video,audio,source,track').forEach(e=>e.remove());
      // All account sections remain readable without Bootstrap tab handlers.
      clone.querySelectorAll('.tab-pane').forEach(e=>{e.classList.add('show','active');e.removeAttribute('hidden');});
      // Keep the server-rendered display values, never passwords/hidden fields or typed drafts.
      clone.querySelectorAll('input,select,textarea').forEach(e=>{
        if(e.matches('input[type="hidden"],input[type="password"],input[type="file"],input[type="checkbox"],input[type="radio"],textarea') || /password|mat_khau|token|csrf|otp|secret/i.test(e.name||''))return e.remove();
        const text=e.tagName==='SELECT'?e.querySelector('option[selected]')?.textContent:e.getAttribute('value');
        const span=document.createElement('span');span.textContent=text||'';span.className='saved-field-value';e.replaceWith(span);
      });
      clone.querySelectorAll('form').forEach(e=>e.replaceWith(...e.childNodes));
      clone.querySelectorAll('[hidden]').forEach(e=>e.remove());
    }
    // Preserve rendered charts as images without retaining their scripts or data globals.
    const originals=[...document.querySelectorAll('canvas')];
    [...clone.querySelectorAll('canvas')].forEach((canvas,i)=>{try{const img=document.createElement('img');img.src=originals[i].toDataURL();img.alt=originals[i].getAttribute('aria-label')||'Biểu đồ đã lưu';img.style.cssText='max-width:100%;height:auto';canvas.replaceWith(img);}catch{canvas.remove();}});
    clone.querySelectorAll('script,form,input,textarea,select,button,iframe,object,embed,base,meta,link,.alert,.admin-preview-notice,#adminNotificationDropdown').forEach(e=>e.remove());
    for(const e of clone.querySelectorAll('*'))for(const a of [...e.attributes]){
      const name=a.name.toLowerCase();
      if(name.startsWith('on') || name.startsWith('data-') || ['srcdoc','action','formaction','nonce','integrity','srcset','ping','download','contenteditable','autofocus'].includes(name)){e.removeAttribute(a.name);continue;}
      if(['href','src','xlink:href'].includes(name)){
        try{
          const u=new URL(a.value,location.href);
          if(name==='href' && a.value.startsWith('#'))continue;
          const safeLink=name==='href' && !!contract.page(u,scope),safeImage=name==='src' && (['http:','https:'].includes(u.protocol)||/^data:image\/(png|jpeg|webp|gif);/i.test(a.value));
          if(!safeLink && !safeImage)e.removeAttribute(a.name);
        }catch{e.removeAttribute(a.name);}
      }
    }
    return clone.innerHTML;
  }
  async function save(){
    if(disposed || snapshot || cookie()!==ctx || document.querySelector('meta[name="'+meta+'-cacheable"]')?.content!=='1')return;
    const currentPage=contract.page(location.href,scope);if(!currentPage)return;
    if(site && document.querySelector('#catalogResults[aria-busy="true"],#collectionResults[aria-busy="true"]')){clearTimeout(saveTimer);saveTimer=setTimeout(save,1000);return;}
    const remaining=10000-(Date.now()-lastSaved);
    if(remaining>0){clearTimeout(saveTimer);saveTimer=setTimeout(save,remaining);return;}
    const body=sanitize();if(body.length>contract.maxBody)return;
    const result=await send({type:namespace+'-snapshot',url:currentPage.url,context:ctx,body,
      images:site?[...document.querySelectorAll('main img')].slice(0,24).map(e=>e.currentSrc||e.src):[],
      links:[...document.querySelectorAll('link[rel="stylesheet"]')].map(e=>e.href),styles:[...document.querySelectorAll('style')].map(e=>e.textContent),
      theme:document.documentElement.dataset.theme,collapsed:document.documentElement.classList.contains('sidebar-is-collapsed')});
    if(result?.ok){lastSaved=Date.now();document.documentElement.dataset[profile+'SnapshotSaved']='1';}
  }
  function status(text,immediate=false){if(notice){notice.querySelector('p').textContent=text;if(immediate || !navigator.onLine)notice.hidden=false;}}
  async function refresh(){
    if(disposed || request || cookie()!==ctx)return;
    request=new AbortController();const timer=setTimeout(()=>request?.abort(),45000);
    const url=new URL(page.url);url.searchParams.set('__ss_'+profile+'_fresh','1');
    status(navigator.onLine?'Bản đã lưu · Đang cập nhật…':'Đang ngoại tuyến · Bản đã lưu');
    try{
      const response=await fetch(url,{credentials:'same-origin',cache:'no-store',signal:request.signal});
      const html=await response.text(),fresh=new DOMParser().parseFromString(html,'text/html'),freshCtx=fresh.querySelector('meta[name="'+meta+'-context"]')?.content;
      if(disposed || navigationPending)return;
      if([401,403,404,410].includes(response.status) || response.redirected || cookie()!==ctx){await send({type:namespace+'-preview-purge'});if(disposed || navigationPending)return;if(navigator.onLine)location.replace(url);else revoke();return;}
      if(!response.ok || !html.toLowerCase().includes('</html>') || !fresh.querySelector(mainSelector) || /Fatal error|Uncaught Error/.test(html))throw new Error('Fresh page unavailable');
      if(freshCtx!==ctx){await send({type:namespace+'-preview-purge'});if(!disposed && !navigationPending)location.replace(url);return;}
      dispose();document.open();document.write(html);document.close();
    }catch{status(navigator.onLine?'Chưa cập nhật được · Đang xem bản lưu':'Đang ngoại tuyến · Bản đã lưu',true);}
    finally{clearTimeout(timer);request=null;}
  }
  async function preview(){
    notice=document.createElement('section');notice.className='admin-preview-notice';notice.hidden=navigator.onLine;notice.setAttribute('aria-label','Trạng thái dữ liệu đã lưu');
    const info=document.createElement('div'),p=document.createElement('p'),saved=Number(snapshot.content);info.className='admin-preview-info';p.setAttribute('role','status');
    p.textContent='Chỉ xem trong lúc cập nhật.';info.append(p);
    const retry=document.createElement('button');retry.type='button';retry.textContent='Cập nhật';retry.addEventListener('click',refresh);
    const details=document.createElement('details'),summary=document.createElement('summary'),nav=document.createElement('nav');summary.textContent='Tùy chọn';details.append(summary,nav);
    if(saved){const time=document.createElement('time');time.dateTime=new Date(saved).toISOString();time.textContent='Bản lưu lúc '+new Date(saved).toLocaleString('vi-VN');nav.append(time);}
    const clear=document.createElement('button');clear.type='button';clear.textContent='Xóa bản lưu';clear.addEventListener('click',async()=>{await send({type:namespace+'-preview-purge'});revoke();});
    nav.append(retry,clear);notice.append(info,details);document.body.append(notice);
    let listed=false;
    details.addEventListener('toggle',async()=>{
      if(!details.open || listed || disposed)return;listed=true;
      const data=await send({type:namespace+'-preview-list',context:ctx});if(disposed)return;
      for(const item of data?.pages||[]){if(!contract.page(item.url,scope))continue;const a=document.createElement('a');a.href=item.url;a.textContent=item.label;nav.append(a);}
    });
    noticeTimer=setTimeout(()=>{if(!disposed)notice.hidden=false;},1200);
    refresh();
  }
  async function start(){
    if(cookie()!==ctx)return revoke();
    const registering=Promise.resolve().then(()=>navigator.serviceWorker.register(new URL('index.php?r=pwa_sw',scope),{scope:scope.pathname})).then(value=>{registration=value;return navigator.serviceWorker.ready;});
    // Cached display already has a controlling worker. Fresh data must not wait
    // for worker update checks, sync acknowledgements or history enumeration.
    if(snapshot){registering.catch(()=>{});void send({type:namespace+'-preview-sync',context:ctx});return preview();}
    try{await registering;}catch{return;}
    if(disposed)return;
    await send({type:namespace+'-preview-sync',context:ctx});
    if(disposed)return;
    document.addEventListener('click',e=>{const a=e.target.closest?.('a[href]');if(a && ['dangxuat','logout'].includes(new URL(a.href).searchParams.get('r')))send({type:namespace+'-preview-purge'});},true);
    saveTimer=setTimeout(save,600);
    observer=new MutationObserver(()=>{clearTimeout(saveTimer);saveTimer=setTimeout(save,700);});
    const main=document.querySelector(mainSelector);if(main)observer.observe(main,{childList:true,subtree:true,characterData:true});
    navigator.serviceWorker.addEventListener('controllerchange',()=>save());
  }
  start();
})();
