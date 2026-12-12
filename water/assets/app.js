/* ==========================================================================
   Gujarati Water Jar and Filter Water Business Management System
   Vanilla JavaScript, no library.

   Dark mode, mobile navigation, confirmations, toasts, order calculator,
   print helper and live updates. Live updates poll api.php every 5 seconds
   and swap only #app-main, so the other partner's order, payment or stock
   change appears without a refresh. A form being typed in is never wiped:
   a Gujarati pill is shown instead and the partner chooses when to load it.

   Handlers are delegated from document, so content swapped in by the live
   update works at once with nothing to rebind.
   ========================================================================== */

(function () {
  'use strict';

  var THEME_KEY = 'water-theme';
  var POLL_MS = 5000;
  var TOAST_MS = 5200;
  var CONFIRM_DEFAULT = 'શું તમે ખાતરી કરો છો કે આ કામ કરવું છે?';
  var LIVE_PILL_TEXT = 'નવી માહિતી આવી છે, જોવા માટે દબાવો';

  /* ----------------------------------------------------------------------
     Dark mode. Applied here, before anything else runs, so a saved dark
     theme is on the root element as early as this script can manage.
     Default is the clean white theme until the partner chooses dark.
     ---------------------------------------------------------------------- */

  function storedTheme() {
    try {
      var value = window.localStorage.getItem(THEME_KEY);
      return value === 'dark' || value === 'light' ? value : null;
    } catch (err) {
      return null;
    }
  }

  function currentTheme() {
    return document.documentElement.getAttribute('data-theme') === 'dark'
      ? 'dark'
      : 'light';
  }

  function applyTheme(theme, save) {
    var next = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', next);
    if (save) {
      try {
        window.localStorage.setItem(THEME_KEY, next);
      } catch (err) {
        /* Private mode or storage full: theme still applies for this page. */
      }
    }
    var toggles = document.querySelectorAll(
      '[data-dark-toggle], .dark-toggle, #dark-toggle, [data-theme-toggle], .theme-toggle, #theme-toggle'
    );
    Array.prototype.forEach.call(toggles, function (toggle) {
      toggle.setAttribute('aria-pressed', next === 'dark' ? 'true' : 'false');
      if (toggle.tagName === 'INPUT' && toggle.type === 'checkbox') {
        toggle.checked = next === 'dark';
      }
    });
    return next;
  }

  applyTheme(storedTheme() || currentTheme(), false);

  /* ---------- Small helpers ---------- */

  function all(selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
  }

  function closestOf(target, selector) {
    if (!target || target.nodeType !== 1) {
      target = target && target.parentElement;
    }
    return target && target.closest ? target.closest(selector) : null;
  }

  function mainEl() {
    return document.getElementById('app-main');
  }

  function isLoginPage() {
    var main = mainEl();
    return (
      (document.body && document.body.getAttribute('data-page') === 'login') ||
      (main && main.getAttribute('data-page') === 'login')
    );
  }

  function formatMoney(amount) {
    var value = Number(amount) || 0;
    var text = Math.abs(value).toLocaleString('en-IN', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
    return (value < 0 ? '-' : '') + '₹' + text;
  }

  /* ----------------------------------------------------------------------
     Mobile navigation, sidebar drawer and more drawer
     ---------------------------------------------------------------------- */

  function ensureBackdrop() {
    var backdrop = document.querySelector(
      '#sidebar-overlay, .sidebar-overlay, .backdrop, .drawer-backdrop, .nav-backdrop, .scrim'
    );
    if (!backdrop) {
      backdrop = document.createElement('div');
      backdrop.className = 'backdrop';
      backdrop.setAttribute('data-nav-close', '');
      document.body.appendChild(backdrop);
    }
    return backdrop;
  }

  function setExpanded(selector, open) {
    all(selector).forEach(function (button) {
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  function closeDrawers() {
    document.body.classList.remove('nav-open', 'sidebar-open', 'drawer-open', 'more-open');
    all('.sidebar.open, .more-drawer.open, .sidebar-overlay.open, .backdrop.open, .drawer-backdrop.open, .nav-backdrop.open, .scrim.open')
      .forEach(function (el) { el.classList.remove('open'); });
    setExpanded(
      '[data-nav-toggle], [data-menu-toggle], [data-more-toggle], ' +
      '[data-drawer-toggle], .menu-btn, .nav-toggle, .more-toggle',
      false
    );
  }

  function openSidebar() {
    var sidebar = document.querySelector('.sidebar');
    if (!sidebar) { return false; }
    closeDrawers();
    ensureBackdrop().classList.add('open');
    sidebar.classList.add('open');
    document.body.classList.add('nav-open', 'sidebar-open');
    setExpanded('[data-nav-toggle], [data-menu-toggle], .menu-btn, .nav-toggle', true);
    return true;
  }

  function openMoreDrawer() {
    var drawer = document.querySelector('.more-drawer');
    /* No more drawer in the markup: the sidebar holds the same menu. */
    if (!drawer) { return openSidebar(); }
    closeDrawers();
    ensureBackdrop().classList.add('open');
    drawer.classList.add('open');
    document.body.classList.add('drawer-open', 'more-open');
    setExpanded('[data-more-toggle], [data-drawer-toggle], .more-toggle', true);
    return true;
  }

  function toggleSidebar() {
    if (document.body.classList.contains('nav-open')) {
      closeDrawers();
    } else {
      openSidebar();
    }
  }

  function toggleMoreDrawer() {
    if (document.body.classList.contains('more-open') ||
        document.body.classList.contains('drawer-open')) {
      closeDrawers();
    } else {
      openMoreDrawer();
    }
  }

  /* ---------- Modal (optional markup, safe when absent) ---------- */

  function closeModal(modal) {
    if (!modal) { return; }
    modal.classList.remove('open', 'show');
    if (modal.tagName === 'DIALOG' && typeof modal.close === 'function' && modal.open) {
      modal.close();
    }
    document.body.classList.remove('modal-open');
  }

  function openModal(reference) {
    if (!reference) { return; }
    var modal = null;
    try {
      modal = document.querySelector(
        reference.charAt(0) === '#' || reference.charAt(0) === '.'
          ? reference
          : '#' + reference
      );
    } catch (err) {
      modal = document.getElementById(reference);
    }
    if (!modal) { return; }
    modal.removeAttribute('hidden');
    if (modal.tagName === 'DIALOG' && typeof modal.showModal === 'function') {
      if (!modal.open) { modal.showModal(); }
    } else {
      modal.classList.add('open');
    }
    document.body.classList.add('modal-open');
    var first = modal.querySelector('input, select, textarea, button');
    if (first) { first.focus(); }
  }

  /* ---------- Toasts ---------- */

  function dismissToast(toast) {
    if (!toast || toast.classList.contains('hide')) { return; }
    toast.classList.add('hide');
    window.setTimeout(function () {
      if (toast.parentNode) { toast.parentNode.removeChild(toast); }
    }, 280);
  }

  function initToasts(root) {
    all('.toast:not([data-toast-ready])', root).forEach(function (toast) {
      toast.setAttribute('data-toast-ready', '1');
      var raw = toast.getAttribute('data-timeout');
      var ms = raw === null || raw === '' ? TOAST_MS : parseInt(raw, 10);
      if (!isFinite(ms) || ms <= 0) { return; } /* 0 keeps it until closed. */
      window.setTimeout(function () { dismissToast(toast); }, ms);
    });
  }

  /* ----------------------------------------------------------------------
     Order form calculator

     Pairs are matched by the attribute value first:
       <input data-calc-qty="normal"> <input data-calc-price="normal">
     With no value they are matched inside the same row, then by position.
     Readouts: [data-calc-total], [data-calc-subtotal], [data-calc-line="key"].
     [data-calc-discount] is subtracted and [data-calc-add] is added, only
     when the page marks a field that way. A readout that is an input gets a
     plain number, anything else gets Gujarati friendly rupee text, unless
     data-calc-format="plain".
     ---------------------------------------------------------------------- */

  function numberOf(el) {
    if (!el) { return 0; }
    var raw = 'value' in el && el.value !== undefined ? el.value : el.textContent;
    var value = parseFloat(String(raw == null ? '' : raw).replace(/[₹,\s]/g, ''));
    return isFinite(value) ? value : 0;
  }

  function writeAmount(el, amount) {
    if (!el) { return; }
    var plain = el.getAttribute('data-calc-format') === 'plain';
    if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') {
      el.value = (Number(amount) || 0).toFixed(2);
    } else {
      el.textContent = plain ? (Number(amount) || 0).toFixed(2) : formatMoney(amount);
    }
  }

  function priceFor(qtyEl, prices, index) {
    var key = qtyEl.getAttribute('data-calc-qty');
    if (key) {
      var byKey = prices.filter(function (price) {
        return price.getAttribute('data-calc-price') === key;
      })[0];
      if (byKey) { return byKey; }
    }
    var row = qtyEl.closest('tr, .calc-row, .item-row, .order-item, .row');
    if (row) {
      var inRow = row.querySelector('[data-calc-price]');
      if (inRow) { return inRow; }
    }
    return prices[index] || (prices.length === 1 ? prices[0] : null);
  }

  function recalc(container) {
    if (!container) { return 0; }
    var quantities = all('[data-calc-qty]', container);
    if (!quantities.length) { return 0; }
    var prices = all('[data-calc-price]', container);
    var subtotal = 0;

    quantities.forEach(function (qtyEl, index) {
      var line = numberOf(qtyEl) * numberOf(priceFor(qtyEl, prices, index));
      subtotal += line;
      var key = qtyEl.getAttribute('data-calc-qty');
      if (key) {
        all('[data-calc-line]', container)
          .filter(function (el) { return el.getAttribute('data-calc-line') === key; })
          .forEach(function (el) { writeAmount(el, line); });
      }
    });

    var total = subtotal;
    all('[data-calc-discount]', container).forEach(function (el) { total -= numberOf(el); });
    all('[data-calc-add]', container).forEach(function (el) { total += numberOf(el); });

    all('[data-calc-subtotal]', container).forEach(function (el) { writeAmount(el, subtotal); });
    all('[data-calc-total]', container).forEach(function (el) { writeAmount(el, total); });
    return total;
  }

  function calcContainerOf(el) {
    return el ? el.closest('form, [data-calc]') : null;
  }

  function initCalculators(root) {
    var seen = [];
    all('[data-calc-qty]', root).forEach(function (qtyEl) {
      var container = calcContainerOf(qtyEl);
      if (container && seen.indexOf(container) === -1) {
        seen.push(container);
        recalc(container);
      }
    });
  }

  /* ----------------------------------------------------------------------
     Unsaved work guard

     Only forms inside #app-main count, because that is the only part a live
     update replaces. The topbar search box is never swapped, so typing in
     it must not hold back a new order.
     ---------------------------------------------------------------------- */

  var dirtyForms = [];
  var initialValues = typeof WeakMap === 'function' ? new WeakMap() : null;

  function markDirty(form) {
    if (form && dirtyForms.indexOf(form) === -1) { dirtyForms.push(form); }
  }

  function fieldValue(el) {
    if (!el) { return ''; }
    if (el.type === 'checkbox' || el.type === 'radio') {
      return el.checked ? '1' : '0';
    }
    return el.value === undefined ? '' : String(el.value);
  }

  function valueChanged(el) {
    if (!el || !/^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) { return false; }
    if (initialValues && initialValues.has(el)) {
      return fieldValue(el) !== initialValues.get(el);
    }
    if (el.type === 'checkbox' || el.type === 'radio') {
      return el.checked !== el.defaultChecked;
    }
    if (el.tagName === 'SELECT') { return false; }
    return String(el.value || '') !== String(el.defaultValue || '');
  }

  function hasUnsavedWork() {
    var main = mainEl();
    if (!main) { return false; }
    dirtyForms = dirtyForms.filter(function (form) {
      return form.isConnected && main.contains(form);
    });
    if (dirtyForms.length) { return true; }
    var active = document.activeElement;
    return !!(active && main.contains(active) && valueChanged(active));
  }

  document.addEventListener('focusin', function (event) {
    var el = event.target;
    if (initialValues && el && /^(INPUT|SELECT|TEXTAREA)$/.test(el.tagName) &&
        !initialValues.has(el)) {
      initialValues.set(el, fieldValue(el));
    }
  });

  function onFieldEvent(event) {
    var el = event.target;
    if (!el || el.nodeType !== 1) { return; }

    var main = mainEl();
    var form = el.closest ? el.closest('form') : null;
    if (main && form && main.contains(form) &&
        !form.hasAttribute('data-live-ignore') &&
        el.type !== 'hidden' && el.type !== 'submit' && el.type !== 'button') {
      markDirty(form);
    }

    var container = calcContainerOf(el);
    if (container && container.querySelector('[data-calc-qty]')) {
      recalc(container);
    }
  }

  document.addEventListener('input', onFieldEvent);
  document.addEventListener('change', onFieldEvent);

  /* Opt in search debounce only: a field must ask for it by attribute, the
     form must be a GET form, and nothing else on the page is submitted. */
  var searchTimer = null;
  document.addEventListener('input', function (event) {
    var el = event.target;
    if (!el || !el.matches || !el.matches('[data-debounce-search], [data-auto-submit]')) {
      return;
    }
    var form = el.closest('form');
    if (!form || (form.getAttribute('method') || 'get').toLowerCase() !== 'get') { return; }
    window.clearTimeout(searchTimer);
    searchTimer = window.setTimeout(function () {
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
    }, 450);
  });

  /* ----------------------------------------------------------------------
     Live updates: poll the version, swap #app-main on change
     ---------------------------------------------------------------------- */

  var pollTimer = null;
  var pollInFlight = false;
  var refreshInFlight = false;
  var pollingStopped = false;
  var pendingVersion = null;

  function notificationCount(data) {
    if (!data) { return null; }
    var value = data.notifications;
    if (value === undefined) { value = data.notification_count; }
    if (value === undefined) { value = data.bell; }
    if (value === undefined) { value = data.count; }
    if (Array.isArray(value)) { return value.length; }
    if (value && typeof value === 'object') {
      value = value.count !== undefined ? value.count : value.total;
    }
    var count = parseInt(value, 10);
    return isFinite(count) ? count : null;
  }

  function updateBell(count) {
    if (count === null || count === undefined || !isFinite(count)) { return; }
    all('.bell-count, [data-bell-count], #bell-count').forEach(function (el) {
      el.textContent = count > 99 ? '99+' : String(count);
      if (count > 0) {
        el.removeAttribute('hidden');
        el.style.display = '';
      } else {
        el.setAttribute('hidden', '');
      }
    });
    all('.notification-bell, .bell').forEach(function (bell) {
      bell.setAttribute('aria-label', count > 0 ? 'સૂચનાઓ: ' + count : 'સૂચનાઓ');
    });
  }

  function livePill() {
    var pill = document.getElementById('live-pill');
    if (!pill) {
      pill = document.createElement('button');
      pill.type = 'button';
      pill.id = 'live-pill';
      pill.className = 'live-pill';
      pill.textContent = LIVE_PILL_TEXT;
      document.body.appendChild(pill);
    }
    return pill;
  }

  function showLivePill() { livePill().classList.add('show'); }

  function hideLivePill() {
    var pill = document.getElementById('live-pill');
    if (pill) { pill.classList.remove('show'); }
  }

  function apiUrl() {
    /* Relative to the current path, so it works at the domain root and in
       a sub folder alike. */
    return new URL('api.php?action=version', window.location.href).toString();
  }

  function fragmentUrl() {
    var url = new URL(window.location.href);
    url.searchParams.set('fragment', '1');
    return url.toString();
  }

  function initDynamic(root) {
    initCalculators(root || document);
    initToasts(root || document);
    applyTheme(currentTheme(), false);
  }

  function refreshContent(version) {
    var main = mainEl();
    if (!main || refreshInFlight) { return Promise.resolve(false); }
    refreshInFlight = true;
    var scrollY = window.scrollY;

    return fetch(fragmentUrl(), {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'X-Requested-With': 'fetch', 'Accept': 'text/html' }
    }).then(function (response) {
      if (response.status === 401 || response.status === 403) {
        pollingStopped = true;
        return null;
      }
      if (!response.ok) { throw new Error('fragment ' + response.status); }
      return response.text();
    }).then(function (html) {
      if (html === null || html === undefined) { return false; }

      var content = html;
      var freshVersion = version;
      /* The contract says fragment=1 returns page content only. If a full
         page ever comes back, take its #app-main rather than nesting one
         layout inside another. A login page means the session ended. */
      if (/<\s*(html|body|main)\b/i.test(html)) {
        var parsed = new DOMParser().parseFromString(html, 'text/html');
        if ((parsed.body && parsed.body.getAttribute('data-page') === 'login') ||
            parsed.querySelector('.login-wrap, .login-card')) {
          pollingStopped = true;
          window.location.reload();
          return false;
        }
        var fresh = parsed.getElementById('app-main');
        if (fresh) {
          content = fresh.innerHTML;
          if (fresh.getAttribute('data-version')) {
            freshVersion = fresh.getAttribute('data-version');
          }
          if (fresh.getAttribute('data-page')) {
            main.setAttribute('data-page', fresh.getAttribute('data-page'));
          }
        }
      }

      main.innerHTML = content;
      if (freshVersion !== null && freshVersion !== undefined && freshVersion !== '') {
        main.setAttribute('data-version', String(freshVersion));
      }
      dirtyForms = [];
      pendingVersion = null;
      hideLivePill();
      initDynamic(main);
      window.scrollTo(window.scrollX, scrollY);
      document.dispatchEvent(new CustomEvent('water:refreshed', {
        detail: { version: main.getAttribute('data-version') }
      }));
      return true;
    }).catch(function () {
      /* Network blip on a phone: keep what is on screen, try again on the
         next tick or when the pill is tapped. */
      return false;
    }).then(function (result) {
      refreshInFlight = false;
      return result;
    });
  }

  function pollNow() {
    var main = mainEl();
    if (!main || pollingStopped || pollInFlight || refreshInFlight) { return; }
    if (document.hidden || isLoginPage()) { return; }
    if (!main.getAttribute('data-version')) { return; }
    pollInFlight = true;

    fetch(apiUrl(), {
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
    }).then(function (response) {
      if (response.status === 401 || response.status === 403) {
        pollingStopped = true;
        return null;
      }
      if (!response.ok) { throw new Error('version ' + response.status); }
      return response.json();
    }).then(function (data) {
      if (!data) { return; }
      updateBell(notificationCount(data));
      if (data.version === undefined || data.version === null) { return; }

      var fresh = String(data.version);
      var shown = main.getAttribute('data-version');
      if (fresh === shown) {
        pendingVersion = null;
        hideLivePill();
        return;
      }
      pendingVersion = fresh;
      if (hasUnsavedWork()) {
        showLivePill();
      } else {
        refreshContent(fresh);
      }
    }).catch(function () {
      /* Offline or server busy: stay quiet, the next tick retries. */
    }).then(function () {
      pollInFlight = false;
    });
  }

  function startPolling() {
    var main = mainEl();
    /* Never poll on the login page, and never without a version to compare. */
    if (!main || isLoginPage() || !main.getAttribute('data-version')) { return; }
    if (typeof window.fetch !== 'function' || pollTimer) { return; }
    pollTimer = window.setInterval(pollNow, POLL_MS);
    document.addEventListener('visibilitychange', function () {
      if (!document.hidden) { pollNow(); }
    });
    window.addEventListener('online', pollNow);
  }

  /* ----------------------------------------------------------------------
     Confirmations
     ---------------------------------------------------------------------- */

  function confirmMessage(value) {
    var text = String(value == null ? '' : value).trim();
    if (!text || text === '1' || text === 'true' || text === 'yes') {
      return CONFIRM_DEFAULT;
    }
    return text;
  }

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form || form.tagName !== 'FORM') { return; }
    var submitter = event.submitter || null;
    var value = null;
    if (submitter && submitter.hasAttribute('data-confirm')) {
      value = submitter.getAttribute('data-confirm');
    } else if (form.hasAttribute('data-confirm')) {
      value = form.getAttribute('data-confirm');
    }
    if (value !== null && !window.confirm(confirmMessage(value))) {
      event.preventDefault();
      return;
    }
    /* This form is on its way, so it no longer holds a live update back. */
    dirtyForms = dirtyForms.filter(function (item) { return item !== form; });
  });

  /* ----------------------------------------------------------------------
     One delegated click handler for the whole app, so swapped in content
     needs no rebinding.
     ---------------------------------------------------------------------- */

  document.addEventListener('click', function (event) {
    var target = event.target;

    var themeToggle = closestOf(target, '[data-dark-toggle], .dark-toggle, #dark-toggle, [data-theme-toggle], .theme-toggle, #theme-toggle');
    if (themeToggle) {
      if (themeToggle.tagName === 'INPUT' && themeToggle.type === 'checkbox') {
        applyTheme(themeToggle.checked ? 'dark' : 'light', true);
      } else {
        event.preventDefault();
        applyTheme(currentTheme() === 'dark' ? 'light' : 'dark', true);
      }
      return;
    }

    if (closestOf(target, '#live-pill')) {
      event.preventDefault();
      refreshContent(pendingVersion);
      return;
    }

    var printButton = closestOf(target, '[data-print]');
    if (printButton) {
      event.preventDefault();
      window.print();
      return;
    }

    var toastClose = closestOf(target, '.toast-close, [data-toast-close]');
    if (toastClose) {
      event.preventDefault();
      dismissToast(toastClose.closest('.toast'));
      return;
    }

    if (closestOf(target, '[data-more-toggle], [data-drawer-toggle], .more-toggle, #more-toggle')) {
      event.preventDefault();
      toggleMoreDrawer();
      return;
    }

    if (closestOf(target, '[data-nav-toggle], [data-menu-toggle], .menu-btn, .nav-toggle, #menu-btn')) {
      event.preventDefault();
      toggleSidebar();
      return;
    }

    if (closestOf(target,
        '[data-menu-close], [data-nav-close], [data-drawer-close], .drawer-close, ' +
        '#sidebar-overlay, .sidebar-overlay, .backdrop, .drawer-backdrop, .nav-backdrop, .scrim')) {
      closeDrawers();
      return;
    }

    var modalOpen = closestOf(target, '[data-modal-open]');
    if (modalOpen) {
      event.preventDefault();
      openModal(modalOpen.getAttribute('data-modal-open'));
      return;
    }

    var modalClose = closestOf(target, '[data-modal-close], .modal-close');
    if (modalClose) {
      event.preventDefault();
      closeModal(modalClose.closest('.modal, dialog'));
      return;
    }

    if (target && target.classList && target.classList.contains('modal')) {
      closeModal(target);
      return;
    }

    /* Confirm on a link or a plain button. A submit button is confirmed in
       the submit handler above, so the partner is never asked twice, and a
       form carrying data-confirm is not matched by a click inside it. */
    var confirmEl = closestOf(
      target, 'a[data-confirm], button[data-confirm], input[data-confirm]'
    );
    if (confirmEl) {
      var isSubmit = (confirmEl.tagName === 'BUTTON' &&
                      (confirmEl.type === 'submit' || !confirmEl.type)) ||
                     (confirmEl.tagName === 'INPUT' && confirmEl.type === 'submit');
      if (!(isSubmit && confirmEl.closest('form'))) {
        if (!window.confirm(confirmMessage(confirmEl.getAttribute('data-confirm')))) {
          event.preventDefault();
          event.stopPropagation();
          return;
        }
      }
    }

    /* Tapping a menu link on a phone closes the drawer behind it. */
    if (closestOf(target, '.sidebar a, .more-drawer a')) {
      closeDrawers();
    }
  });

  document.addEventListener('keydown', function (event) {
    if (event.key !== 'Escape' && event.key !== 'Esc') { return; }
    var open = document.querySelector('.modal.open, .modal.show');
    if (open) {
      closeModal(open);
      return;
    }
    closeDrawers();
    hideLivePill();
  });

  /* A wider window shows the real sidebar, so no drawer state is left over. */
  var wideQuery = window.matchMedia ? window.matchMedia('(min-width: 1024px)') : null;
  if (wideQuery) {
    var onWide = function (event) { if (event.matches) { closeDrawers(); } };
    if (typeof wideQuery.addEventListener === 'function') {
      wideQuery.addEventListener('change', onWide);
    } else if (typeof wideQuery.addListener === 'function') {
      wideQuery.addListener(onWide);
    }
  }

  /* ---------- Start ---------- */

  function init() {
    initDynamic(document);
    startPolling();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
    /* Script placed after the page content: totals and toasts can be set
       up right away instead of waiting. Init is safe to run twice. */
    if (document.body) { init(); }
  } else {
    init();
  }

  window.WaterApp = {
    applyTheme: applyTheme,
    currentTheme: currentTheme,
    refresh: function () { return refreshContent(pendingVersion); },
    pollNow: pollNow,
    recalc: recalc,
    updateBell: updateBell,
    closeDrawers: closeDrawers,
    formatMoney: formatMoney
  };
})();
