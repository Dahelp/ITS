(function(){
  'use strict';
  function init(){
    var root = document.querySelector('.hp-catalog');
    if (!root) return;
    var tabs = Array.from(root.querySelectorAll('[data-hp-tab]'));
    var sectionLinks = root.querySelectorAll('[data-hp-section-link]');
    function activate(tab, focus){
      var active = tab.getAttribute('data-hp-tab');
      tabs.forEach(function(item){
        var selected = item === tab;
        item.setAttribute('aria-selected', String(selected));
        item.tabIndex = selected ? 0 : -1;
      });
      root.querySelectorAll('[data-hp-panel]').forEach(function(panel){
        panel.hidden = panel.getAttribute('data-hp-panel') !== active;
        if (!panel.hidden) panel.querySelectorAll('[data-hp-src]').forEach(function(image){
          image.setAttribute('href', image.getAttribute('data-hp-src'));
          image.removeAttribute('data-hp-src');
        });
      });
      sectionLinks.forEach(function(sectionLink){
      sectionLink.href = active === 'atv' ? '/category/atv' : '/category/industrialnye-shiny';
      sectionLink.replaceChildren(document.createTextNode(active === 'atv' ? 'Все шины для квадроциклов ' : 'Все индустриальные шины '));
      var arrow = document.createElement('span'); arrow.setAttribute('aria-hidden', 'true'); arrow.textContent = '→'; sectionLink.appendChild(arrow);
      });
      if (focus) tab.focus();
    }
    tabs.forEach(function(tab, index){
      tab.addEventListener('click', function(){ activate(tab, false); });
      tab.addEventListener('keydown', function(event){
        var next;
        if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
        if (event.key === 'ArrowLeft') next = tabs[(index + tabs.length - 1) % tabs.length];
        if (event.key === 'Home') next = tabs[0];
        if (event.key === 'End') next = tabs[tabs.length - 1];
        if (next) { event.preventDefault(); activate(next, true); }
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
