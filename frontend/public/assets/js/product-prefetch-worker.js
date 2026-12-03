/* Public guest HTML, scoped to a browsing tab, never persisted to disk. */
self.skinSyntaxProductPrefetch = (() => {
  const pages = new Map(), flights = new Map(), scopes = new Map(), removed = new Map();
  const freshMs = 30000, hardMs = 120000;
  let epoch = 0;
  const scopeUrl = self.registration.scope;
  function config(url) {
    const copy = new URL(url);
    copy.searchParams.delete('__ss_prefetch');
    const value = self.skinSyntaxStorefront.page(copy, scopeUrl);
    if (!value || copy.searchParams.has('q') || copy.searchParams.has('keyword')) return null;
    return {...value, url:copy.href};
  }
  function owner(event) {
    const id = event.clientId || event.resultingClientId;
    if (!scopes.has(id)) scopes.set(id, id);
    const tab = scopes.get(id);
    if (event.resultingClientId) scopes.set(event.resultingClientId, tab);
    if (scopes.size > 128) scopes.delete(scopes.keys().next().value);
    return tab;
  }
  const key = (tab, value) => tab + '|' + value.key;
  function clear() { epoch++; pages.clear(); flights.clear(); removed.clear(); }
  function trim() {
    for (const [id, entry] of pages) if (Date.now()-entry.savedAt > hardMs) pages.delete(id);
    while (pages.size > 24) pages.delete(pages.keys().next().value);
    for (const [id,entry] of removed) if(Date.now()-entry.savedAt>hardMs)removed.delete(id);
  }
  function response(entry, cached = false) {
    const headers = new Headers(entry.headers);
    headers.delete('Content-Length'); headers.delete('Content-Encoding');
    headers.set('Cache-Control','no-store');
    if (cached) {
      headers.set('X-SS-From-Cache','1');
      headers.set('X-SS-From-Prefetch','1');
    }
    const marker = '<meta name="ss-swr-cache" content="'+entry.savedAt+'">';
    return new Response(cached ? entry.body.replace('</head>',marker+'</head>') : entry.body,
      {status:200,headers});
  }
  async function save(tab, value, reply, version = epoch) {
    if (!reply.ok || reply.redirected || reply.headers.get('X-SS-Public-Page') !== '1'
      || !reply.headers.get('Content-Type')?.includes('text/html')) {
      if ([404,410].includes(reply.status) && version===epoch) {
        pages.delete(key(tab,value));removed.set(key(tab,value),{savedAt:Date.now(),status:reply.status});
        if(removed.size>24)removed.delete(removed.keys().next().value);
      }
      if(reply.status>=500 && version===epoch) {
        // A fast failure can arrive before the new document registers its
        // listener. Replay the notice when that document asks for current data.
        removed.set(key(tab,value),{savedAt:Date.now(),status:reply.status});
        if(removed.size>24)removed.delete(removed.keys().next().value);
      }
      return null;
    }
    const body = await reply.text();
    if (version !== epoch || body.length > 900000) return null;
    const entry = {body,headers:[...reply.headers],savedAt:Date.now(),tab,url:value.url,
      revision:reply.headers.get('X-SS-Catalog-Revision')};
    const own = [...pages].filter(([,item])=>item.tab===tab && new URL(item.url).searchParams.get('r')==='chitiet');
    if (value.route==='chitiet' && !pages.has(key(tab,value)) && own.length>=3) pages.delete(own[0][0]);
    pages.set(key(tab,value),entry); trim();
    removed.delete(key(tab,value));
    return entry;
  }
  async function notify(event, value, entry, status) {
    const client = await self.clients.get(event.resultingClientId || event.clientId);
    client?.postMessage({type:'skinsyntax-page-revalidated',url:value.url,
      html:entry?.body || '',savedAt:entry?.savedAt || 0,status});
  }
  function load(event, value, tab, catalogRevision = null) {
    const id=key(tab,value);
    if (flights.has(id)) {
      const previous=flights.get(id);
      if(catalogRevision!==null && previous.catalogRevision!==catalogRevision) {
        // Hover flights have no known generation. Inspect their actual reply
        // before reusing it for a newer catalog; otherwise an old flight can
        // swallow an admin change (or the failure of the required refresh).
        return previous.then(result=>result.entry?.revision===catalogRevision
          ?result:load(event,value,tab,catalogRevision),()=>load(event,value,tab,catalogRevision));
      }
      return previous;
    }
    const version=epoch;
    const work=(async()=>{
      const headers=new Headers(event.request.headers);
      headers.delete('Sec-Purpose'); headers.set('Purpose','prefetch');
      headers.set('X-SS-Revalidate','1');
      const reply=await fetch(value.url,{credentials:'same-origin',cache:'no-store',headers,
        signal:AbortSignal.timeout(20000)});
      const entry=await save(tab,value,reply.clone(),version);
      return {reply,entry};
    })().finally(()=>{if(flights.get(id)===work)flights.delete(id)});
    work.catalogRevision=catalogRevision;
    flights.set(id,work);
    return work;
  }
  async function refresh(event,value,tab) {
    const version=epoch;
    let catalogRevision=null;
    const previous=pages.get(key(tab,value));
    if(previous && Date.now()-previous.savedAt<freshMs && previous.revision!==null) {
      try {
        const url=new URL('index.php',scopeUrl);url.searchParams.set('r','catalog_revision');
        const reply=await fetch(url,{cache:'no-store',signal:AbortSignal.timeout(2000)});
        const current=reply.ok?await reply.json():null;
        if(current)catalogRevision=String(current.revision);
        if(current && String(current.revision)===previous.revision)return;
      } catch {return;}
    }
    return load(event,value,tab,catalogRevision).then(async({reply,entry})=>{
      if(version!==epoch)return;
      if (entry) await notify(event,value,entry,200);
      else if ([404,410].includes(reply.status)) await notify(event,value,null,reply.status);
      else if (reply.status>=500) await notify(event,value,null,reply.status);
      else if(reply.ok) pages.delete(key(tab,value));
    }).catch(()=>undefined);
  }
  function handle(event,url) {
    if(event.request.method!=='GET') {
      if(url.searchParams.get('r')!=='product_view_activate')clear();
      return false;
    }
    if(/auth|oauth|dangnhap|dangxuat|callback/.test(url.searchParams.get('r')||'')){clear();return false;}
    const value=config(url);
    if(!value)return false;
    const speculative=event.request.headers.get('Purpose')==='prefetch';
    if(!speculative && event.request.mode!=='navigate')return false;
    const tab=owner(event), id=key(tab,value);
    trim();
    const hit=pages.get(id);
    if(hit && !value.fresh){
      event.respondWith(Promise.resolve(response(hit,true)));
      if(!speculative || Date.now()-hit.savedAt>freshMs)event.waitUntil(refresh(event,value,tab));
      return true;
    }
    if(speculative || flights.has(id)) {
      event.respondWith(load(event,value,tab).then(({reply,entry})=>entry?response(entry):reply.status>=500
        ?self.skinSyntaxLoadingShell.render(url,value,[],'server',reply.status):reply.clone())
        .catch(()=>self.skinSyntaxLoadingShell.render(url,value,[],'timeout',504)));
      return true;
    }
    return false;
  }
  function storeNavigation(event,url,reply) {
    const value=config(url);
    return value?save(owner(event),value,reply):Promise.resolve(null);
  }
  self.addEventListener('message',event=>{
    if(['ss-purge-pages','skinsyntax-private-clear'].includes(event.data?.type)){clear();return;}
    if(event.data?.type!=='skinsyntax-page-current' || !event.source?.url)return;
    const value=config(new URL(event.source.url));
    const tab=scopes.get(event.source.id);
    const entry=value&&tab?pages.get(key(tab,value)):null;
    const unavailable=value&&tab?removed.get(key(tab,value)):null;
    if(unavailable)event.source.postMessage({type:'skinsyntax-page-revalidated',url:value.url,...unavailable});
    if(entry && entry.savedAt>Number(event.data.savedAt||0))event.source.postMessage({
      type:'skinsyntax-page-revalidated',url:value.url,html:entry.body,savedAt:entry.savedAt,status:200});
  });
  return {handle,storeNavigation};
})();
