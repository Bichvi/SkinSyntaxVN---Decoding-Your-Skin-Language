/* Recovery controls work without an application bootstrap or database. */
(() => {
  const root=document.querySelector('[data-ss-error]');
  if(!root)return;
  const primary=root.querySelector('[data-error-primary]');
  const status=root.querySelector('[data-error-status]');
  const back=root.querySelector('[data-error-back]');
  if(back && history.length>1){back.hidden=false;back.addEventListener('click',()=>history.back());}
  const recoverable=root.dataset.ssError!=='notfound';
  let checking=false;
  const offlineMessage='SYNA vẫn chưa kết nối được. Kiểm tra Wi-Fi hoặc dữ liệu di động rồi thử lại nhé.';
  primary?.addEventListener('click',async event=>{
    if(!recoverable)return;
    if(root.dataset.ssError==='offline') {
      event.preventDefault();if(checking)return;
      if(!navigator.onLine){status.textContent=offlineMessage;return;}
      // navigator.onLine can stay true on a disconnected VPN or virtual adapter.
      // Probe a tiny database-free endpoint, never a cached application response.
      checking=true;primary.setAttribute('aria-disabled','true');status.textContent='Đang kiểm tra kết nối…';
      try {
        const probe=new URL(primary.href);probe.search='?r=pwa_manifest';
        const reply=await fetch(probe,{cache:'no-store',signal:AbortSignal.timeout(3000)});
        if(!reply.ok)throw Error('Unavailable');
        location.assign(primary.href);
      }catch {status.textContent=offlineMessage;}
      finally {checking=false;primary.removeAttribute('aria-disabled');}
      return;
    }
    if(!navigator.onLine){event.preventDefault();status.textContent=offlineMessage;return;}
    // Native navigation starts immediately; no animation or additional fetch.
    primary.textContent='Đang thử kết nối…';
  });
  window.addEventListener('online',()=>{
    if(root.dataset.ssError==='offline'){
      status.textContent='Đã có kết nối trở lại. Bạn có thể tải lại trang.';
      primary.textContent='Tải lại trang';
    }
  });
  window.addEventListener('offline',()=>{if(recoverable)status.textContent='Kết nối đang gián đoạn. Nội dung sẽ tải lại khi bạn thử kết nối.';});
})();
