/* Joining form: one short step at a time (each finished step loads a plate on the bar), 10-digit numbers,
   and a half-filled form is remembered on this phone. Without this script it is one normal long form. */
(function () {
  'use strict';
  const form = document.querySelector('.join-card');
  if (!form || form.tagName !== 'FORM') return;
  form.querySelectorAll('input[inputmode="numeric"]').forEach((i) => i.addEventListener('input', () => {
    const d = i.value.replace(/\D/g, '').replace(/^(91|0)(?=\d{10}$)/, '').slice(0, 10);
    if (d !== i.value) i.value = d;
  }));

  const key = 'gs_join_' + location.pathname;
  const fields = Array.from(form.elements).filter((f) => f.name && !['_token', 'website', 'photo', 'photo_draft', 'consent', 'ref'].includes(f.name) && f.type !== 'file' && !f.readOnly);
  try {
    const saved = JSON.parse(sessionStorage.getItem(key) || '{}');
    if (!form.querySelector('.field-error')) fields.forEach((f) => {
      if (!(f.name in saved)) return;
      if (f.type === 'radio') f.checked = f.value === saved[f.name];
      else if (!f.value) f.value = saved[f.name];
    });
    form.addEventListener('input', () => {
      const out = {};
      fields.forEach((f) => { if (f.type === 'radio') { if (f.checked) out[f.name] = f.value; } else out[f.name] = f.value; });
      sessionStorage.setItem(key, JSON.stringify(out));
    });
    form.addEventListener('submit', () => sessionStorage.removeItem(key));
  } catch { /* storage blocked: fine */ }

  /* ---------- One step at a time ---------- */
  const heads = Array.from(form.querySelectorAll(':scope > .join-step'));
  if (heads.length < 2) return;
  const tr = window.tr || ((s) => s);
  const make = (tag, cls, text) => { const n = document.createElement(tag); n.className = cls; if (text) n.textContent = text; return n; };
  const steps = heads.map((h) => {
    const box = make('div', 'wz-step');
    h.before(box);
    let n = h;
    while (n && (n === h || !n.classList.contains('join-step'))) { const next = n.nextElementSibling; box.append(n); n = next; }
    return box;
  });
  const send = steps[steps.length - 1].querySelector('button[type="submit"]');
  const colors = ['#d7262b', '#1f4fe8', '#f2ad00', '#14924f'];
  const bar = make('div', 'wz-bar'); const count = make('span', '');
  const plates = steps.map((_, i) => { const p = document.createElement('i'); p.style.setProperty('--c', colors[i % 4]); bar.append(p); return p; });
  bar.append(count); steps[0].before(bar); form.classList.add('wz');
  let at = 0;

  const problem = (step) => {
    const name = step.querySelector('[name=name]'), phone = step.querySelector('[name=phone]'), photo = step.querySelector('[name=photo]'), gender = step.querySelector('[name=gender]');
    if (photo && form.action.indexOf('/join/') > 0 && !photo.files.length && !step.querySelector('[name=photo_draft]')) return [step.querySelector('label[for=jphoto]'), 'Please add your photo first'];
    if (name && name.value.trim().length < 2) return [name, 'Write your full name'];
    if (phone && !/^[6-9]\d{9}$/.test(phone.value.replace(/\D/g, '').slice(-10))) return [phone, 'Write your 10-digit WhatsApp number'];
    if (gender && form.action.indexOf('/join/') > 0 && !step.querySelector('[name=gender]:checked')) return [step.querySelector('.seg'), 'Choose one'];
    return null;
  };
  const show = (i, jump) => {
    const back = i < at; at = i;
    steps.forEach((s, n) => { s.hidden = n !== i; s.classList.toggle('is-back', back); });
    plates.forEach((p, n) => p.classList.toggle('is-on', n <= i));
    count.textContent = tr('# of #', i + 1, steps.length);
    if (!jump) bar.scrollIntoView({ block: 'center', behavior: 'smooth' });
    window.dispatchEvent(new Event('resize'));
  };
  steps.forEach((s, i) => {
    const nav = make('div', 'wz-nav');
    if (i) { const b = make('button', 'btn btn-secondary btn-lg', tr('Back')); b.type = 'button'; b.addEventListener('click', () => show(i - 1)); nav.append(b); }
    if (i < steps.length - 1) {
      const n = make('button', 'btn btn-primary btn-lg', tr('Next')); n.type = 'button';
      n.addEventListener('click', () => {
        const bad = problem(s);
        if (bad) { bad[0].classList.remove('is-invalid'); void bad[0].offsetWidth; bad[0].classList.add('is-invalid'); bad[0].scrollIntoView({ block: 'center', behavior: 'smooth' }); if (bad[0].focus) bad[0].focus({ preventScroll: true }); window.toast && window.toast(bad[1], 'error'); return; }
        show(i + 1);
      });
      nav.append(n);
    } else if (send) { send.classList.remove('mt-3', 'btn-block'); nav.append(send); }
    s.append(nav);
  });
  form.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && at < steps.length - 1) { e.preventDefault(); steps[at].querySelector('.wz-nav .btn-primary').click(); } });
  form.addEventListener('input', (e) => e.target.classList && e.target.classList.remove('is-invalid'));
  const wrong = steps.findIndex((s) => s.querySelector('.field-error'));
  show(Math.max(0, wrong), true);
})();
