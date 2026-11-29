// SiteKeeper: small progressive enhancements. Everything works without JavaScript.
(() => {
  // Live clock in the top strip.
  const clock = document.querySelector('[data-clock]');
  if (clock) {
    const tick = () => { clock.textContent = new Date().toLocaleTimeString('en-GB', { hour12: false }); };
    tick();
    setInterval(tick, 1000);
  }

  // Confirm destructive actions.
  document.addEventListener('submit', (e) => {
    const msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // Filter the site board by name, host or client.
  const filter = document.querySelector('[data-filter]');
  if (filter) {
    const apply = () => {
      const rows = [...document.querySelectorAll('[data-row]')];
      const groups = [...document.querySelectorAll('[data-group]')];
      const q = filter.value.trim().toLowerCase();
      rows.forEach((r) => { r.hidden = q !== '' && !r.dataset.row.includes(q); });
      groups.forEach((g) => {
        const id = g.dataset.group;
        g.hidden = rows.filter((r) => r.dataset.in === id && !r.hidden).length === 0;
      });
    };
    filter.addEventListener('input', apply);
    document.addEventListener('sk:refreshed', apply);
    document.addEventListener('keydown', (e) => {
      if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
        e.preventDefault();
        filter.focus();
      }
      if (e.key === 'Escape' && document.activeElement === filter) { filter.value = ''; apply(); filter.blur(); }
    });
  }

  // The overview refreshes itself every minute, keeping scroll position and the filter.
  const live = document.querySelector('[data-live]');
  if (live) {
    setInterval(async () => {
      if (document.hidden || (filter && document.activeElement === filter)) return;
      try {
        const res = await fetch(location.href, { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' });
        if (!res.ok || res.redirected) return;
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        const fresh = doc.querySelector('[data-live]');
        const rail = doc.querySelector('.readout');
        if (fresh) live.replaceWith(fresh);
        if (rail) document.querySelector('.readout')?.replaceWith(rail);
        document.dispatchEvent(new Event('sk:refreshed'));
      } catch (_) { /* offline: try again next minute */ }
    }, 60000);
  }

  // Quick navigation: g then o / c / i / m / s.
  let g = false;
  document.addEventListener('keydown', (e) => {
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName) || e.metaKey || e.ctrlKey) return;
    if (e.key === 'g') { g = true; setTimeout(() => { g = false; }, 900); return; }
    if (!g) return;
    const map = { o: 'overview', c: 'clients', i: 'incidents', m: 'maintenance', s: 'settings', e: 'events' };
    if (map[e.key]) location.href = '?p=' + map[e.key];
    g = false;
  });
})();
