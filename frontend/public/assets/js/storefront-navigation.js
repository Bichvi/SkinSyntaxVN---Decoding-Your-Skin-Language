(function () {
  'use strict';

  const navs = document.querySelectorAll('[data-storefront-nav]');
  const sections = Array.from(document.querySelectorAll('[data-nav-section]'), (element) => ({
    disclosure: element.matches('details') ? element : null,
    nav: element.closest('[data-storefront-nav]'),
    button: element.querySelector('[data-nav-trigger]'),
    panel: element.querySelector('[data-nav-panel]')
  }));
  const hover = matchMedia('(hover: hover) and (pointer: fine)');
  let current = null;
  let pinned = false;
  let closeTimer;

  function close(restoreFocus = false) {
    if (!current) return;
    clearTimeout(closeTimer);
    const { button, panel, disclosure } = current;
    if (disclosure) disclosure.open = false;
    else panel.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    current = null;
    pinned = false;
    if (restoreFocus) button.focus();
  }

  function open(section, lock = false) {
    if (current !== section) close();
    clearTimeout(closeTimer);
    current = section;
    pinned = lock;
    section.button.setAttribute('aria-expanded', 'true');
    if (section.disclosure) section.disclosure.open = true;
    else section.panel.hidden = false;
  }

  for (const section of sections) {
    if (section.disclosure) {
      section.disclosure.addEventListener('pointerenter', () => clearTimeout(closeTimer));
      section.disclosure.addEventListener('pointerleave', (event) => {
        if (event.pointerType !== 'mouse') return;
        closeTimer = setTimeout(() => {
          if (current === section && !pinned && !section.panel.contains(document.activeElement)) close();
        }, 160);
      });
    }
    section.button.addEventListener('pointerenter', (event) => {
      if (!hover.matches || event.pointerType !== 'mouse' || pinned || current?.panel.contains(document.activeElement)) return;
      open(section);
    });
    section.button.addEventListener('click', (event) => {
      if (section.disclosure) event.preventDefault();
      if (current === section && pinned) close();
      else open(section, true);
    });
    section.button.addEventListener('keydown', (event) => {
      if (event.key !== 'ArrowDown') return;
      event.preventDefault();
      open(section, true);
      section.panel.querySelector('a')?.focus();
    });
  }

  for (const trigger of document.querySelectorAll('[data-auth-hover]')) {
    let timer;
    trigger.addEventListener('pointerenter', (event) => {
      if (!hover.matches || event.pointerType !== 'mouse') return;
      timer = setTimeout(() => {
        if (!trigger.matches(':hover') || !window.bootstrap?.Modal ||
            document.querySelector('.modal.show, .offcanvas.show')) return;
        close();
        trigger.click();
      }, 450);
    });
    trigger.addEventListener('pointerleave', () => clearTimeout(timer));
    trigger.addEventListener('click', () => clearTimeout(timer));
  }

  const accountOpenedByHover = new WeakSet();
  let accountCloseTimer;
  document.addEventListener('hidden.bs.dropdown', (event) => {
    const account = event.target.closest('[data-guest-account-hover]');
    if (account) accountOpenedByHover.delete(account);
  });
  document.addEventListener('pointerover', (event) => {
    if (!hover.matches || event.pointerType !== 'mouse') return;
    const account = event.target.closest('[data-guest-account-hover]');
    if (!account) return;
    clearTimeout(accountCloseTimer);
    const trigger = account.querySelector('.header-account-toggle');
    if (account.contains(event.relatedTarget) || trigger?.getAttribute('aria-expanded') !== 'false' ||
        !window.bootstrap?.Dropdown || document.querySelector('.modal.show, .offcanvas.show')) return;
    close();
    window.bootstrap.Dropdown.getOrCreateInstance(trigger).show();
    accountOpenedByHover.add(account);
  });
  document.addEventListener('pointerout', (event) => {
    if (event.pointerType !== 'mouse') return;
    const account = event.target.closest('[data-guest-account-hover]');
    if (!accountOpenedByHover.has(account) || account.contains(event.relatedTarget)) return;
    accountCloseTimer = setTimeout(() => {
      if (account.matches(':hover') || account.querySelector('.dropdown-menu').contains(document.activeElement)) return;
      const trigger = account.querySelector('.header-account-toggle');
      window.bootstrap.Dropdown.getInstance(trigger)?.hide();
      accountOpenedByHover.delete(account);
    }, 160);
  });

  for (const nav of navs) {
    nav.addEventListener('pointerleave', () => {
      if (current?.nav === nav && !current.disclosure && !pinned && !current.panel.contains(document.activeElement)) close();
    });
    nav.addEventListener('focusout', (event) => {
      if (current?.nav === nav && event.relatedTarget && !nav.contains(event.relatedTarget)) close();
    });
  }
  document.addEventListener('pointerdown', (event) => {
    if (current && !event.target.closest('[data-nav-section]')) {
      close(current.panel.contains(document.activeElement));
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && current) {
      event.preventDefault();
      close(current.nav.contains(document.activeElement));
    }
  });
  matchMedia('(min-width: 992px)').addEventListener('change', () => close());

  for (const link of document.querySelectorAll('[data-header-syna]')) {
    link.addEventListener('click', (event) => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || typeof window.openSynaChat !== 'function') return;
      event.preventDefault();
      close();
      window.openSynaChat();
    });
  }
})();
