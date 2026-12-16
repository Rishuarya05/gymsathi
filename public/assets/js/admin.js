/* Platform admin: suggest the amount from the plan price and months. */
  // Suggest amount = monthly price × months
  (function () {
    const sel = document.getElementById('saas_plan_id');
    const amt = document.getElementById('amount');
    let touched = false;
    amt.addEventListener('input', () => { touched = true; });
    const upd = () => {
      if (touched) return;
      const price = parseFloat(sel.selectedOptions[0].dataset.price || '0');
      const months = parseInt((document.querySelector('[name=months]:checked') || {}).value || '1', 10);
      amt.value = Math.round(price * months);
    };
    document.addEventListener('change', (e) => { if (e.target === sel || e.target.name === 'months') upd(); });
  })();
