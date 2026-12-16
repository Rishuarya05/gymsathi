/* Reminders: the WhatsApp send list, guided "one by one" sending, and the message editor. */
(function () {
  'use strict';

  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const BASE = document.documentElement.dataset.base || '';
  const csrf = ($('meta[name="csrf-token"]') || {}).content || '';

  const post = (path) => fetch(BASE + path, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
  }).then((r) => r.json().catch(() => ({})).then((d) => (r.ok && d.summary
    ? d
    : Promise.reject(new Error(d.error || 'Couldn’t save that. Check your internet and try again.')))));
  const fail = (err) => window.toast && window.toast(err.message, 'error');

  /* ───────── Send list ───────── */
  const queue = $('[data-queue]');
  if (queue) {
    const updateCounts = (summary) => {
      if (!summary) return;
      $$('[data-count]').forEach((el) => {
        if (summary[el.dataset.count] !== undefined) el.textContent = summary[el.dataset.count];
      });
    };
    const pendingRows = () => $$('.rem-item:not(.is-sent):not(.is-gone)', queue);
    const checkEmpty = () => {
      const empty = $('[data-queue-empty]');
      if (empty) empty.hidden = pendingRows().length > 0 || $$('.rem-item.is-sent', queue).length > 0;
      const all = $('[data-send-all]');
      if (all && !pendingRows().length) all.hidden = true;
    };

    const markSent = (row) => {
      if (!row || row.classList.contains('is-sent')) return;
      row.classList.add('is-sent');
      post('/reminders/' + row.dataset.rem + '/sent')
        .then((d) => updateCounts(d.summary))
        .catch((err) => { row.classList.remove('is-sent'); fail(err); });
      checkEmpty();
      guide.advance();
    };

    queue.addEventListener('click', (e) => {
      const send = e.target.closest('[data-send]');
      if (send) { markSent(send.closest('.rem-item')); return; } // the link itself opens WhatsApp
      const skip = e.target.closest('[data-skip]');
      if (skip) {
        const row = skip.closest('.rem-item');
        row.classList.add('is-gone');
        post('/reminders/' + skip.dataset.skip + '/skip')
          .then((d) => { updateCounts(d.summary); setTimeout(() => { row.remove(); checkEmpty(); }, 260); })
          .catch((err) => { row.classList.remove('is-gone'); fail(err); });
        guide.advance();
      }
    });

    /* Guided mode: a bar at the bottom always holds the next member. One tap → WhatsApp opens.
       (Browsers only open WhatsApp from a real tap, so it can't send them all by itself.) */
    const bar = $('[data-send-bar]');
    const guide = {
      on: false,
      current: null,
      start() { this.on = true; this.total = pendingRows().length; this.done = 0; this.show(); },
      stop() { this.on = false; if (bar) bar.hidden = true; $$('.rem-item.is-focus', queue).forEach((r) => r.classList.remove('is-focus')); },
      advance() { if (this.on) { this.done += 1; setTimeout(() => this.show(), 350); } },
      show() {
        const next = pendingRows()[0];
        $$('.rem-item.is-focus', queue).forEach((r) => r.classList.remove('is-focus'));
        if (!next) {
          this.stop();
          window.toast && window.toast('All reminders sent. Nice work! 🎉');
          return;
        }
        this.current = next;
        next.classList.add('is-focus');
        next.scrollIntoView({ behavior: 'smooth', block: 'center' });
        $('[data-send-next]', bar).textContent = next.dataset.name;
        $('[data-send-step]', bar).textContent = window.tr('Next · # of #', Math.min(this.done + 1, this.total), this.total);
        $('[data-send-go]', bar).href = $('[data-send]', next).href;
        bar.hidden = false;
      },
    };
    if (bar) {
      $('[data-send-go]', bar).addEventListener('click', () => markSent(guide.current));
      $('[data-send-stop]', bar).addEventListener('click', () => guide.stop());
    }
    const all = $('[data-send-all]');
    if (all) all.addEventListener('click', () => guide.start());
  }

  /* ───────── Message editor (settings) ───────── */
  const dataEl = $('#tpl-data');
  if (dataEl) {
    const data = JSON.parse(dataEl.textContent);
    const langInputs = $$('input[data-lang]');
    const lang = () => (langInputs.find((i) => i.checked) || {}).value || 'en';

    const fill = (text) => {
      const s = data.samples;
      const vars = { name: s.name, gym: s.gym, plan: s.plan, date: s.date, amount: s.amount, upi: s.upi, link: s.link, days: s.days[lang()] || s.days.en };
      return text.replace(/\{(\w+)\}/g, (m, k) => (vars[k] !== undefined ? vars[k] : m));
    };
    const linkify = (el, text) => {
      // Preview as plain text; make the link look like a link
      el.replaceChildren();
      text.split(/(https?:\/\/\S+)/).forEach((part, i) => {
        if (i % 2) { const a = document.createElement('span'); a.className = 'pp-link'; a.textContent = part; el.appendChild(a); }
        else el.appendChild(document.createTextNode(part));
      });
    };

    $$('[data-tpl]').forEach((box) => {
      const kind = box.dataset.tpl;
      const ta = $('[data-tpl-text]', box);
      const prev = $('[data-tpl-preview]', box);
      const state = $('[data-tpl-state]', box);
      const count = $('[data-tpl-count]', box);
      const render = () => {
        linkify(prev, fill(ta.value));
        const isDefault = ta.value.trim() === (data.defaults[lang()][kind] || '').trim();
        state.textContent = window.tr(isDefault ? 'Default' : 'Edited');
        state.classList.toggle('badge-brand', !isDefault);
        count.textContent = ta.value.length + ' / 700';
      };
      ta.addEventListener('input', render);
      $('[data-tpl-reset]', box).addEventListener('click', () => { ta.value = data.defaults[lang()][kind]; render(); });
      $$('[data-insert]', box).forEach((chip) => chip.addEventListener('click', () => {
        const v = chip.dataset.insert;
        const a = ta.selectionStart ?? ta.value.length;
        const b = ta.selectionEnd ?? ta.value.length;
        ta.value = ta.value.slice(0, a) + v + ta.value.slice(b);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = a + v.length;
        render();
      }));
      box._render = render;
      render();
    });

    // Switching language swaps every message that still has the default words
    let prevLang = lang();
    langInputs.forEach((input) => input.addEventListener('change', () => {
      const next = lang();
      $$('[data-tpl]').forEach((box) => {
        const ta = $('[data-tpl-text]', box);
        if (ta.value.trim() === (data.defaults[prevLang][box.dataset.tpl] || '').trim()) ta.value = data.defaults[next][box.dataset.tpl];
        box._render();
      });
      prevLang = next;
    }));

    // Dim a rule while it's switched off
    $$('[data-rule-toggle]').forEach((t) => t.addEventListener('change', () => t.closest('.rule').classList.toggle('is-on', t.checked)));
  }
})();
