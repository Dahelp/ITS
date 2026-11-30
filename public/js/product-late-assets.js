(function () {
  'use strict';
  var pending = Object.create(null);
  function script(src, ordered) {
    if (pending[src]) return pending[src];
    pending[src] = new Promise(function (resolve, reject) {
      var element = document.createElement('script');
      element.src = src;
      element.async = !ordered;
      element.onload = resolve;
      element.onerror = function () {
        delete pending[src];
        element.remove();
        reject(new Error('Could not load ' + src));
      };
      document.head.appendChild(element);
    });
    return pending[src];
  }

  var fullStyle = document.querySelector('link[data-product-css-href]');
  function loadFullCSS() {
    if (fullStyle && !fullStyle.getAttribute('href')) {
      fullStyle.href = fullStyle.getAttribute('data-product-css-href');
    }
  }
  var coreData = document.getElementById('product-core-assets');
  var coreURLs = coreData ? JSON.parse(coreData.textContent) : [];
  var corePromise, coreReady = false;
  function loadCore() {
    loadFullCSS();
    if (corePromise) return corePromise;
    var dependencies = coreURLs.slice(0, -1), main = coreURLs[coreURLs.length - 1];
    corePromise = Promise.all(dependencies.map(function (url) { return script(url, true); }))
      .then(function () { return main ? script(main, true) : undefined; })
      .then(function () { return new Promise(function (resolve) { if (window.jQuery) window.jQuery(resolve); else resolve(); }); })
      .then(function () { coreReady = true; })
      .catch(function (error) { corePromise = null; throw error; });
    return corePromise;
  }
  function loadRemaining() { loadCore().catch(function (error) { console.warn(error); }); }
  function afterPhotoPaint() {
    window.requestAnimationFrame(function () { window.requestAnimationFrame(loadRemaining); });
  }
  var photo = document.querySelector('[data-product-gallery] .pg-photo img');
  if (!photo || photo.complete) afterPhotoPaint();
  else {
    photo.addEventListener('load', afterPhotoPaint, { once: true });
    photo.addEventListener('error', loadRemaining, { once: true });
  }
  window.setTimeout(loadRemaining, 2000);
  document.addEventListener('pointerdown', loadRemaining, { capture: true, passive: true, once: true });
  document.addEventListener('keydown', loadRemaining, { capture: true, once: true });
  window.addEventListener('beforeprint', loadFullCSS);

  document.addEventListener('focusin', function () { if (!coreReady) loadRemaining(); }, { once: true });
  var queued = new WeakSet();
  document.addEventListener('click', function (event) {
    if (coreReady || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    var target = event.target.closest && event.target.closest('[data-bs-toggle], [data-bs-target], #catalogToggle, .js-open-cart, .add-to-cart-link, .add-to-cart-complete, .add-to-cart-mod, .js-wishlist, .js-compare, .js-comparison, .btn-comparison');
    if (!target) return;
    event.preventDefault(); event.stopImmediatePropagation();
    if (queued.has(target)) return;
    queued.add(target);
    loadCore().then(function () { if (target.isConnected) target.click(); })
      .catch(function () { window.alert('Не удалось загрузить элементы страницы. Повторите нажатие.'); })
      .finally(function () { queued.delete(target); });
  }, true);

  var watching = false;
  window.ITSProductAssets = {
    whenVisible: function (selector, src, initialize) {
      if (watching) return;
      var targets = document.querySelectorAll(selector);
      if (!targets.length) return;
      watching = true;
      var loading = false, observer;
      function load() {
        if (loading) return;
        loading = true;
        script(src).then(function () {
          if (observer) observer.disconnect();
          initialize();
        }).catch(function (error) {
          loading = false;
          console.warn(error);
        });
      }
      if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(function (entries) {
          if (entries.some(function (entry) { return entry.isIntersecting; })) load();
        }, { rootMargin: '100px 0px' });
        Array.prototype.forEach.call(targets, function (target) { observer.observe(target); });
      } else load();
    }
  };

  var fancyboxLoading = false;
  document.addEventListener('click', function (event) {
    var link = event.target.closest && event.target.closest('a[data-fancybox]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    event.stopImmediatePropagation();
    loadFullCSS();
    if (fancyboxLoading) return;
    fancyboxLoading = true;
    script('/js/fancybox-4.0.31.umd.js').then(function () {
      var group = link.getAttribute('data-fancybox');
      var links = group ? Array.prototype.filter.call(document.querySelectorAll('a[data-fancybox]'), function (item) {
        return item.getAttribute('data-fancybox') === group;
      }) : [link];
      window.Fancybox.show(links.map(function (item) { return { src: item.href, type: 'image' }; }), { startIndex: links.indexOf(link) });
    }).catch(function () { window.location.assign(link.href); }).finally(function () { fancyboxLoading = false; });
  }, true);
})();
