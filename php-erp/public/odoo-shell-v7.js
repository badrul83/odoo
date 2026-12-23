(() => {
  'use strict';
  const icons = {"appointments": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"17\" rx=\"3\" fill=\"#fff\" stroke=\"#cbd4dc\"/><path d=\"M7 2.8v4M17 2.8v4M3 9h18\" stroke=\"#00677f\" stroke-width=\"1.7\"/><text x=\"5.2\" y=\"17.7\" fill=\"#12b9a8\" font-size=\"9.4\" font-weight=\"800\" font-family=\"Arial\">31</text><path d=\"m14.1 15.4 1.7 1.7 3.1-3.5\" fill=\"none\" stroke=\"#00677f\" stroke-width=\"1.6\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/>", "todo": "<path d=\"m5 17.7 1.2-4.1L16.8 3l4.2 4.2-10.6 10.6L6.3 19 5 17.7Z\" fill=\"#00677f\"/><path d=\"m15.1 4.7 4.2 4.2M4 21h16\" fill=\"none\" stroke=\"#13b9a6\" stroke-width=\"1.8\" stroke-linecap=\"round\" stroke-linejoin=\"round\"/>", "contacts": "<rect x=\"3\" y=\"4\" width=\"18\" height=\"16\" rx=\"2\" fill=\"#11c5b4\"/><path d=\"M7 8h5v8H7z\" fill=\"#fff\"/><circle cx=\"9.5\" cy=\"10\" r=\"1.4\" fill=\"#8a4d82\"/><path d=\"M7.8 14c.6-1.8 2.8-1.8 3.4 0\" fill=\"none\" stroke=\"#8a4d82\" stroke-width=\"1.1\"/><path d=\"M15 8h3M15 11h3M15 14h3\" stroke=\"#fff\" stroke-width=\"1.3\"/>", "crm": "<path d=\"m12 2 9 5-9 5-9-5 9-5Z\" fill=\"#18aa9a\"/><path d=\"M3 8v9l8 5v-9L3 8Z\" fill=\"#745287\"/><path d=\"m13 13 8-5v9l-8 5v-9Z\" fill=\"#e67891\"/>", "sales": "<rect x=\"3\" y=\"12\" width=\"5\" height=\"9\" rx=\"1\" fill=\"#98517f\"/><rect x=\"9\" y=\"8\" width=\"5\" height=\"13\" rx=\"1\" fill=\"#ed6448\"/><rect x=\"15\" y=\"3\" width=\"6\" height=\"18\" rx=\"1\" fill=\"#ffb53e\"/><path d=\"M3 12h5M9 8h5\" stroke=\"#fff\" stroke-width=\"1.2\" opacity=\".6\"/>", "dashboard": "<rect x=\"4\" y=\"4\" width=\"6\" height=\"6\" rx=\"1\" fill=\"#945b83\"/><rect x=\"13\" y=\"4\" width=\"7\" height=\"3\" rx=\"1\" fill=\"#e96f83\"/><rect x=\"13\" y=\"9\" width=\"7\" height=\"3\" rx=\"1\" fill=\"#e96f83\"/><rect x=\"4\" y=\"13\" width=\"6\" height=\"7\" rx=\"1\" fill=\"#2d9bea\"/><rect x=\"13\" y=\"14\" width=\"3\" height=\"6\" rx=\"1\" fill=\"#14b8a6\"/><rect x=\"18\" y=\"14\" width=\"2\" height=\"6\" rx=\"1\" fill=\"#14b8a6\"/>", "accounting": "<rect x=\"4\" y=\"4\" width=\"6\" height=\"6\" rx=\"1\" fill=\"#945b83\"/><rect x=\"13\" y=\"4\" width=\"7\" height=\"3\" rx=\"1\" fill=\"#e96f83\"/><rect x=\"13\" y=\"9\" width=\"7\" height=\"3\" rx=\"1\" fill=\"#e96f83\"/><rect x=\"4\" y=\"13\" width=\"6\" height=\"7\" rx=\"1\" fill=\"#2d9bea\"/><rect x=\"13\" y=\"14\" width=\"3\" height=\"6\" rx=\"1\" fill=\"#14b8a6\"/><rect x=\"18\" y=\"14\" width=\"2\" height=\"6\" rx=\"1\" fill=\"#14b8a6\"/>", "invoice": "<path d=\"M6 3h12v17l-3-2-3 2-3-2-3 2V3Z\" fill=\"currentColor\"/><circle cx=\"12\" cy=\"11\" r=\"4\" fill=\"#fff\"/><path d=\"M12 8v6M14 9.5c-.7-.8-3-.8-3 0 0 1.6 3 0 3 1.8 0 .9-1.7 1.5-3 .5\" stroke=\"#1187b2\" stroke-width=\"1.2\"/>", "settings": "<path d=\"m12 2 8.7 5v10L12 22l-8.7-5V7L12 2Z\" fill=\"currentColor\"/><circle cx=\"12\" cy=\"12\" r=\"3.2\" fill=\"#fff\"/>", "inventory": "<path d=\"M24 3 44 14.5 24 26 4 14.5 24 3Z\" fill=\"#FFB51B\"/><path d=\"M4 14.5 24 26v21L4 35.5v-21Z\" fill=\"#F36B32\"/><path d=\"M24 26 44 14.5v21L24 47V26Z\" fill=\"#A74387\"/><path d=\"m24 3 20 11.5-6.1 3.5L18 6.5 24 3Z\" fill=\"#F39A20\" opacity=\".9\"/><path d=\"m17.7 22.4 6.3 3.6v21l-6.3-3.6v-21Z\" fill=\"#E85736\" opacity=\".75\"/>", "purchase": "<path d=\"M3 8h18v4H3z\" fill=\"#14b8aa\"/><path d=\"M3 12h18v4H3z\" fill=\"#267f99\"/><path d=\"M3 16h18v5H3z\" fill=\"#a45185\"/><path d=\"M3 5h18v3H3z\" fill=\"#d8e5ec\"/>", "dashboards": "<rect x=\"4\" y=\"4\" width=\"6\" height=\"6\" rx=\"1\" fill=\"#945b83\"/><rect x=\"13\" y=\"4\" width=\"7\" height=\"3\" rx=\"1\" fill=\"#e96f83\"/><rect x=\"13\" y=\"9\" width=\"7\" height=\"3\" rx=\"1\" fill=\"#e96f83\"/><rect x=\"4\" y=\"13\" width=\"6\" height=\"7\" rx=\"1\" fill=\"#2d9bea\"/><rect x=\"13\" y=\"14\" width=\"3\" height=\"6\" rx=\"1\" fill=\"#14b8a6\"/><rect x=\"18\" y=\"14\" width=\"2\" height=\"6\" rx=\"1\" fill=\"#14b8a6\"/>", "invoicing": "<path d=\"M6 3h12v17l-3-2-3 2-3-2-3 2V3Z\" fill=\"currentColor\"/><circle cx=\"12\" cy=\"11\" r=\"4\" fill=\"#fff\"/><path d=\"M12 8v6M14 9.5c-.7-.8-3-.8-3 0 0 1.6 3 0 3 1.8 0 .9-1.7 1.5-3 .5\" stroke=\"#1187b2\" stroke-width=\"1.2\"/>"};
  const storageKey = 'erp-odoo-launcher-order-v7';
  const canonical = ['appointments','todo','contacts','crm','sales','dashboards','accounting','invoicing','purchase','inventory','settings'];
  function init() {
    const switcher = document.getElementById('odoo-app-switcher');
    const menu = document.getElementById('odoo-app-menu');
    const nav = document.querySelector('.topbar .app-nav');
    if (switcher && menu && nav) {
      const close = () => {
        menu.hidden = true;
        switcher.setAttribute('aria-expanded', 'false');
      };
      const build = () => {
        menu.replaceChildren();
        for (const source of nav.querySelectorAll('.nav-button')) {
          if (source.hidden || source.dataset.page === 'launcher') continue;
          const button = document.createElement('button');
          button.type = 'button';
          button.textContent = source.textContent;
          button.addEventListener('click', () => { close(); source.click(); });
          menu.append(button);
        }
      };
      switcher.addEventListener('click', () => {
        if (!menu.hidden) { close(); return; }
        build(); menu.hidden = false; switcher.setAttribute('aria-expanded', 'true');
      });
      document.addEventListener('click', e => {
        if (!switcher.contains(e.target) && !menu.contains(e.target)) close();
      });
      document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !menu.hidden) { close(); switcher.focus(); }
      });
    }
    const grid = document.getElementById('launcher-grid');
    const page = document.getElementById('launcher-page');
    const head = document.querySelector('#workspace .workspace-head');
    if (!grid || !page || !head) return;
    let order = [];
    try { const saved = JSON.parse(localStorage.getItem(storageKey) || '[]'); if (Array.isArray(saved)) order = saved; } catch {}
    const reset = document.createElement('button');
    reset.type = 'button'; reset.className = 'launcher-layout-reset'; reset.textContent = 'Reset layout';
    function tiles() { return Array.from(grid.querySelectorAll('[data-launcher-page]')); }
    function apply() {
      const items = tiles();
      for (const tile of items) {
        const mark = tile.querySelector('.launcher-mark');
        const icon = icons[tile.dataset.launcherPage];
        if (mark && icon && mark.dataset.shellIcon !== '7') {
          const size = tile.dataset.launcherPage === 'inventory' ? '48 48' : '24 24';
          mark.innerHTML = '<svg viewBox="0 0 ' + size + '" aria-hidden="true">' + icon + '</svg>';
          mark.dataset.shellIcon = '7'; mark.classList.add('local-launcher-icon');
        }
        tile.draggable = true;
      }
      const ranking = [...order, ...canonical.filter(x => !order.includes(x))];
      const sorted = [...items].sort((a,b) => ranking.indexOf(a.dataset.launcherPage) - ranking.indexOf(b.dataset.launcherPage));
      if (sorted.some((t,i) => t !== items[i])) sorted.forEach(t => grid.append(t));
    }
    function visibility() {
      if (page.hidden) { reset.remove(); return; }
      if (!head.contains(reset)) head.append(reset);
      const subtitle = document.getElementById('page-subtitle');
      if (subtitle) subtitle.textContent = 'Drag an icon to arrange your launcher.';
      apply();
    }
    reset.addEventListener('click', () => {
      order = [];
      try { localStorage.removeItem(storageKey); } catch {}
      apply();
    });
    let dragged = null;
    grid.addEventListener('dragstart', e => {
      dragged = e.target.closest('[data-launcher-page]');
      if (dragged && e.dataTransfer) { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', dragged.dataset.launcherPage); }
    });
    grid.addEventListener('dragover', e => { if (dragged) e.preventDefault(); });
    grid.addEventListener('drop', e => {
      if (!dragged) return;
      e.preventDefault();
      const target = e.target.closest('[data-launcher-page]');
      if (target && target !== dragged && grid.contains(target)) {
        const items = tiles();
        grid.insertBefore(dragged, items.indexOf(dragged) < items.indexOf(target) ? target.nextSibling : target);
        order = tiles().map(t => t.dataset.launcherPage);
        try { localStorage.setItem(storageKey, JSON.stringify(order)); } catch {}
      }
      dragged = null;
    });
    grid.addEventListener('dragend', () => { dragged = null; });
    new MutationObserver(apply).observe(grid, {childList:true});
    new MutationObserver(visibility).observe(page, {attributes:true,attributeFilter:['hidden']});
    visibility();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
