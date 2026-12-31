(function (w, d) {
  'use strict';
  var seen = new Set(), observed = new WeakSet(), goals = new Set(), detailSent = false, purchaseClaiming = false;
  function allowed() {
    return w.ITS_ECOMMERCE_DISABLED !== true && /(?:^|;\s*)cookie_accepted=true(?:;|$)/.test(d.cookie) &&
      !/(?:^|;\s*)(?:analytics_consent|cookie_accepted)=(?:false|denied|0)(?:;|$)/.test(d.cookie);
  }
  function product(p) {
    if (!p || typeof p.id !== 'string' || !p.id || typeof p.name !== 'string' || !p.name) return null;
    var out = {id:p.id, name:p.name};
    ['brand','category','variant','list'].forEach(function (k) { if (typeof p[k] === 'string' && p[k]) out[k] = p[k]; });
    if (out.category) out.category = out.category.split('/').slice(0, 5).join('/');
    if (typeof p.price === 'number' && Number.isFinite(p.price) && p.price >= 0) out.price = Math.round(p.price * 100) / 100;
    ['quantity','position'].forEach(function (k) { if (Number.isSafeInteger(p[k]) && p[k] > 0) out[k] = p[k]; });
    return out;
  }
  function envelope(action, products, field) {
    var e = {currencyCode:'RUB'};
    e[action] = action === 'impressions' ? products : {products:products};
    if (field) e[action].actionField = field;
    return {ecommerce:e};
  }
  function push(event) {
    try {
    if (!allowed()) return false;
    if (JSON.stringify(event).length > 8192) { if (w.console) w.console.warn('Ecommerce: payload_too_large'); return false; }
    w.dataLayer = w.dataLayer || [];
    w.dataLayer.push(event);
    return true;
    } catch (ignore) { return false; }
  }
  function emit(action, rows, field) {
    if (!allowed() || !Array.isArray(rows) || !rows.length) return false;
    var products = rows.map(product);
    if (products.some(function (p) {return !p;})) return false;
    if (/^(add|remove|purchase)$/.test(action) && products.some(function (p) {return !p.quantity || p.price === undefined;})) return false;
    if (action === 'purchase') {
      if (!field || typeof field.id !== 'string' || !field.id || !Number.isFinite(field.revenue) || field.revenue < 0) return false;
      field = {id:field.id, revenue:field.revenue};
      var event = envelope(action, products, field);
      if (JSON.stringify(event).length > 8192) {
        products = products.map(function (p) {return {id:p.id,name:p.name,price:p.price,quantity:p.quantity};});
      }
      return push(envelope(action, products, field));
    }
    if (!/^(impressions|click|detail|add|remove)$/.test(action)) return false;
    // Split only independent product actions, never split a purchase.
    var batch = [], ok = true;
    products.forEach(function (p) {
      if (JSON.stringify(envelope(action, batch.concat([p]))).length > 8192 && batch.length) {
        ok = push(envelope(action, batch)) && ok; batch = [];
      }
      batch.push(p);
    });
    return push(envelope(action, batch)) && ok;
  }
  function operation(html) {
    try {
      if (!allowed()) return;
      var parsed = new DOMParser().parseFromString(String(html), 'text/html');
      parsed.querySelectorAll('.js-ecommerce-operation').forEach(function (node) {
        var op = JSON.parse(node.textContent);
        if (!op || typeof op.id !== 'string' || seen.has(op.id)) return;
        seen.add(op.id);
        ['add','remove'].forEach(function (action) {if (op.events && op.events[action]) emit(action, op.events[action]);});
      });
    } catch (ignore) { /* Analytics must never interrupt the cart. */ }
  }
  function goal(name) {
    try { if (allowed() && typeof w.ym === 'function') {w.ym(87229051, 'reachGoal', name); return true;} } catch (ignore) {}
    return false;
  }
  function goalOnce(name) {
    if (!goals.has(name) && goal(name)) goals.add(name);
  }
  // Only an explicit navigation may create this handoff. Never persist search text or URLs.
  var navigationKey = 'its-ecommerce-navigation-v1', navigationTTL = 30000;
  var navigationRead = false, navigationPending = null, navigationAttempt = null, navigationTimer = null;
  function navigationPath(name) {
    return name === 'CART_OPEN' ? '/cart/view' : (name === 'SEARCH_SUBMIT' ? '/search' : null);
  }
  function normalizedPath(path) { return path.replace(/\/$/, ''); }
  function navigationGoal(name, destination) {
    try {
      if (!allowed()) { sessionStorage.removeItem(navigationKey); return false; }
      var path = navigationPath(name), target = new URL(destination, w.location.origin + w.location.pathname);
      if (!path || target.origin !== w.location.origin || normalizedPath(target.pathname) !== path) return false;
      if (navigationAttempt && navigationAttempt.goal === name && navigationAttempt.path === path) return true;
      flushNavigation(); // Read any arrival mark before creating an outgoing mark in this document.
      // Repeated handlers / double clicks before one page transition share one mark.
      navigationAttempt = {goal:name, path:path, at:Date.now()};
      sessionStorage.removeItem(navigationKey);
      sessionStorage.setItem(navigationKey, JSON.stringify(navigationAttempt));
      return true;
    } catch (ignore) { return false; } // Storage failure must never affect navigation.
  }
  function flushNavigation() {
    try {
      if (!navigationRead) {
        navigationRead = true;
        var saved = sessionStorage.getItem(navigationKey);
        sessionStorage.removeItem(navigationKey); // Consume before any goal call, even if the SDK throws.
        navigationPending = saved ? JSON.parse(saved) : null;
        var entries = w.performance && w.performance.getEntriesByType ? w.performance.getEntriesByType('navigation') : [];
        if (entries.length && /^(reload|back_forward)$/.test(entries[0].type)) navigationPending = null;
      }
      if (!navigationPending) return;
      var age = Date.now() - navigationPending.at;
      if (!allowed() || !Number.isSafeInteger(navigationPending.at) || age < 0 || age > navigationTTL ||
          navigationPath(navigationPending.goal) !== navigationPending.path ||
          normalizedPath(w.location.pathname) !== navigationPending.path) { navigationPending = null; return; }
      if (typeof w.ym === 'function') {
        var name = navigationPending.goal;
        navigationPending = null;
        goal(name);
      } else if (!navigationTimer) {
        navigationTimer = w.setTimeout(function () { navigationTimer = null; flushNavigation(); }, 100);
      }
    } catch (ignore) { navigationPending = null; }
  }
  if (typeof w.addEventListener === 'function') w.addEventListener('pageshow', function (event) {
    navigationAttempt = null; // A new deliberate action after Back is independent.
    if (event.persisted) {
      navigationPending = null;
      try { sessionStorage.removeItem(navigationKey); } catch (ignore) {}
    }
  });
  function products(value) {
    var rows = (Array.isArray(value) ? value : [value]).map(product);
    return rows.length && rows.every(function (p) {return !!p;}) ? rows : [];
  }
  function read(node) { try {return products(JSON.parse(node.getAttribute('data-ecommerce-product')));} catch (ignore) {return [];} }
  var observer = 'IntersectionObserver' in w ? new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (!entry.isIntersecting || !allowed()) return;
      var p = read(entry.target);
      if (p.length && emit('impressions', p)) observer.unobserve(entry.target);
    });
  }, {threshold:0.1}) : null;
  function scan() {
    flushNavigation();
    if (!allowed()) return;
    claimPurchase();
    var lead = d.getElementById('ecommerce-lead-goal');
    if (lead) {
      try {
        var saved = JSON.parse(lead.textContent), key = 'its-lead-goal-' + saved.id;
        if (/^[a-f0-9]{32}$/.test(saved.id) && /^(LEAD_ONECLICK|LEAD_CALLBACK)$/.test(saved.name) && !sessionStorage.getItem(key)) {
          if (goal(saved.name)) sessionStorage.setItem(key, '1');
        }
        lead.remove();
      } catch (ignore) {}
    }
    d.querySelectorAll('[data-ecommerce-product]').forEach(function (node) {
      if (observed.has(node)) return;
      var p = read(node);
      if (!p.length) return;
      var container = node.closest('.product-one, .row, .products') || node.parentElement;
      var siblings = Array.prototype.slice.call(container.querySelectorAll('[data-ecommerce-product]'));
      var labels = {catalog:'Каталог',category:'Категория',search:'Поиск',brand:'Бренд',technics:'Техника',podbor:'Подбор',product:'Рекомендации',complete:'Комплекты',favorites:'Избранное',comparison:'Сравнение',user:'Личный кабинет'};
      var list = labels[w.location.pathname.split('/')[1]] || 'Витрина';
      p.forEach(function (item) {
        item.list = list;
        item.position = siblings.indexOf(node) + 1;
      });
      node.setAttribute('data-ecommerce-product', JSON.stringify(p));
      observed.add(node);
      if (observer) observer.observe(node);
    });
    var detail = d.getElementById('ecommerce-detail');
    if (detail && !detailSent) {
      try {
        var p = products(JSON.parse(detail.textContent));
        var pending = JSON.parse(sessionStorage.getItem('its-ecommerce-click') || 'null');
        sessionStorage.removeItem('its-ecommerce-click');
        if (p.length && pending && pending.id === p.map(function (item) {return item.id;}).sort().join('|') && pending.path === w.location.pathname && Date.now() - pending.time < 60000) emit('click', pending.products);
      } catch (ignore) {}
      try { detailSent = emit('detail', products(JSON.parse(detail.textContent))); } catch (ignore) {}
    }
  }
  function claimPurchase() {
    var meta = d.querySelector('meta[name="ecommerce-claim"]');
    if (!meta || purchaseClaiming || !w.fetch) return;
    purchaseClaiming = true;
    w.fetch('/cart/ecommerce-claim', {method:'POST',credentials:'same-origin',cache:'no-store',headers:{'X-Ecommerce-Claim':meta.content}})
      .then(function (response) {return response.status === 200 ? response.json() : null;})
      .then(function (event) {
        var p = event && event.ecommerce && event.ecommerce.purchase;
        if (p) emit('purchase', p.products, p.actionField);
      }).catch(function () { /* A claimed event cannot safely be retried after an ambiguous network failure. */ });
  }
  d.addEventListener('click', function (e) {
    try {
      var trigger = e.target.closest('[data-bs-target], [data-target]');
      if (trigger) {
        var target = trigger.getAttribute('data-bs-target') || trigger.getAttribute('data-target');
        if (target === '#Modalclick') goal('ONECLICK_OPEN');
        if (target === '#exampleModalZvonok') goal('CALLBACK_OPEN');
        if (target === '#exampleModalCatalog') goal('CATALOG_DOWNLOAD_OPEN');
      }
      var link = e.target.closest('a[href]');
      if (!link || !allowed()) return;
      var card = link.closest('[data-ecommerce-product]'), p = card && read(card);
      if (p && p.length && !e.ctrlKey && !e.metaKey && !e.shiftKey && link.target !== '_blank' && /\/(?:product|complete)\//.test(link.pathname) && link.origin === w.location.origin) {
        sessionStorage.setItem('its-ecommerce-click', JSON.stringify({id:p.map(function (item) {return item.id;}).sort().join('|'),products:p,path:link.pathname,time:Date.now()}));
      }
      var href = link.getAttribute('href') || '';
      if (/^tel:/i.test(href)) goal('CONTACT_PHONE');
      else if (/^mailto:/i.test(href)) goal('CONTACT_EMAIL');
      else if (/^https:\/\/(?:t\.me|wa\.me|api\.whatsapp\.com)\//i.test(href)) goal('CONTACT_MESSENGER');
      else if (/^\/cart\/view\/?$/.test(link.pathname) && link.origin === w.location.origin &&
               href && href.charAt(0) !== '#' &&
               !e.defaultPrevented && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey &&
               (e.button === undefined || e.button === 0) && (!link.target || link.target === '_self') &&
               !link.hasAttribute('download')) navigationGoal('CART_OPEN', link.href);
      else if (/\.(?:pdf|xlsx?|docx?|csv)$/i.test(link.pathname)) goal('DOCUMENT_DOWNLOAD');
    } catch (ignore) {}
  });
  d.addEventListener('submit', function (e) {
    if (e.target.id === 'checkoutForm' && !e.defaultPrevented && e.target.checkValidity()) goalOnce('CHECKOUT_SUBMIT');
  });
  w.ITSEcommerce = {operation:operation, emit:emit, goal:goal, goalOnce:goalOnce, navigationGoal:navigationGoal};
  function start() {
    scan();
    var queued = false;
    new MutationObserver(function () {
      if (queued) return;
      queued = true;
      w.setTimeout(function () {queued = false; scan();}, 100);
    }).observe(d.body, {childList:true,subtree:true});
    // Also discover visible products after consent is accepted without a page reload.
    d.addEventListener('click', function () { w.setTimeout(scan, 0); });
  }
  if (d.readyState === 'loading') d.addEventListener('DOMContentLoaded', start); else start();
})(window, document);
