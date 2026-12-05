/* Shared feedback for navigation, critical data, local filters and product images. */
(() => {
  'use strict';
  if (window.SkinSyntaxLoading) return;
  // A one-use ticket is consumed by the worker, then removed from the address.
  const currentAddress = new URL(location.href);
  if (currentAddress.searchParams.has('__ss_prefetch')) {
    currentAddress.searchParams.delete('__ss_prefetch');
    history.replaceState(history.state, '', currentAddress);
  }
  const script = document.querySelector('script[data-ss-assets]');
  const root = document.querySelector('[data-ss-loader]');
  if (!script || !root) return;
  const title = 'SYNA đang chuẩn bị trải nghiệm cho bạn...';
  const subtitle = 'Đang tải nội dung, vui lòng chờ một chút';
  const assets = new URL(script.dataset.ssAssets + '/', location.href);
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const tasks = new Map();
  const regions = new WeakMap();
  let sequence = 0;
  const picture = root.querySelector('[data-ss-frame]');
  const mascotUrls = Array.from({length:6},(_,index)=>new URL('images/syna-running/run-0'+(index+1)+'-v2.webp',assets).href);
  let framesReady, frameTimer, frameIndex=0, peakTasks=0;
  const messages = {
    timeout: ['Máy chủ phản hồi lâu hơn dự kiến', 'Yêu cầu đã hết thời gian chờ. Bạn có thể thử tải lại.'],
    offline: ['Kết nối mạng đang bị gián đoạn', 'Vui lòng kiểm tra kết nối rồi thử tải lại.'],
    server: ['Chưa thể tải nội dung lúc này', 'Máy chủ đang gặp sự cố. Vui lòng thử lại sau một chút.'],
    invalid: ['Nội dung trả về chưa hợp lệ', 'Vui lòng thử tải lại để lấy nội dung mới.'],
  };

  function preload() {
    if (!picture || root.hidden) return Promise.resolve();
    if (!framesReady) {
      const urls=reduced.matches?mascotUrls.slice(0,1):mascotUrls;
      framesReady=Promise.all(urls.map(url=>{
        const image=new Image();image.fetchPriority='low';image.src=url;
        return image.decode().catch(()=>undefined);
      }));
    }
    if (!picture.hasAttribute('src')) picture.src=mascotUrls[0];
    return framesReady.then(syncAnimation);
  }

  function syncAnimation() {
    clearTimeout(frameTimer);
    root.classList.toggle('ss-loading--paused', document.hidden);
    const remaining=[...tasks.values()].filter(task=>!task.target).length;
    root.dataset.ssPace=remaining>0 && peakTasks-remaining>=Math.ceil(peakTasks/2)?'fast':'normal';
    if (root.hidden || document.hidden || reduced.matches || root.dataset.ssState!=='loading' || !picture?.hasAttribute('src')) return;
    const step=()=>{
      if(root.hidden || document.hidden || reduced.matches || root.dataset.ssState!=='loading')return;
      frameIndex=(frameIndex+1)%6;
      picture.src=mascotUrls[frameIndex];picture.dataset.ssFrameIndex=String(frameIndex+1);
      frameTimer=setTimeout(step,root.dataset.ssPace==='fast'?55:85);
    };
    frameTimer=setTimeout(step,root.dataset.ssPace==='fast'?55:85);
  }

  function finalStride() {
    if(root.hidden || reduced.matches || document.hidden)return;
    const scene=root.querySelector('.ss-loading__scene')?.cloneNode(true);
    if(!scene)return;
    scene.classList.add('ss-loading__finish');
    const image=scene.querySelector('[data-ss-frame]');
    if(image){
      image.src=mascotUrls[(frameIndex+1)%6];
      image.removeAttribute('data-ss-frame');
      image.classList.replace('ss-loading__syna','ss-loading__finish-frame');
    }
    document.body.append(scene);
    setTimeout(()=>scene.remove(),150);
  }

  function state(kind = 'loading') {
    root.dataset.ssState = kind;
    const copy = messages[kind] || [title, subtitle];
    root.querySelector('[data-ss-loading-title]').textContent = copy[0];
    root.querySelector('[data-ss-loading-subtitle]').textContent = copy[1];
    root.querySelector('[data-ss-retry]').hidden = kind === 'loading';
    syncAnimation();
  }

  function shellError(kind) {
    document.body.dataset.storefrontPreview = kind;
    root.hidden = false;
    state(kind);
  }

  function begin(options = {}) {
    const target = options.target || null;
    const id = ++sequence;
    let panel;
    let showTimer;
    let deadline;
    if (target) {
      regions.get(target)?.end();
      target.querySelector('.ss-region-feedback')?.remove();
      target.setAttribute('aria-busy', 'true');
    }
    const finish = () => {
      if (!tasks.has(id)) return;
      clearTimeout(showTimer);
      clearTimeout(deadline);
      tasks.delete(id);
      panel?.remove();
      if (target && regions.get(target) === handle) {
        target.setAttribute('aria-busy', 'false');
        target.classList.remove('ss-region-host');
        regions.delete(target);
      }
      if (!target && ![...tasks.values()].some(task => !task.target)) {
        if(!root.classList.contains('ss-loading--navigation'))finalStride();
        root.hidden = true;
        peakTasks=0;
        document.documentElement.removeAttribute('data-ss-page-busy');
        syncAnimation();
      }
      else syncAnimation();
    };
    const fail = (kind = 'server') => {
      if (!tasks.has(id)) return;
      const current = !target || regions.get(target) === handle;
      finish();
      if (!current) return;
      if (!target) {
        if ([...tasks.values()].some(task => !task.target)) return;
        root.hidden = false;
        state(kind);
        const retry = root.querySelector('[data-ss-retry]');
        retry.href = options.retryUrl || location.href;
        retry.onclick = options.retry ? event => { event.preventDefault(); root.hidden = true; options.retry(); } : null;
        retry.focus({ preventScroll: true });
      } else {
        panel = document.createElement('div');
        panel.className = 'ss-region-feedback ss-region-feedback--error';
        panel.setAttribute('role', 'alert');
        const copy = document.createElement('p');
        copy.textContent = (messages[kind] || messages.server).join('. ');
        const retry = document.createElement('button');
        retry.type = 'button';
        retry.textContent = 'Thử tải lại';
        retry.addEventListener('click', () => { panel.remove(); options.retry?.(); });
        panel.append(copy, retry);
        target.prepend(panel);
      }
    };
    const handle = { end: finish, fail, target, navigation: options.navigation === true };
    tasks.set(id, handle);
    if(!target)peakTasks=Math.max(peakTasks,[...tasks.values()].filter(task=>!task.target).length);
    syncAnimation();
    if (target) regions.set(target, handle);
    showTimer = setTimeout(() => {
      if (target) {
        target.classList.add('ss-region-host');
        panel = document.createElement('div');
        panel.className = 'ss-region-feedback';
        panel.setAttribute('role', 'status');
        panel.setAttribute('aria-label', 'Đang tải sản phẩm');
        const skeleton = document.querySelector('[data-ss-skeleton-template]');
        if (skeleton) panel.append(skeleton.content.cloneNode(true));
        else panel.textContent = subtitle;
        target.append(panel);
      } else {
        root.dataset.ssRoute = options.route || new URL(options.retryUrl || location.href, location.href).searchParams.get('r') || 'home';
        const outline=root.querySelector('[data-ss-outline-content]');
        const skeleton=document.querySelector('[data-ss-skeleton-template]');
        if(outline && skeleton)outline.replaceChildren(skeleton.content.cloneNode(true));
        root.hidden = false;
        state();
        document.documentElement.dataset.ssPageBusy = 'true';
        root.querySelector('[data-ss-retry]').onclick = null;
        preload();
      }
    }, 250);
    if (options.timeout !== false) deadline = setTimeout(() => fail('timeout'), options.timeout || (options.navigation
      ? globalThis.skinSyntaxStorefront?.navigationTimeoutMs || 45000 : 20000));
    return handle;
  }

  async function request(url, init = {}, options = {}) {
    const controller = new AbortController();
    const abort = () => controller.abort();
    let timedOut = false;
    let timer;
    let feedback;
    if (init.signal?.aborted) controller.abort();
    init.signal?.addEventListener('abort', abort, { once: true });
    try {
      // Dispatch the network request before any loader DOM work, even when
      // the browser is busy rendering a large catalog or closing old feedback.
      const pending = fetch(url, { ...init, signal: controller.signal });
      feedback = begin({ ...options, timeout: false });
      const work = (async () => {
        const response = await pending;
        if (!response.ok) {
          const kind = [408, 504].includes(response.status) ? 'timeout' : 'server';
          throw Object.assign(new Error('HTTP ' + response.status), { kind, status: response.status });
        }
        const data = options.type === 'json' ? await response.json() : await response.text();
        return { response, data };
      })();
      const result = await Promise.race([work, new Promise((_, reject) => {
        timer = setTimeout(() => {
          timedOut = true;
          controller.abort();
          reject(Object.assign(new Error('Request timeout'), { kind: 'timeout' }));
        }, options.timeout || 20000);
      })]);
      if (options.validate && !options.validate(result)) throw Object.assign(new Error('Invalid response'), { kind: 'invalid' });
      feedback.end();
      return result;
    } catch (error) {
      feedback ||= begin({ ...options, timeout: false });
      if (init.signal?.aborted) feedback.end();
      else if (timedOut) feedback.fail('timeout');
      else if (!navigator.onLine) feedback.fail('offline');
      else feedback.fail(error instanceof SyntaxError ? 'invalid' : error.kind || 'server');
      throw error;
    } finally {
      clearTimeout(timer);
      init.signal?.removeEventListener('abort', abort);
    }
  }

  function clear() {
    for (const task of [...tasks.values()]) task.end();
    if (!document.body.classList.contains('ss-shell')) root.hidden = true;
    syncAnimation();
  }
  function trackLink(event) {
    const link = event.target.closest?.('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
      || link.hasAttribute('download') || (link.target && link.target !== '_self') || link.matches('[data-ss-no-loading], [data-bs-toggle]')) return;
    const next = new URL(link.href, location.href);
    // Keep the current page visible until the product document is ready.
    // A global mask here would hide the benefit of hover prefetch.
    if (next.origin !== location.origin || !/^https?:$/.test(next.protocol) || next.searchParams.get('r') === 'chitiet'
      || (next.pathname === location.pathname && next.search === location.search && next.href.includes('#'))) return;
    // Other document handlers (login, cart, tabs) may still cancel this click.
    setTimeout(() => { if (!event.defaultPrevented) begin({ retryUrl: next.href, navigation:true }); }, 0);
  }
  function trackSubmit(event) {
    const form = event.target;
    if (event.defaultPrevented || form.method.toLowerCase() !== 'get' || form.matches('[data-live-filter]')
      || (form.target && form.target !== '_self') || new URL(form.action, location.href).origin !== location.origin) return;
    setTimeout(() => {
      if (!event.defaultPrevented) begin({ retry: () => form.requestSubmit(event.submitter || undefined), navigation:true });
    }, 0);
  }
  if (!document.body.classList.contains('ss-shell')) {
    document.addEventListener('DOMContentLoaded', () => {
      // home-preview.js handles snapshot-enabled routes first. A subpath or
      // extra product parameter may render a live page outside that allowlist.
      const current = new URL(location.href);
      if (current.searchParams.get('__ss_home_fresh') !== '1') return;
      current.searchParams.delete('__ss_home_fresh');
      history.replaceState(history.state, '', current);
    });
    if (window.navigation) {
      // Observe actual navigations, including keyboard and location changes.
      window.navigation.addEventListener('navigate', event => {
        const next = new URL(event.destination.url);
        if (event.destination.sameDocument || next.origin !== location.origin || event.formData || next.searchParams.get('r') === 'chitiet'
          || event.downloadRequest != null || event.sourceElement?.matches('[data-ss-no-loading]')) return;
        const feedback = begin({ retryUrl: next.href, navigation:true });
        event.signal.addEventListener('abort', feedback.end, { once: true });
      });
    } else {
      document.addEventListener('click', trackLink);
      document.addEventListener('submit', trackSubmit);
    }
  }
  window.addEventListener('pageshow', event => { if (event.persisted) clear(); });
  window.addEventListener('pagehide', clear);
  document.addEventListener('visibilitychange', syncAnimation);
  reduced.addEventListener('change', () => {
    syncAnimation();
    if (!root.hidden && root.dataset.ssState === 'loading') preload();
  });

  const productImages = '.product-card img, .detail-main-img, .detail-thumbs img';
  function watchImage(image) {
    if (image.complete || image.classList.contains('ss-image-loading')) return;
    image.classList.add('ss-image-loading');
    const done = () => {
      image.classList.remove('ss-image-loading');
      image.removeEventListener('load', done);
      image.removeEventListener('error', done);
      clearTimeout(timer);
    };
    const timer = setTimeout(done, 20000);
    image.addEventListener('load', done);
    image.addEventListener('error', done);
  }
  const main = document.querySelector('main');
  if (main && !document.body.classList.contains('ss-shell')) {
    main.querySelectorAll(productImages).forEach(watchImage);
    new MutationObserver(records => {
      for (const record of records) {
        if (record.type === 'attributes' && record.target.matches(productImages)) watchImage(record.target);
        for (const node of record.addedNodes) {
          if (node.nodeType !== Node.ELEMENT_NODE) continue;
          if (node.matches(productImages)) watchImage(node);
          if (node.childElementCount) node.querySelectorAll(productImages).forEach(watchImage);
        }
      }
    }).observe(main, { childList: true, subtree: true, attributeFilter: ['src', 'srcset'] });
  }
  window.SkinSyntaxLoading = { begin, request, preload, shellError };
  if (!root.hidden && root.dataset.ssState === 'loading') preload();
})();
