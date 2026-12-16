/* How things move: rolling numbers, pills that glide between tabs, ripples, the Ctrl+K box, cards that turn.
   Runs after app.js on every page. Nothing here is needed for a page to work. */
(function () {
  'use strict';
  const { $, $$, BASE, el, calm } = window.GS;
  const root = document.documentElement;

  /* ---------- Numbers roll like a meter ---------- */
  const rollNumber = (box) => {
    const text = box.textContent.trim();
    if (!/\d/.test(text) || text.length > 14) return;
    const odo = el('span', 'odo'); odo.setAttribute('aria-hidden', 'true');
    const reels = [];
    [...text].forEach((c) => {
      if (!/\d/.test(c)) { odo.append(el('span', '', c)); return; }
      const d = el('span', 'odo-d'), r = el('span', 'odo-r');
      const n = +c, turns = 0;
      for (let i = 0; i <= turns * 10 + n; i++) r.append(el('i', '', String(i % 10)));
      r.style.transitionDelay = reels.length * 30 + 'ms';
      d.append(r); odo.append(d); reels.push([r, turns * 10 + n]);
    });
    box.setAttribute('aria-label', text);
    box.replaceChildren(odo);
    requestAnimationFrame(() => requestAnimationFrame(() => reels.forEach(([r, n]) => { r.style.transform = `translateY(${-n * 1.22}em)`; })));
    setTimeout(() => { box.textContent = text; box.removeAttribute('aria-label'); }, 900);
  };
  if (!calm && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((es) => es.forEach((e) => { if (e.isIntersecting) { io.unobserve(e.target); rollNumber(e.target); } }));
    $$('[data-countup]').forEach((n) => io.observe(n));
  }

  /* ---------- A pill that glides to the chosen tab ---------- */
  $$('.tabs, .seg').forEach((box) => {
    const pill = el('span', 'glide');
    const chosen = () => $('.tab.is-active, .tab[aria-selected="true"]', box) || ($('input:checked', box) || { nextElementSibling: null }).nextElementSibling;
    const move = (jump) => {
      const t = chosen();
      pill.style.opacity = t && t.offsetWidth ? 1 : 0;
      if (!t || !t.offsetWidth) return;
      const a = t.getBoundingClientRect(), b = box.getBoundingClientRect();
      if (jump) pill.style.transition = 'none';
      pill.style.width = a.width + 'px'; pill.style.height = a.height + 'px';
      pill.style.transform = `translate(${a.left - b.left - box.clientLeft + box.scrollLeft}px, ${a.top - b.top - box.clientTop + box.scrollTop}px)`;
      if (jump) { void pill.offsetWidth; pill.style.transition = ''; }
    };
    box.prepend(pill); box.classList.add('has-glide'); move(true);
    box.addEventListener('click', () => requestAnimationFrame(() => move(false)));
    box.addEventListener('change', () => move(false));
    if ('ResizeObserver' in window) new ResizeObserver(() => move(true)).observe(box);
  });

  /* ---------- Press: a ring spreads from the finger ---------- */
  if (!calm) document.addEventListener('pointerdown', (e) => {
    const b = e.target.closest && e.target.closest('.btn-primary, .btn-plate, .btn-ink');
    if (!b || b.disabled) return;
    const r = b.getBoundingClientRect(), s = Math.max(r.width, r.height) * 2.2, k = el('span', 'ripple');
    Object.assign(k.style, { width: s + 'px', height: s + 'px', left: e.clientX - r.left - s / 2 + 'px', top: e.clientY - r.top - s / 2 + 'px' });
    b.style.overflow = 'hidden'; b.append(k); setTimeout(() => k.remove(), 720);
  }, { passive: true });

  /* ---------- A thin line while the next page is coming; pages are fetched as the finger gets close ---------- */
  const line = el('div', 'going'); document.body.append(line);
  let wait;
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a || a.closest('[data-no-line]') || e.defaultPrevented || a.target || a.hasAttribute('download') || e.ctrlKey || e.metaKey || e.shiftKey || a.origin !== location.origin || a.getAttribute('href').startsWith('#')) return;
    wait = setTimeout(() => line.classList.add('is-on'), 90);
  });
  addEventListener('pageshow', () => { clearTimeout(wait); line.classList.remove('is-on'); });

  /* ---------- Find anything: pages, actions and members in one box ---------- */
  const box = $('#cmdk');
  if (box) {
    const input = $('.cmdk-input', box), list = $('.cmdk-list', box), hi = $('.cmdk-hi', box), none = $('.cmdk-none', box), found = $('[data-cmdk-members]', box), foundHead = $('[data-cmdk-members-h]', box);
    const pages = $$('.cmdk-i[data-k]', box);
    let on = 0, timer, ask = 0, mode = '';
    const shown = () => $$('.cmdk-i', list).filter((n) => !n.hidden);
    const pick = (i, scroll) => {
      const all = shown(); on = Math.max(0, Math.min(all.length - 1, i));
      $$('.cmdk-i', list).forEach((n) => n.classList.remove('is-on'));
      const n = all[on]; hi.style.opacity = n ? 1 : 0;
      if (!n) return;
      n.classList.add('is-on'); hi.style.height = n.offsetHeight + 'px'; hi.style.transform = `translateY(${n.offsetTop}px)`;
      if (scroll) n.scrollIntoView({ block: 'nearest' });
    };
    const filter = () => {
      const words = input.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
      pages.forEach((p) => { if (mode) { p.hidden = true; return; } const k = ' ' + p.dataset.k; p.hidden = !words.every((w) => k.includes(' ' + w)); });
      $$('.cmdk-h[data-for]', box).forEach((h) => { h.hidden = !pages.some((p) => p.dataset.group === h.dataset.for && !p.hidden); });
      none.hidden = shown().length > 0 || (mode && input.value.trim().length < 2);
      pick(0);
    };
    const members = async () => {
      const q = input.value.trim(), mine = ++ask;
      if (q.length < 2) { found.replaceChildren(); foundHead.hidden = true; filter(); return; }
      try {
        const r = await fetch(`${BASE}/members/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
        if (!r.ok || mine !== ask) return;
        found.replaceChildren(...(await r.json()).results.map((m) => {
          const a = el('a', 'cmdk-i'); a.href = mode === 'fee' ? m.pay : m.url;
          if (mode === 'visit') a.addEventListener('click', (e) => { e.preventDefault(); const f = $('#visit-form'); f.action = `${BASE}/members/${m.id}/checkin`; f.submit(); });
          const av = el('span', 'avatar tone-' + m.tone, m.photo ? '' : m.initials); if (m.photo) { const i = el('img'); i.src = m.photo; i.alt = ''; av.append(i); }
          const t = el('span'); t.append(el('b', 'list-title', m.name), el('small', '', m.code + ' · ' + m.phone + (mode === 'fee' && m.due ? ' · owes ' + m.due : '')));
          a.append(av, t, el('span', 'badge badge-' + m.status, m.status_label));
          return a;
        }));
        foundHead.hidden = !found.children.length; filter();
      } catch { /* offline: pages still work */ }
    };
    const open = (want) => { if (box.open) return; mode = want === 'fee' || want === 'visit' ? want : ''; $$('.cmdk-mode', box).forEach((p) => { p.hidden = p.dataset.mode !== mode; }); input.value = ''; found.replaceChildren(); foundHead.hidden = true; input.placeholder = mode ? 'Name or phone number' : 'Name, phone, or what you want to do'; box.showModal(); input.select(); filter(); };
    $$('[data-cmdk]').forEach((b) => b.addEventListener('click', () => open(b.dataset.cmdk)));
    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); box.open ? box.close() : open(); }
      if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName) && !$('dialog[open]')) { e.preventDefault(); open(); }
    });
    input.addEventListener('input', () => { filter(); clearTimeout(timer); timer = setTimeout(members, 160); });
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); pick(on + 1, true); }
      if (e.key === 'ArrowUp') { e.preventDefault(); pick(on - 1, true); }
      if (e.key === 'Enter') { e.preventDefault(); const n = shown()[on]; if (n) n.click(); }
    });
    list.addEventListener('pointermove', (e) => { const n = e.target.closest('.cmdk-i'); if (n && !n.classList.contains('is-on')) pick(shown().indexOf(n)); });
    box.addEventListener('click', (e) => { if (e.target === box || e.target.closest('.cmdk-i')) box.close(); });
  }

  /* ---------- The 3D object beside a page's title looks at the pointer, and turns once more when you reach for it ---------- */
  const head = $('.page-head');
  if (head && !calm) {
    let near = false, until = 0;
    const reach = (e, r) => { const x = e.clientX - r.left, at = innerWidth > 640 ? x < 110 : x > r.width - 90; if (at && !near && e.timeStamp > until) { until = e.timeStamp + 1300; head.classList.toggle('is-again'); } near = at; };
    head.addEventListener('pointermove', (e) => { if (e.pointerType === 'touch') return; const r = head.getBoundingClientRect(); head.style.setProperty('--tx', ((e.clientX - r.left) / r.width - 0.5).toFixed(2)); head.style.setProperty('--ty', ((e.clientY - r.top) / r.height - 0.5).toFixed(2)); reach(e, r); }, { passive: true });
    head.addEventListener('pointerdown', (e) => { near = false; reach(e, head.getBoundingClientRect()); });
    head.addEventListener('pointerleave', () => { near = false; head.style.setProperty('--tx', 0); head.style.setProperty('--ty', 0); });
  }

  /* ---------- The membership card turns over ---------- */
  $$('[data-flip]').forEach((f) => {
    const turn = () => { const t = f.classList.toggle('is-turned'); $$('[data-flip-go]').forEach((b) => b.setAttribute('aria-expanded', String(t))); };
    f.addEventListener('click', (e) => { if (!e.target.closest('a, button')) turn(); });
    $$('[data-flip-go]').forEach((b) => b.addEventListener('click', turn));
  });

  /* ---------- A to-do that is done leaves the list ---------- */
  $$('.todo-row [data-reminded]').forEach((a) => a.addEventListener('click', () => {
    const row = a.closest('.todo-row'); if (!row || calm) return;
    setTimeout(() => { row.style.height = row.offsetHeight + 'px'; requestAnimationFrame(() => { row.classList.add('is-leaving-row'); row.style.height = 0; row.style.paddingBlock = 0; row.style.borderWidth = 0; }); setTimeout(() => row.remove(), 560); }, 1500);
  }));

  root.classList.add('is-moving');
})();
