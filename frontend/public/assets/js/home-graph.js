(function () {
  'use strict';
 function initializeConcern() {
  var root = document.getElementById('home-graph-concern');
  if (!root || root.dataset.concernBound) return;
  root.dataset.concernBound='1';
  var grid = document.getElementById('home-graph-concern-grid');
  if (!grid) return;
  var base = (root.getAttribute('data-base-url') || '').replace(/\/+$/, '');
  var chips = root.querySelectorAll('[data-concern-key]');
  var controller = null;
  var current = '';

  function showError() {
    grid.innerHTML = '<div class="col-12 text-center py-4" data-concern-error>' +
      '<p class="text-muted mb-2">Chưa tải được, thử lại</p>' +
      '<button type="button" class="btn btn-sm btn-outline-success" data-retry>Thử lại</button></div>';
    grid.removeAttribute('aria-busy');
  }

  function select(key) {
    for (var i = 0; i < chips.length; i++) {
      var on = chips[i].getAttribute('data-concern-key') === key;
      chips[i].setAttribute('aria-selected', on ? 'true' : 'false');
      chips[i].classList.toggle('btn-success', on);
      chips[i].classList.toggle('btn-outline-secondary', !on);
    }
  }

  async function load(key) {
    if (controller) controller.abort();
    controller = new AbortController();
    var mine = controller;
    current = key;
    select(key);
    const url = base + '/index.php?r=home_concern&c=' + encodeURIComponent(key);
    const options = {
      credentials: 'same-origin',
      cache: 'no-store',
      signal: mine.signal
    };
    const loading = window.SkinSyntaxLoading;
    const valid = html => /data-rec-section="concern"|data-concern-empty|data-concern-error/.test(html);
    let timer;
    try {
      let html;
      if (loading) {
        const result = await loading.request(url, options, {
          target: grid, retry: () => load(key), validate: result => valid(result.data)
        });
        html = result.data;
      } else {
        timer = setTimeout(() => mine.abort(), 20000);
        const response = await fetch(url, options);
        html = await response.text();
        if (!response.ok || !valid(html)) throw new Error('Invalid product grid');
      }
      if (mine !== controller) return;
      grid.innerHTML = html;
    } catch {
      if (mine !== controller) return;
      if (!loading) showError();
      else {
        // Previous products belong to the previous chip. Keep only the retry feedback.
        const alert = grid.querySelector('[role="alert"]');
        if (alert) grid.replaceChildren(alert);
      }
    } finally {
      clearTimeout(timer);
    }
  }

  root.addEventListener('click', function (e) {
    var t = e.target;
    if (!t || !t.closest) return;
    var chip = t.closest('[data-concern-key]');
    if (chip && root.contains(chip)) {
      var k = chip.getAttribute('data-concern-key');
      if (k && k !== current) load(k);
      return;
    }
    var retry = t.closest('[data-retry]');
    if (retry && grid.contains(retry)) {
      var sel = root.querySelector('[data-concern-key][aria-selected="true"]');
      var rk = current || (sel ? sel.getAttribute('data-concern-key') : '');
      if (rk) load(rk);
    }
  });

  var initial = root.querySelector('[data-concern-key][aria-selected="true"]');
  current = initial ? initial.getAttribute('data-concern-key') : '';
 }
 document.addEventListener('home-graph:ready', initializeConcern);
 initializeConcern();
})();
