/* The plan and payment boxes on "Renew" and "Add member": totals, last day, offers and the UPI code, as you type. */
(function () {
  'use strict';
  const form = document.querySelector('form[data-billing]');
  if (!form) return;

  const $ = (s) => form.querySelector(s);
  const $$ = (s) => Array.from(document.querySelectorAll(s));
  const inr = (n) => '₹' + new Intl.NumberFormat('en-IN', { maximumFractionDigits: Number.isInteger(n) ? 0 : 2 }).format(n);
  const prevDue = parseFloat(form.dataset.prevDue || '0');
  const amountInput = $('[name=amount_paid]');
  let amountTouched = amountInput && amountInput.value !== '';
  amountInput && amountInput.addEventListener('input', () => { amountTouched = true; update(); });

  const out = (key, text) => $$(`[data-out="${key}"]`).forEach((n) => { n.textContent = text; });
  const row = (key, show) => $$(`[data-row="${key}"]`).forEach((n) => { n.hidden = !show; });
  document.querySelectorAll('[data-show]').forEach((b) => b.addEventListener('click', () => {
    const t = document.querySelector(b.dataset.show);
    if (t) { t.hidden = false; const i = t.querySelector('input'); i && i.focus(); }
    b.hidden = true;
  }));

  // Same rule as the server: 1 month from 31 Jan ends 28/29 Feb.
  function endDate(start, value, unit, extra) {
    const [y, m, d] = start.split('-').map(Number);
    if (!y) return null;
    let dt;
    if (unit === 'day') dt = new Date(Date.UTC(y, m - 1, d + value - 1));
    else {
      const total = (m - 1) + value;
      const ty = y + Math.floor(total / 12), tm = total % 12;
      const last = new Date(Date.UTC(ty, tm + 1, 0)).getUTCDate();
      dt = new Date(Date.UTC(ty, tm, Math.min(d, last) - 1));
    }
    dt.setUTCDate(dt.getUTCDate() + extra);
    return dt;
  }
  const fmtDate = (dt) => dt ? dt.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }) : '—';

  function update() {
    const plan = $('[name=plan_id]:checked');
    const details = $('[data-billing-details]');
    const card = document.querySelector('[data-summary-card]');
    const skip = !plan || plan.value === '0';
    if (details) details.hidden = skip;
    if (card) card.hidden = skip;
    if (skip) return;

    const price = parseFloat(plan.dataset.price || '0');
    const admissionFee = parseFloat(plan.dataset.admission || '0');
    const admissionBox = $('[name=admission]');
    const admissionRow = $('[data-admission-row]');
    if (admissionRow) admissionRow.hidden = admissionFee <= 0;
    const admission = admissionBox && admissionBox.checked && admissionFee > 0 ? admissionFee : 0;

    // An offer replaces the hand-typed discount
    const sel = $('[name=offer_id]');
    let offer = sel && sel.selectedOptions[0] && sel.value ? sel.selectedOptions[0].dataset : null;
    if (sel) {
      Array.from(sel.options).forEach((o) => { if (o.value) o.disabled = o.dataset.plan !== '0' && o.dataset.plan !== plan.value; });
      if (offer && offer.plan !== '0' && offer.plan !== plan.value) { sel.value = ''; offer = null; }
    }
    let discount = 0, free = 0;
    const box = $('[data-discount-box]');
    if (offer) {
      const v = parseFloat(offer.value);
      if (offer.kind === 'percent') discount = Math.min(price, Math.round(price * v / 100));
      else if (offer.kind === 'flat') discount = Math.min(price, v);
      else free = Math.round(v);
    } else {
      discount = Math.min(Math.max(parseFloat(($('[name=discount]') || {}).value || '0') || 0, 0), price + admission);
    }
    if (box) box.hidden = !!offer;
    row('reason', !offer && discount > 0);
    const note = $('[data-offer-note]');
    if (note) note.textContent = offer ? (free ? window.tr('# days are added to the plan for free.', free) : window.tr('# off the plan price.', inr(discount))) : '';
    const limit = parseInt(($('[name=discount]') || { dataset: {} }).dataset.limit || '100', 10);
    const over = !offer && discount > Math.floor((price + admission) * limit / 100);
    const dIn = $('[name=discount]');
    if (dIn) dIn.classList.toggle('is-invalid', over);

    const bill = Math.max(0, price + admission - discount);
    const total = bill + prevDue;
    if (amountInput) {
      amountInput.max = String(total);
      if (!amountTouched) amountInput.value = String(total);
    }
    const paying = Math.min(parseFloat(amountInput ? amountInput.value : '0') || 0, total);
    const balance = Math.max(0, total - paying);

    const start = ($('[name=start_date]') || {}).value || '';
    out('end', fmtDate(endDate(start, parseInt(plan.dataset.value, 10), plan.dataset.unit, free)));
    out('plan-name', plan.dataset.name);
    out('price', inr(price));
    out('admission-fee', inr(admissionFee));
    out('admission', inr(admission));
    out('discount', '− ' + inr(discount));
    out('free', '+' + window.tr('# days', free));
    out('total', inr(total));
    out('paying', inr(paying));
    out('balance', inr(balance));
    row('admission', admission > 0);
    row('discount', discount > 0);
    row('free', free > 0);
    row('balance', balance > 0);

    // UPI code with the exact amount
    const method = ($('[name=method]:checked') || {}).value;
    const upiBox = document.querySelector('[data-upi-box]');
    const qrEl = document.querySelector('[data-upi-qr]');
    const showQr = method === 'upi' && paying > 0;
    if (upiBox) upiBox.hidden = !showQr;
    if (showQr && qrEl && form.dataset.upi) {
      const params = new URLSearchParams({ pa: form.dataset.upi, pn: form.dataset.payee, am: paying.toFixed(2), cu: 'INR', tn: (form.dataset.note || 'Gym fee').slice(0, 50) });
      window.renderQr && window.renderQr(qrEl, 'upi://pay?' + params.toString().replace(/\+/g, '%20'));
    }
  }

  form.addEventListener('change', (e) => {
    if (e.target.name === 'plan_id' || e.target.name === 'offer_id') amountTouched = !!(amountInput && amountInput.dataset.fixed);
    update();
  });
  form.addEventListener('input', (e) => { if (e.target !== amountInput) update(); });
  update();
})();
