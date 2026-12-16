/* The screen in the gym: refreshes itself. */
(function () {
  const box = document.querySelector('[data-tv]');
  const esc = (s) => String(s).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const set = (k, html) => { const n = box.querySelector(`[data-k="${k}"]`); if (n) n.innerHTML = html; };
  const tick = () => { box.querySelector('[data-clock]').textContent = new Date().toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' }); };
  setInterval(tick, 15000);
  setInterval(async () => {
    try {
      const d = await (await fetch(box.dataset.tv, { headers: { Accept: 'application/json' } })).json();
      set('in', d.in); set('visits', d.visits);
      set('welcome', d.welcome.map((n) => `<li>${esc(n)}</li>`).join(''));
      set('regulars', d.regulars.map((r) => `<li>${esc(r.name)} <small>${r.n} days</small></li>`).join(''));
      set('today', d.birthdays.map((b) => `<li>Happy birthday, ${esc(b)}!</li>`).concat(d.classes.map((c) => `<li>${esc(c.name)} <small>${esc(c.at)}</small></li>`), d.offers.map((o) => `<li>${esc(o.what)} <small>${esc(o.name)}</small></li>`)).join(''));
    } catch { /* offline: keep what is shown */ }
  }, 30000);
  setTimeout(() => location.reload(), 6 * 3600 * 1000);
})();
