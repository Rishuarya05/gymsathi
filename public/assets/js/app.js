/* GymSathi: small, dependency-free behaviours shared by every page. */
(function () {
  'use strict';

  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const root = document.documentElement;
  const BASE = root.dataset.base || '';
  const TOKEN = ($('meta[name="csrf-token"]') || {}).content || '';
  const JS_DIR = (document.currentScript ? document.currentScript.src : '').replace(/app\.js.*$/, '');
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
  // The page sends the Hindi or Hinglish of the words written here. tr('# of #', 1, 4) fills the numbers in.
  const WORDS = JSON.parse(($('#gs-words') || {}).textContent || '{}');
  const tr = window.tr = (text, ...nums) => { let i = 0; const t = WORDS[text] || text; return nums.length ? t.replace(/\{(\d)\}|#/g, (m, k) => nums[k ? k - 1 : i++] ?? '') : t; };
  const post = (path, data = {}) => fetch(path.startsWith('http') || path.startsWith(BASE + '/') && BASE ? path : BASE + path, {
    method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' }, body: new URLSearchParams({ _token: TOKEN, ...data }),
  });
  const store = { get: (k) => { try { return localStorage.getItem(k); } catch { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* blocked: fine */ } } };
  window.GS = { $, $$, BASE, el, post, calm };

  // Icons are drawn by the server (inline SVG); these few are needed by scripts
  const SVG = {
    'circle-check': '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    'circle-alert': '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
    info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
  };
  const svgIcon = (name) => {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    Object.entries({ viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', class: 'icon', 'aria-hidden': 'true' })
      .forEach(([k, v]) => s.setAttribute(k, v));
    s.innerHTML = SVG[name] || SVG.info;
    return s;
  };

  /* ---------- Light / dark, and language: each person's own choice, kept in their browser ---------- */
  const remember = (k, v) => { document.cookie = `${k}=${v};path=${BASE || '/'};max-age=31536000;samesite=lax`; };
  $$('[data-theme-toggle]').forEach((b) => b.addEventListener('click', (e) => {
    const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
    const swap = () => {
      root.dataset.theme = next;
      const meta = $('meta[name="theme-color"]');
      if (meta) meta.content = next === 'dark' ? '#0d0f13' : '#f6f7f9';
    };
    remember('gs_theme', next);
    if (!document.startViewTransition || calm) { swap(); return; }
    const r = b.getBoundingClientRect();
    root.style.setProperty('--tx', (e.clientX || r.left + r.width / 2) + 'px');
    root.style.setProperty('--ty', (e.clientY || r.top + r.height / 2) + 'px');
    root.classList.add('is-theming');
    const done = () => root.classList.remove('is-theming');
    document.startViewTransition(swap).finished.then(done, done);
  }));
  $$('button[data-lang]').forEach((b) => b.addEventListener('click', () => { remember('gs_lang', b.dataset.lang); window.location.reload(); }));

  /* ---------- Menu on phones ---------- */
  const sidebar = $('.sidebar');
  const scrim = $('.scrim');
  const toggleSidebar = (open) => {
    if (!sidebar) return;
    sidebar.classList.toggle('is-open', open);
    scrim && scrim.classList.toggle('is-on', open);
    if (open) { const a = $('a', sidebar); a && a.focus({ preventScroll: true }); }
  };
  $$('[data-menu]').forEach((b) => b.addEventListener('click', () => toggleSidebar(true)));
  scrim && scrim.addEventListener('click', () => toggleSidebar(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') toggleSidebar(false); });

  const topbar = $('.topbar');
  if (topbar) {
    const onScroll = () => topbar.classList.toggle('is-scrolled', window.scrollY > 4);
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }
  $$('.subtabs .is-active, .tabs .is-active').forEach((a) => { const p = a.parentElement; p.scrollLeft = a.offsetLeft - p.clientWidth / 2 + a.clientWidth / 2; });

  /* ---------- Dropdowns ---------- */
  const closeDropdowns = () => {
    $$('.dropdown.is-open').forEach((m) => m.classList.remove('is-open'));
    $$('[data-dropdown][aria-expanded="true"]').forEach((b) => b.setAttribute('aria-expanded', 'false'));
  };
  $$('[data-dropdown]').forEach((btn) => {
    const menu = document.getElementById(btn.dataset.dropdown);
    btn.addEventListener('click', (e) => {
      e.stopPropagation();
      const open = !menu.classList.contains('is-open');
      closeDropdowns();
      menu.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', String(open));
    });
    menu && menu.addEventListener('click', (e) => e.target.closest('.lang-pick') && e.stopPropagation());
  });
  document.addEventListener('click', closeDropdowns);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeDropdowns(); });

  /* ---------- Short messages at the bottom ---------- */
  const toastIcons = { success: 'circle-check', error: 'circle-alert', info: 'info' };
  window.toast = function (message, type = 'success') {
    message = tr(message);
    let box = $('.toasts');
    if (!box) { box = el('div', 'toasts'); document.body.appendChild(box); }
    const t = el('div', 'toast toast-' + type);
    t.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const close = el('button', '', '✕'); close.type = 'button'; close.setAttribute('aria-label', 'Close');
    t.append(svgIcon(toastIcons[type] || 'info'), el('div', '', message), close);
    box.appendChild(t);
    const remove = () => { t.classList.add('is-leaving'); setTimeout(() => t.remove(), 260); };
    close.addEventListener('click', remove);
    setTimeout(remove, Math.max(type === 'error' ? 7000 : 4200, message.length * 65));
  };
  $$('[data-toast]').forEach((n) => window.toast(n.dataset.toast, n.dataset.toastType));

  /* ---------- Dialogs ---------- */
  const openDialog = (d, btn) => {
    if (!d || d.open) return;
    const form = $('form', d);
    if (btn && btn.dataset.action && form) form.action = btn.dataset.action;
    if (btn) $$('[data-fill]', d).forEach((n) => { const v = btn.dataset[n.dataset.fill]; if (v !== undefined) n.textContent = v; });
    if (btn && btn.dataset.values && form) {
      Object.entries(JSON.parse(btn.dataset.values)).forEach(([k, v]) => {
        const f = form.elements[k];
        if (!f) return;
        if (f.type === 'checkbox') f.checked = !!v; else f.value = v === null ? '' : v;
      });
    }
    d.showModal();
    const first = $('[autofocus]', d) || $('input:not([type=hidden]):not([type=radio]):not([type=checkbox]), textarea, select', d);
    first && first.focus();
  };
  $$('[data-modal-open]').forEach((btn) => btn.addEventListener('click', () => openDialog(document.getElementById(btn.dataset.modalOpen), btn)));
  $$('[data-modal-close]').forEach((b) => b.addEventListener('click', () => b.closest('dialog').close()));
  $$('dialog.modal').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
  openDialog($('dialog.modal[data-autoopen]')); // came back with a mistake: show it again
  const openFromAddress = () => {
    const d = /^#[a-z-]+$/.test(window.location.hash) ? $('dialog' + window.location.hash) : null;
    if (d) { openDialog(d); window.history.replaceState(null, '', window.location.pathname + window.location.search); }
  };
  openFromAddress();
  window.addEventListener('hashchange', openFromAddress);

  /* ---------- Forms: ask first, show progress, never send twice ---------- */
  const ask = (form, submitter) => {
    const d = el('dialog', 'modal');
    const head = el('div', 'modal-head');
    const words = el('div');
    words.append(el('h2', '', form.dataset.confirm), el('p', '', form.dataset.confirmNote || ''));
    head.append(words);
    const foot = el('div', 'modal-foot');
    const no = el('button', 'btn btn-secondary', tr('Go back'));
    const yes = el('button', 'btn ' + (form.dataset.confirmTone === 'plain' ? 'btn-primary' : 'btn-danger'), form.dataset.confirmYes || (submitter && submitter.textContent.trim()) || tr('Yes'));
    no.type = yes.type = 'button';
    foot.append(no, yes);
    const pad = el('div'); pad.style.height = '16px';
    d.append(head, pad, foot);
    document.body.appendChild(d);
    d.addEventListener('close', () => d.remove());
    d.addEventListener('click', (e) => { if (e.target === d) d.close(); });
    no.addEventListener('click', () => d.close());
    yes.addEventListener('click', () => { form.dataset.agreed = '1'; d.close(); form.requestSubmit(submitter || undefined); });
    d.showModal();
    yes.focus();
  };
  $$('form').forEach((f) => f.addEventListener('submit', (e) => {
    if (f.dataset.confirm && !f.dataset.agreed) { e.preventDefault(); e.stopImmediatePropagation(); ask(f, e.submitter); return; }
    delete f.dataset.agreed;
    if (f.dataset.sent) { e.preventDefault(); return; } // Enter pressed twice: don't save twice
    if (f.target === '_blank' || f.hasAttribute('data-free')) return;
    const btn = e.submitter || $('[type=submit]', f);
    setTimeout(() => {
      if (e.defaultPrevented) return;
      f.dataset.sent = '1';
      btn && btn.classList.add('is-loading');
    }, 0);
  }));
  // Back button: the page returns exactly as it was left, so make its buttons work again
  window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    $$('form[data-sent]').forEach((f) => { delete f.dataset.sent; });
    $$('.btn.is-loading').forEach((b) => b.classList.remove('is-loading'));
  });
  // A form came back with a mistake: take them to it
  const firstError = $('.field-error');
  firstError && !firstError.closest('dialog') && (firstError.closest('.field') || firstError).scrollIntoView({ block: 'center' });

  $$('[data-rule-toggle]').forEach((i) => i.addEventListener('change', () => i.closest('.rule').classList.toggle('is-on', i.checked)));
  $$('[data-auto-submit]').forEach((i) => i.addEventListener('change', () => i.form.requestSubmit()));
  $$('[data-back]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); if (window.history.length > 1) window.history.back(); else window.location.href = BASE + '/'; }));
  $$('[data-print]').forEach((b) => b.addEventListener('click', () => window.print()));
  if ($('[data-print-now]')) window.addEventListener('load', () => setTimeout(() => window.print(), 350));

  $$('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
    const src = b.dataset.copy.startsWith('#') ? $(b.dataset.copy) : null;
    const text = src ? (src.value ?? src.textContent) : b.dataset.copy;
    try { await navigator.clipboard.writeText(text.trim()); window.toast('Copied'); }
    catch { window.toast('Could not copy. Please select and copy it yourself.', 'error'); }
  }));

  // A row of the members list opens the member, wherever you tap it
  $$('tr.is-link').forEach((r) => r.addEventListener('click', (e) => { if (!e.target.closest('a, button, form')) { const a = $('a.name', r); a && a.click(); } }));

  // Tabs that swap panels on the same page
  $$('[data-tabs]').forEach((box) => {
    const tabs = $$('[data-tab]', box);
    tabs.forEach((t) => t.addEventListener('click', () => {
      tabs.forEach((x) => { x.setAttribute('aria-selected', String(x === t)); document.getElementById(x.dataset.tab).hidden = x !== t; });
      const note = $('[data-tab-note]', box);
      if (note && t.dataset.note) note.textContent = t.dataset.note;
    }));
  });

  // A "Remind" button outside the reminders page: write down that this member was reminded
  $$('[data-reminded]').forEach((a) => a.addEventListener('click', () => {
    post('/members/' + a.dataset.reminded + '/reminded').catch(() => {});
    setTimeout(() => { const b = el('span', 'badge badge-active', tr('Reminded')); a.replaceWith(b); }, 400);
  }));

  /* ---------- Photo: preview, and shrink before sending ----------
     Phone photos are often 5-12 MB. They are redrawn here as a small JPEG, so they upload fast on a
     slow connection, and formats only the browser can read still work. */
  // iPhone HEIC photos: most browsers can't open them, so a converter is fetched, only when one is picked
  const fromHeic = async (file) => {
    if (!window.heic2any) {
      await new Promise((ok, no) => {
        const s = document.createElement('script');
        s.src = JS_DIR + 'vendor/heic2any.js'; s.onload = ok; s.onerror = no;
        document.head.appendChild(s);
      });
    }
    const out = await window.heic2any({ blob: file, toType: 'image/jpeg', quality: 0.9 });
    return Array.isArray(out) ? out[0] : out;
  };
  const shrinkPhoto = async (file) => {
    let img;
    try {
      img = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (e) {
      const head = new TextDecoder('latin1').decode(await file.slice(4, 12).arrayBuffer());
      if (!/^ftyp(hei|hev|mif|msf)/.test(head)) throw e;
      window.toast('Converting the iPhone photo…', 'info');
      img = await createImageBitmap(await fromHeic(file));
    }
    const scale = Math.min(1, 1280 / Math.max(img.width, img.height));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(img.width * scale));
    c.height = Math.max(1, Math.round(img.height * scale));
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, c.width, c.height);
    ctx.drawImage(img, 0, 0, c.width, c.height);
    const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.88));
    if (!blob) throw new Error('no image');
    return new File([blob], 'photo.jpg', { type: 'image/jpeg' });
  };
  $$('[data-photo-input]').forEach((input) => {
    const preview = document.getElementById(input.dataset.photoInput);
    const original = preview && { bg: preview.style.backgroundImage, has: preview.classList.contains('has-photo') };
    const buttons = $$('[type=submit]', input.form);
    let turn = 0;
    input.addEventListener('change', async () => {
      const mine = ++turn;
      const file = input.files && input.files[0];
      if (!preview) return;
      if (!file) { preview.style.backgroundImage = original.bg; preview.classList.toggle('has-photo', original.has); return; }
      buttons.forEach((b) => { b.disabled = true; });
      let ready = null;
      try { ready = await shrinkPhoto(file); } catch { /* not a picture this browser can read */ }
      if (mine !== turn) return; // another photo was picked meanwhile
      buttons.forEach((b) => { b.disabled = false; });
      if (!ready) {
        input.value = '';
        preview.style.backgroundImage = original.bg; preview.classList.toggle('has-photo', original.has);
        window.toast('This photo can’t be opened here. Please choose a JPG or PNG.', 'error');
        return;
      }
      try { const dt = new DataTransfer(); dt.items.add(ready); input.files = dt.files; } catch { /* old browser: send the original */ }
      preview.style.backgroundImage = `url("${URL.createObjectURL(ready)}")`;
      preview.classList.add('has-photo');
      const remove = $('[name=remove_photo]', input.form);
      if (remove) remove.checked = false;
    });
  });

  /* ---------- QR codes ---------- */
  window.renderQr = function (el, text) {
    if (!window.qrcode || !el) return;
    window.qrcode.stringToBytes = window.qrcode.stringToBytesFuncs['UTF-8'];
    const qr = window.qrcode(0, 'M');
    qr.addData(text);
    qr.make();
    el.innerHTML = qr.createSvgTag(4, 0);
    const svg = el.querySelector('svg');
    if (svg) { svg.removeAttribute('width'); svg.removeAttribute('height'); svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', 'QR code'); }
  };
  $$('[data-qr]').forEach((el) => window.renderQr(el, el.dataset.qr));

  /* ---------- Numbers on charts ---------- */
  $$('.chart').forEach((chart) => {
    const tip = $('.chart-tip', chart);
    if (!tip) return;
    const show = (hit) => {
      const box = chart.getBoundingClientRect();
      const r = hit.getBoundingClientRect();
      const bar = $('i', hit);
      tip.replaceChildren(el('strong', '', hit.dataset.value), el('span', '', hit.dataset.label));
      const half = tip.offsetWidth / 2;
      tip.style.left = Math.min(box.width - half, Math.max(half, r.left - box.left + r.width / 2)) + 'px';
      tip.style.top = ((bar ? bar.getBoundingClientRect().top : r.bottom) - box.top) + 'px';
      tip.classList.add('is-on');
    };
    $$('[data-value]', chart).forEach((h) => {
      h.addEventListener('pointerenter', () => show(h));
      h.addEventListener('pointerleave', () => tip.classList.remove('is-on'));
    });
  });

  /* ---------- Say it or type it ---------- */
  const say = $('[data-say]');
  if (say) {
    const form = $('[data-say-form]', say), input = form.elements.line, out = $('[data-say-out]', say), note = $('[data-say-note]', say), mic = $('[data-say-mic]', say);
    const find = async () => {
      if (input.value.trim().length < 2) return;
      out.replaceChildren();
      try {
        const r = await (await post(say.dataset.say, { line: input.value })).json();
        note.textContent = tr(r.ok ? 'Is this right? Tap to fill the form. Nothing is saved until you press Save.' : r.error);
        (r.options || []).forEach((o) => {
          const a = el('a', 'list-item'); a.href = o.url;
          const av = el('span', 'avatar avatar-sm tone-' + (o.tone || 1), o.photo ? '' : (o.initials || '₹'));
          if (o.photo) { const i = el('img'); i.src = o.photo; i.alt = ''; av.append(i); }
          const main = el('span', 'list-main');
          main.append(el('span', 'list-title', o.title), el('span', 'list-sub', o.sub));
          a.append(av, main);
          out.append(a);
        });
        const first = $('a', out); first && first.focus();
      } catch { note.textContent = tr('No internet right now. Try again.'); }
    };
    form.addEventListener('submit', (e) => { e.preventDefault(); e.stopImmediatePropagation(); find(); }, true);
    const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
    if (Speech && mic) {
      mic.hidden = false;
      let rec = null;
      const start = () => {
        if (rec) { rec.stop(); return; }
        rec = new Speech();
        rec.lang = 'en-IN'; rec.interimResults = true;
        rec.onresult = (e) => { input.value = Array.from(e.results).map((r) => r[0].transcript).join(' '); };
        rec.onerror = (e) => { note.textContent = tr(e.error === 'not-allowed' ? 'Allow the microphone in your browser, or type it here.' : 'Didn’t catch that. Tap the mic and say it again, or type it.'); };
        rec.onend = () => { rec = null; mic.classList.remove('is-on'); find(); };
        mic.classList.add('is-on');
        note.textContent = tr('Listening… say the name and the amount.');
        rec.start();
      };
      mic.addEventListener('click', start);
    }
  }

  /* ---------- Saying a payment out loud ---------- */
  const speak = (name, amount) => {
    if (!('speechSynthesis' in window)) return;
    const go = () => {
      const hindi = window.speechSynthesis.getVoices().find((v) => v.lang.startsWith('hi'));
      const u = new SpeechSynthesisUtterance(hindi ? `${name} से ${amount} रुपये मिले` : `Received ${amount} rupees from ${name}`);
      u.lang = hindi ? 'hi-IN' : 'en-IN';
      if (hindi) u.voice = hindi;
      u.rate = 0.95;
      window.speechSynthesis.speak(u);
    };
    window.speechSynthesis.getVoices().length ? go() : setTimeout(go, 500);
  };
  const paidNow = $('[data-say-paid]');
  if (paidNow) {
    const { id, name, amount } = JSON.parse(paidNow.dataset.sayPaid);
    if (Number(store.get('gs_pay') || 0) < id) { store.set('gs_pay', String(id)); speak(name, amount); }
  }

  /* ---------- Pages that stay open all day keep themselves fresh ---------- */
  if (root.dataset.tick) {
    const tick = () => fetch(BASE + '/reminders/tick', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => {});
    setTimeout(tick, 1200);
    setInterval(tick, 5 * 60 * 1000);

    const live = async () => {
      let d;
      try { const r = await fetch(BASE + '/live', { credentials: 'same-origin', headers: { Accept: 'application/json' } }); if (!r.ok || r.redirected) return; d = await r.json(); } catch { return; }
      $$('[data-live="in"]').forEach((n) => { n.textContent = d.in; });
      $$('[data-live="visits"]').forEach((n) => { n.textContent = d.visits; });
      $$('[data-live-dot]').forEach((n) => n.classList.toggle('off', !d.in));
      if (!d.pay) return;
      const last = store.get('gs_pay');
      if (last !== null && d.pay.id > Number(last) && d.pay.auto) {
        window.toast(d.pay.text);
        if (root.dataset.voice) speak(d.pay.name, d.pay.amount);
      }
      if (last === null || d.pay.id > Number(last)) store.set('gs_pay', String(d.pay.id));
    };
    setTimeout(live, 2500);
    setInterval(live, 25 * 1000);
  } else if (Date.now() - Number(store.get('gs_pulse') || 0) > 10 * 60 * 1000) {
    // Other pages (members' phones, the join form) quietly keep every gym's reminders moving too
    store.set('gs_pulse', String(Date.now()));
    setTimeout(() => fetch(BASE + '/pulse', { headers: { Accept: 'application/json' } }).catch(() => {}), 2500);
  }

  /* ---------- A member waiting for their payment to be confirmed: show it the moment it is ---------- */
  const wait = $('[data-wait]');
  if (wait) {
    let left = 120; // about 15 minutes
    const ask = async () => {
      if (document.visibilityState === 'visible') {
        try {
          const r = await fetch(wait.dataset.wait, { headers: { Accept: 'application/json' } });
          if (r.ok && !(await r.json()).waiting) { window.location.reload(); return; }
        } catch { /* offline: try again */ }
        left -= 1;
      }
      if (left > 0) setTimeout(ask, 7000);
    };
    setTimeout(ask, 4000);
  }

  /* ---------- Delight: confetti for a payment, light that follows the cursor, a card that tilts ---------- */
  if (!calm) {
    const burst = (origin) => {
      const c = document.createElement('canvas');
      c.className = 'confetti';
      const dpr = Math.min(2, window.devicePixelRatio || 1);
      c.width = innerWidth * dpr; c.height = innerHeight * dpr;
      document.body.appendChild(c);
      const ctx = c.getContext('2d'); ctx.scale(dpr, dpr);
      const colors = ['#2f6bff', '#17bde3', '#10a36b', '#f59e0b', '#e0446a', '#6b5cff'];
      const r = origin.getBoundingClientRect();
      const ox = r.left + 40, oy = r.top + r.height / 2;
      const bits = Array.from({ length: 110 }, () => {
        const a = -Math.PI / 2 + (Math.random() - 0.5) * 2.2, v = 6 + Math.random() * 8;
        return { x: ox, y: oy, vx: Math.cos(a) * v + 2, vy: Math.sin(a) * v, w: 5 + Math.random() * 5, h: 7 + Math.random() * 6, r: Math.random() * 6, vr: (Math.random() - 0.5) * 0.4, c: colors[(Math.random() * colors.length) | 0] };
      });
      const t0 = performance.now();
      const step = (t) => {
        const p = (t - t0) / 1800;
        ctx.clearRect(0, 0, innerWidth, innerHeight);
        bits.forEach((b) => { b.vy += 0.32; b.vx *= 0.99; b.x += b.vx; b.y += b.vy; b.r += b.vr;
          ctx.save(); ctx.globalAlpha = Math.max(0, 1 - p); ctx.translate(b.x, b.y); ctx.rotate(b.r); ctx.fillStyle = b.c; ctx.fillRect(-b.w / 2, -b.h / 2, b.w, b.h); ctx.restore(); });
        if (p < 1) requestAnimationFrame(step); else c.remove();
      };
      requestAnimationFrame(step);
    };
    const party = $('[data-confetti]');
    if (party) setTimeout(() => burst(party), 450);

    document.addEventListener('pointermove', (e) => {
      const el = e.target.closest && e.target.closest('.spot');
      if (!el) return;
      const r = el.getBoundingClientRect();
      el.style.setProperty('--mx', (e.clientX - r.left) + 'px');
      el.style.setProperty('--my', (e.clientY - r.top) + 'px');
    }, { passive: true });

    // photos that drift a little slower or faster than the page
    const drift = $$('[data-parallax]');
    if (drift.length) {
      let ticking = false;
      const move = () => {
        drift.forEach((n) => { const r = n.parentElement.getBoundingClientRect(); n.style.transform = `translate3d(0, ${((r.top + r.height / 2 - innerHeight / 2) * parseFloat(n.dataset.parallax)).toFixed(1)}px, 0)`; });
        ticking = false;
      };
      window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(move); } }, { passive: true });
      move();
    }

    $$('[data-tilt]').forEach((card) => {
      const set = (x, y) => {
        card.style.transform = `perspective(900px) rotateX(${(-y * 8).toFixed(2)}deg) rotateY(${(x * 10).toFixed(2)}deg)`;
        card.style.setProperty('--sx', ((x + 0.5) * 100).toFixed(1) + '%');
        card.style.setProperty('--sy', ((y + 0.5) * 100).toFixed(1) + '%');
        card.style.setProperty('--s', ((x + 0.5) * 100).toFixed(1));
      };
      card.addEventListener('pointermove', (e) => {
        if (e.pointerType === 'touch') return;
        const r = card.getBoundingClientRect();
        set((e.clientX - r.left) / r.width - 0.5, (e.clientY - r.top) / r.height - 0.5);
      });
      card.addEventListener('pointerleave', () => { card.style.transform = ''; });
      // phones: the card follows how the phone is held (no permission needed on Android; iPhone asks, so it is skipped there)
      if ('DeviceOrientationEvent' in window && typeof DeviceOrientationEvent.requestPermission !== 'function') {
        window.addEventListener('deviceorientation', (e) => {
          if (e.beta === null) return;
          set(Math.max(-0.5, Math.min(0.5, (e.gamma || 0) / 40)), Math.max(-0.5, Math.min(0.5, ((e.beta || 0) - 45) / 50)));
        }, { passive: true });
      }
    });
  }

  /* ---------- Motion: parts of a page that arrive as you scroll ----------
     Nothing is hidden unless this script is running, and all of it is off when the phone asks for less motion. */
  if (!calm && 'IntersectionObserver' in window) {
    const parts = $$('[data-reveal]');
    if (parts.length) {
      root.classList.add('motion');
      const io = new IntersectionObserver((entries) => entries.forEach((en) => {
        if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
      }), { rootMargin: '0px 0px -8% 0px' });
      parts.forEach((n) => {
        const i = Array.from(n.parentElement.children).filter((c) => c.hasAttribute('data-reveal')).indexOf(n);
        n.style.setProperty('--d', Math.min(i, 5) * 70 + 'ms');
        io.observe(n);
      });
    }
  }
})();
