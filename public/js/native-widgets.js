(function () {
  'use strict';
  var selector = '.swiper1,.swiper2,.swiper3,.catalog-related-slider';
  var instances = new WeakMap(), serial = 0;
  function init(root) {
    (root || document).querySelectorAll(selector).forEach(function (el) {
      if (instances.has(el)) return;
      var track = el.querySelector(':scope > .swiper-wrapper');
      if (!track) return;
      var scope = el.closest('.recomend-1,.hit-inner,.related_prod') || el.parentElement;
      var number = el.classList.contains('swiper3') ? 3 : el.classList.contains('swiper1') ? 1 : 2;
      var next = scope.querySelector('.swiper-button-next-' + number), prev = scope.querySelector('.swiper-button-prev-' + number);
      el.classList.add('native-carousel');
      if (!el.id) el.id = 'native-carousel-' + (++serial);
      el.tabIndex = 0;
      el.setAttribute('role', 'region');
      el.setAttribute('aria-roledescription', 'карусель');
      var heading = scope.querySelector('h2,h3');
      el.setAttribute('aria-label', heading ? heading.textContent.trim() : 'Товары');
      function update() {
        var end = Math.max(0, el.scrollWidth - el.clientWidth);
        [[prev, el.scrollLeft <= 2], [next, el.scrollLeft >= end - 2]].forEach(function (pair) {
          if (!pair[0]) return;
          pair[0].hidden = end <= 2;
          pair[0].setAttribute('aria-disabled', String(pair[1]));
        });
      }
      function move(direction) {
        var slide = track.firstElementChild;
        if (!slide) return;
        var step = slide.getBoundingClientRect().width + parseFloat(getComputedStyle(track).gap || 0);
        el.scrollTo({left: Math.round(el.scrollLeft / step + direction) * step, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth'});
      }
      var cleanup = [];
      // Keep desktop grab-to-scroll without intercepting ordinary product/button clicks.
      var drag, suppressClick = false;
      function pointerDown(event) {
        if (event.pointerType !== 'mouse' || event.button !== 0 || event.target.closest('button,input,select,textarea')) return;
        drag = {id:event.pointerId,x:event.clientX,left:el.scrollLeft,active:false}; suppressClick = false;
      }
      function pointerMove(event) {
        if (!drag || event.pointerId !== drag.id) return;
        var delta = event.clientX - drag.x;
        if (!drag.active && Math.abs(delta) < 8) return;
        if (!drag.active) {drag.active=true;el.setPointerCapture(drag.id);el.style.scrollSnapType='none';}
        event.preventDefault(); el.scrollTo({left:drag.left-delta,behavior:'instant'});
      }
      function pointerUp() {
        if (!drag) return;
        if (drag.active) {suppressClick=true;el.style.scrollSnapType='';if(el.hasPointerCapture(drag.id))el.releasePointerCapture(drag.id);}
        drag=null;
      }
      function clickAfterDrag(event) {if(suppressClick){event.preventDefault();event.stopImmediatePropagation();suppressClick=false;}}
      function preventDrag(event) {if(drag)event.preventDefault();}
      el.addEventListener('pointerdown',pointerDown);el.addEventListener('pointermove',pointerMove);
      el.addEventListener('pointerup',pointerUp);el.addEventListener('pointercancel',pointerUp);
      el.addEventListener('click',clickAfterDrag,true);el.addEventListener('dragstart',preventDrag);
      cleanup.push(function(){el.removeEventListener('pointerdown',pointerDown);el.removeEventListener('pointermove',pointerMove);el.removeEventListener('pointerup',pointerUp);el.removeEventListener('pointercancel',pointerUp);el.removeEventListener('click',clickAfterDrag,true);el.removeEventListener('dragstart',preventDrag);});
      [[prev, -1, 'Предыдущие товары'], [next, 1, 'Следующие товары']].forEach(function (item) {
        var button = item[0]; if (!button) return;
        button.classList.add('native-carousel-button'); button.tabIndex = 0;
        button.setAttribute('role', 'button'); button.setAttribute('aria-label', item[2]); button.setAttribute('aria-controls', el.id);
        function click() { if (button.getAttribute('aria-disabled') !== 'true') move(item[1]); }
        function key(event) { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); click(); } }
        button.addEventListener('click', click); button.addEventListener('keydown', key);
        cleanup.push(function () { button.removeEventListener('click', click); button.removeEventListener('keydown', key); });
      });
      function key(event) {
        if (event.target !== el) return;
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') { event.preventDefault(); move(event.key === 'ArrowRight' ? 1 : -1); }
        else if (event.key === 'Home' || event.key === 'End') { event.preventDefault(); el.scrollTo({left:event.key === 'Home' ? 0 : el.scrollWidth,behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'}); }
      }
      el.addEventListener('keydown', key); el.addEventListener('scroll', update, {passive:true});
      var observer = window.ResizeObserver ? new ResizeObserver(update) : null;
      if (observer) { observer.observe(el); observer.observe(track); } else window.addEventListener('resize', update);
      instances.set(el, function () {
        cleanup.forEach(function (fn) { fn(); });
        el.removeEventListener('keydown', key); el.removeEventListener('scroll', update);
        if (observer) observer.disconnect(); else window.removeEventListener('resize', update);
        instances.delete(el);
      });
      requestAnimationFrame(update);
    });
  }
  window.ITSNativeWidgets = {init:init, destroy:function (root) {root.querySelectorAll(selector).forEach(function (el) {var cleanup=instances.get(el);if(cleanup)cleanup();});}};
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () {init();}); else init();

  var dialog, image, stage, caption, original, previous, next, zoom, fullscreen, links = [], index = 0, opener, oldOverflow;
  function show(position) {
    index = (position + links.length) % links.length;
    var source = links[index], thumb = source.querySelector('img');
    stage.classList.remove('is-zoomed'); zoom.setAttribute('aria-pressed','false');
    image.src = source.href; image.alt = thumb ? thumb.alt : 'Фотография отзыва';
    original.href = source.href;
    caption.textContent = (index + 1) + ' / ' + links.length + (image.alt ? ' — ' + image.alt : '');
    previous.hidden = next.hidden = links.length < 2;
    stage.scrollTop = stage.scrollLeft = 0;
  }
  function toggleZoom() { var active = stage.classList.toggle('is-zoomed'); zoom.setAttribute('aria-pressed',String(active)); }
  function createViewer() {
    dialog = document.createElement('dialog'); dialog.className = 'native-lightbox'; dialog.setAttribute('aria-label','Просмотр фотографий');
    dialog.innerHTML = '<div class="native-lightbox__toolbar"><button type="button" data-native-zoom aria-label="Увеличить или уменьшить" aria-pressed="false">Масштаб</button><button type="button" data-native-fullscreen aria-label="Полный экран">Полный экран</button><a target="_blank" rel="noopener" data-native-original>Оригинал</a><button type="button" data-native-close aria-label="Закрыть" autofocus>×</button></div><div class="native-lightbox__stage"><img class="native-lightbox__image" alt=""></div><div class="native-lightbox__footer"><button type="button" data-native-prev aria-label="Предыдущее фото">‹</button><p class="native-lightbox__caption" aria-live="polite"></p><button type="button" data-native-next aria-label="Следующее фото">›</button></div>';
    document.body.appendChild(dialog);
    stage=dialog.querySelector('.native-lightbox__stage'); image=stage.querySelector('img'); caption=dialog.querySelector('.native-lightbox__caption');
    original=dialog.querySelector('[data-native-original]'); previous=dialog.querySelector('[data-native-prev]'); next=dialog.querySelector('[data-native-next]'); zoom=dialog.querySelector('[data-native-zoom]'); fullscreen=dialog.querySelector('[data-native-fullscreen]');
    previous.onclick=function(){show(index-1);}; next.onclick=function(){show(index+1);}; zoom.onclick=toggleZoom; image.ondblclick=toggleZoom;
    fullscreen.hidden=!dialog.requestFullscreen;
    fullscreen.onclick=function(){var promise=document.fullscreenElement?document.exitFullscreen():dialog.requestFullscreen();if(promise)promise.catch(function(){});};
    dialog.querySelector('[data-native-close]').onclick=function(){dialog.close();};
    stage.addEventListener('click',function(event){if(event.target===stage)dialog.close();});
    dialog.addEventListener('click',function(event){if(event.target===dialog)dialog.close();});
    dialog.addEventListener('keydown',function(event){
      if(event.key==='ArrowRight'||event.key==='ArrowLeft'){event.preventDefault();show(index+(event.key==='ArrowRight'?1:-1));}
      else if(event.key==='+'||event.key==='-'){event.preventDefault();toggleZoom();}
    });
    var touch;
    stage.addEventListener('touchstart',function(event){touch=event.touches.length===1&&!stage.classList.contains('is-zoomed')?{x:event.touches[0].clientX,y:event.touches[0].clientY}:null;},{passive:true});
    stage.addEventListener('touchmove',function(event){if(event.touches.length!==1)touch=null;},{passive:true});
    stage.addEventListener('touchend',function(event){if(!touch)return;var point=event.changedTouches[0],dx=point.clientX-touch.x,dy=point.clientY-touch.y;if(Math.abs(dx)>60&&Math.abs(dx)>Math.abs(dy)*1.5)show(index+(dx<0?1:-1));touch=null;},{passive:true});
    image.onerror=function(){caption.textContent='Не удалось загрузить фото. Откройте оригинал или выберите другое изображение.';};
    dialog.addEventListener('close',function(){
      document.body.style.overflow=oldOverflow;
      if(document.fullscreenElement===dialog)document.exitFullscreen().catch(function(){});
      image.removeAttribute('src'); links=[];
      if(opener&&opener.isConnected)opener.focus({preventScroll:true});
    });
  }
  document.addEventListener('click',function(event){
    var link=event.target.closest&&event.target.closest('a[data-fancybox]');
    if(!link||event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
    if(!window.HTMLDialogElement||!HTMLDialogElement.prototype.showModal)return;
    event.preventDefault();
    if(!dialog)createViewer();
    if(dialog.open)return;
    var group=link.getAttribute('data-fancybox');
    links=group?Array.prototype.filter.call(document.querySelectorAll('a[data-fancybox]'),function(item){return item.getAttribute('data-fancybox')===group;}):[link];
    opener=link; oldOverflow=document.body.style.overflow;
    show(links.indexOf(link)); dialog.showModal(); document.body.style.overflow='hidden';
  });
})();
