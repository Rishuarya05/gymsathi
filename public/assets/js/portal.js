/* A member's own page: the exact amount to pay, and the receipt the moment the money arrives. */
(function () {
  'use strict';
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const page = $('[data-portal]');
  if (!page) return;
  const base = page.dataset.portal;
  const token = ($('meta[name="csrf-token"]') || {}).content || '';

  // Ask for the exact amount: it may be ₹1 less, so the gym's bank message can tell two payments apart
  const quote = async (box) => {
    const kind = box.dataset.pay;
    const plan = kind === 'renew' ? $('input[name="plan_id"]:checked', box) : null;
    if (plan) { // show the plan's own amount at once, while asking
      $$('[data-pay-amount]', box).forEach((n) => { n.textContent = plan.dataset.amount; });
    }
    try {
      const body = new URLSearchParams({ _token: token, kind, plan_id: plan ? plan.value : '' });
      const r = await (await fetch(base + '/amount', { method: 'POST', body, keepalive: true, headers: { Accept: 'application/json' } })).json();
      if (!r.ok) return;
      $$('[data-pay-amount]', box).forEach((n) => { n.textContent = r.amount; });
      $$('[data-upi-pay]', box).forEach((a) => { a.href = r.upi; });
      const qr = $('[data-pay-qr]', box);
      if (qr && window.renderQr) window.renderQr(qr, r.upi);
    } catch { /* offline: the amount already shown still works */ }
  };
  $$('[data-pay]').forEach((box) => {
    // the gym remembers one amount per member, so only the box they are looking at counts
    const fold = box.closest('details');
    if (fold && !fold.open) fold.addEventListener('toggle', () => fold.open && quote(box));
    else quote(box);
    $$('input[name="plan_id"]', box).forEach((i) => i.addEventListener('change', () => quote(box)));
  });

  // Back from the UPI app: watch for the payment for a while, and make "I have paid" the next step
  let watching = false;
  const watch = () => {
    if (watching) return;
    watching = true;
    let left = 60;
    const ask = async () => {
      try {
        const d = await (await fetch(base + '/status', { headers: { Accept: 'application/json' } })).json();
        if (d.last > Number(page.dataset.last || 0)) { window.location.reload(); return; }
      } catch { /* try again */ }
      if (--left > 0) setTimeout(ask, 5000);
    };
    setTimeout(ask, 4000);
  };
  $$('[data-upi-pay]').forEach((a) => a.addEventListener('click', () => {
    const box = a.closest('[data-pay]');
    if (box && $$('[data-pay]').length > 1) quote(box); // they opened two: this is the one being paid
    const paid = box && $('[data-paid-form]', box);
    if (paid) {
      paid.classList.add('is-next');
      const b = $('button', paid);
      if (b) { b.classList.remove('btn-secondary'); b.classList.add('btn-primary'); }
    }
    watch();
  }));
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible' && $('.paid-form.is-next')) watch(); });
})();
