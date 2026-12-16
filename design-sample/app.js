/* GymSathi design sample. Everything here is made-up data; nothing talks to a server. */
{
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const root = document.documentElement;
const calm = matchMedia('(prefers-reduced-motion:reduce)').matches;
const rs = (n) => '₹' + Math.round(n).toLocaleString('en-IN');

/* ---------- icons ---------- */
const horn = '<path d="M11 4.7 6.4 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h3.4l4.6 3.3z"/>';
Object.assign(ICONS, {
  wifi: '<path d="M12 20h.01"/><path d="M2 8.82a15 15 0 0 1 20 0"/><path d="M5 12.859a10 10 0 0 1 14 0"/><path d="M8.5 16.429a5 5 0 0 1 7 0"/>',
  volume: horn + '<path d="M16 9a5 5 0 0 1 0 6"/><path d="M19.364 18.364a9 9 0 0 0 0-12.728"/>',
  mute: horn + '<path d="m22 9-6 6"/><path d="m16 9 6 6"/>',
  sun: '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>',
  moon: '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9"/>',
  house: '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-6a2 2 0 0 1 2.582 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
  percent: '<path d="M19 5 5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
});
const ic = (n) => `<svg class="i" viewBox="0 0 24 24" aria-hidden="true">${ICONS[n] || ''}</svg>`;
$$('svg[data-i]').forEach((s) => { s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); s.innerHTML = ICONS[s.dataset.i] || ''; });
$$('svg[data-logo]').forEach((s) => {
  s.setAttribute('viewBox', '0 0 32 32'); s.setAttribute('aria-hidden', 'true');
  s.innerHTML = '<rect width="32" height="32" rx="9" fill="var(--ink)"/><g fill="none" stroke="var(--bg)" stroke-width="2.6"><circle cx="12.5" cy="16" r="5.6"/>'
    + '<path d="M17.6 21.3A5.6 5.6 0 0 1 14.6 18.8" stroke="var(--ink)" stroke-width="4.8"/><circle cx="19.5" cy="16" r="5.6"/>'
    + '<path d="M14.4 10.7A5.6 5.6 0 0 1 17.4 13.2" stroke="var(--ink)" stroke-width="4.8"/><path d="M14.4 10.7A5.6 5.6 0 0 1 17.4 13.2"/></g>';
});

/* ---------- small message at the bottom ---------- */
let tipT;
const tip = (t) => {
  const e = $('#tip'); e.textContent = t; e.classList.add('on');
  clearTimeout(tipT); tipT = setTimeout(() => e.classList.remove('on'), 2800);
};

/* ---------- rolling numbers ---------- */
const odo = (el, text) => {
  const old = el.dataset.v || ''; const len = text.length; el.dataset.v = text;
  const was = (i) => { const c = old[old.length - len + i]; return /\d/.test(c || '') ? c : 0; };
  el.innerHTML = `<span class="vh">${text}</span><span aria-hidden="true">` + [...text].map((c, i) => (/\d/.test(c)
    ? `<span class="od"><span style="--n:${was(i)}" data-n="${c}">${[...'0123456789'].map((d) => `<i>${d}</i>`).join('')}</span></span>` : c)).join('') + '</span>';
  void el.offsetWidth;
  requestAnimationFrame(() => $$('[data-n]', el).forEach((s) => s.style.setProperty('--n', s.dataset.n)));
};

/* ---------- white or dark, spreading out from the button ---------- */
const isDark = () => root.dataset.theme === 'dark';
const paintTheme = () => $$('[data-theme-btn]').forEach((b) => { b.innerHTML = ic(isDark() ? 'sun' : 'moon'); });
$$('[data-theme-btn]').forEach((b) => b.addEventListener('click', () => {
  const set = () => {
    root.dataset.theme = isDark() ? 'light' : 'dark';
    try { localStorage.setItem('gs-theme', root.dataset.theme); } catch { /* private window */ }
    paintTheme();
  };
  if (!document.startViewTransition || calm) { set(); return; }
  const r = b.getBoundingClientRect(); const x = r.x + r.width / 2; const y = r.y + r.height / 2;
  const R = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
  root.classList.add('theming');
  const t = document.startViewTransition(set);
  t.ready.then(() => root.animate({ clipPath: [`circle(0 at ${x}px ${y}px)`, `circle(${R}px at ${x}px ${y}px)`] },
    { duration: 650, easing: 'cubic-bezier(.2,.8,.2,1)', pseudoElement: '::view-transition-new(root)' })).catch(() => {});
  t.finished.finally(() => root.classList.remove('theming'));
}));
paintTheme();

/* ---------- voice ---------- */
let voice = true;
try { speechSynthesis.getVoices(); } catch { /* no voice on this device */ }
const speak = (hi, en, amt, force) => {
  const bars = $('#bars'); bars.classList.add('go'); setTimeout(() => bars.classList.remove('go'), 3200);
  if ((!voice && !force) || !('speechSynthesis' in window)) return;
  try {
    speechSynthesis.cancel();
    const v = speechSynthesis.getVoices().find((s) => /^hi/i.test(s.lang));
    const u = new SpeechSynthesisUtterance(v ? `${hi} से ${amt} रुपये मिले` : `${amt} rupees received from ${en}`);
    if (v) u.voice = v;
    u.lang = v ? v.lang : 'en-IN';
    speechSynthesis.speak(u);
  } catch { /* stay silent */ }
};
$$('[data-hear]').forEach((b) => b.addEventListener('click', () => { speak('राहुल', 'Rahul', 2100, true); tip('"Rahul se ₹2,100 mile"'); }));
const paintMute = () => { const m = $('#mute'); m.innerHTML = ic(voice ? 'volume' : 'mute'); m.setAttribute('aria-pressed', voice); };
$('#mute').addEventListener('click', () => { voice = !voice; paintMute(); tip(voice ? 'Voice is on' : 'Voice is off'); });
paintMute();

/* ---------- home: the four-step film ---------- */
const scr = $$('.scr'); const own = $$('.own'); const st = $$('#steps button');
let at = -1; let filmT;
const film = (n) => {
  scr.forEach((s, i) => { s.classList.toggle('was', i === at && i !== n); s.classList.toggle('on', i === n); });
  own.forEach((s, i) => s.classList.toggle('on', i === n));
  st.forEach((b) => b.setAttribute('aria-pressed', 'false'));
  void st[n].offsetWidth; st[n].setAttribute('aria-pressed', 'true');
  $('#cap').textContent = $('span', st[n]).textContent; at = n;
  clearTimeout(filmT);
  if (!calm) filmT = setTimeout(step, 5200);
};
const step = () => {
  if (document.hidden || !$('#v-home').classList.contains('on')) { filmT = setTimeout(step, 1500); return; }
  film((at + 1) % 4);
};
st.forEach((b, i) => b.addEventListener('click', () => film(i)));
film(0);
$$('[data-slide]').forEach((b) => b.addEventListener('click', () => $('#track').scrollBy({ left: 382 * b.dataset.slide, behavior: calm ? 'auto' : 'smooth' })));
const dayO = new IntersectionObserver((es) => es.forEach((e) => e.isIntersecting && e.target.classList.add('seen')), { threshold: .3 });
dayO.observe($('#day'));

/* ---------- sample people ---------- */
const P = {
  rohit: { n: 'Rohit Raj', hi: 'रोहित', img: 'rohit', plan: 'Monthly', end: '2 Jan', days: 20, p: 65, due: 400, by: 16, since: 'July 2026', v: [1, 2, 3, 5, 7, 8, 9, 10, 12, 13], pay: [['3 Dec', 400, 'Cash', 108], ['3 Nov', 800, 'UPI', 97], ['3 Oct', 800, 'UPI', 81], ['3 Jul', 2100, 'Cash', 46]] },
  ankita: { n: 'Ankita Bharti', hi: 'अंकिता', img: 'ankita', plan: 'Monthly', end: '15 Dec', days: 2, p: 6, due: 0, since: 'September 2026', v: [1, 2, 4, 6, 7, 8, 11, 13], pay: [['16 Nov', 800, 'UPI', 101], ['16 Oct', 800, 'UPI', 86], ['16 Sep', 1300, 'Cash', 71]] },
  pankaj: { n: 'Pankaj Tiwari', hi: 'पंकज', plan: 'Quarterly', end: '16 Dec', days: 3, p: 4, due: 0, since: 'September 2026', v: [2, 5, 9], pay: [['17 Sep', 2100, 'Cash', 72]] },
  shruti: { n: 'Shruti Jha', hi: 'श्रुति', img: 'shruti', plan: 'Monthly', end: '18 Dec', days: 5, p: 16, due: 0, since: 'October 2026', v: [1, 3, 4, 5, 8, 10, 11, 12, 13], pay: [['19 Nov', 800, 'UPI', 103], ['19 Oct', 1300, 'Cash', 88]] },
  vikash: { n: 'Vikash Yadav', hi: 'विकास', img: 'vikash', plan: 'Half-yearly', end: '20 Dec', days: 7, p: 5, due: 1300, by: 18, since: 'June 2026', v: [1, 2, 3, 4, 7, 8, 9, 10, 11, 13], pay: [['21 Jun', 2600, 'UPI', 41]] },
  karan: { n: 'Karan Malhotra', hi: 'करण', img: 'karan', plan: 'Half-yearly', end: '21 May 2027', days: 159, p: 88, due: 780, by: 19, since: 'November 2026', v: [1, 4, 6, 9, 12, 13], pay: [['22 Nov', 3120, 'UPI', 104]] },
};
const ini = (n) => n.split(' ').map((w) => w[0]).join('').slice(0, 2);
const av = (m) => (m.img ? `<img class="av" src="img/${m.img}-s.jpg" alt="">` : `<span class="av" aria-hidden="true">${ini(m.n)}</span>`);
$('#names').innerHTML = Object.values(P).map((m) => `<option value="${m.n}">`).join('');
$('#find').addEventListener('change', (e) => {
  const want = e.target.value.trim().toLowerCase(); if (!want) return;
  const k = Object.keys(P).find((id) => P[id].n.toLowerCase().includes(want));
  if (k) { e.target.value = ''; go('member', null, k); } else tip('Not in this sample. Try Rohit or Ankita.');
});

/* ---------- today ---------- */
const sum = { cash: 3700, upi: 4200, n: 6 }; let rec = 124; let inside = 18;
const paintSum = () => {
  odo($('#total'), rs(sum.cash + sum.upi));
  $('#cash').textContent = rs(sum.cash); $('#upi').textContent = rs(sum.upi); $('#cnt').textContent = sum.n;
};
const slip = (name, plan, amt, how) => {
  const s = document.createElement('div'); s.className = 'slip';
  s.innerHTML = `<div><b>Iron Paradise Fitness</b><p class="num">${rs(amt)}</p><dl><dt>From</dt><dd>${name}</dd><dt>For</dt><dd>${plan}</dd><dt>Paid by</dt><dd>${how}</dd><dt>Receipt</dt><dd>${rec}</dd></dl><span class="stamp">PAID</span></div>`;
  rec += 1; $('#slips').replaceChildren(s);
  setTimeout(() => s.classList.add('bye'), 3300); setTimeout(() => s.remove(), 4000);
};
const pay = (name, hi, plan, amt, how) => {
  sum[how === 'Cash' ? 'cash' : 'upi'] += amt; sum.n += 1;
  slip(name, plan, amt, how); speak(hi, name.split(' ')[0], amt); setTimeout(paintSum, calm ? 0 : 1100);
};
const queue = [['Sneha Singh', 'स्नेहा', 'Quarterly', 2100, 'UPI'], ['Aditya Ranjan', 'आदित्य', 'Monthly', 800, 'Cash'], ['Satyam Pandey', 'सत्यम', 'Half-yearly', 3900, 'UPI']];
let q = 0;
$('#take').addEventListener('click', (e) => {
  const b = e.currentTarget; b.disabled = true; setTimeout(() => { b.disabled = false; }, 1700);
  pay(...queue[q % 3]); q += 1;
});

$('#yes').innerHTML = [
  ['RK', 'Rahul Kumar wants to join', 'Quarterly, ₹2,100. Form came from WhatsApp.', 'Accept', 'Rahul is now a member'],
  ['PS', 'Priya Singh asks to pause for 7 days', 'Her plan will end 7 days later.', 'Allow', 'Priya’s plan now ends 7 days later'],
  ['₹', 'Yesterday’s cash was ₹200 short', 'Amit counted ₹3,500. It should be ₹3,700.', 'Seen', 'Noted. It stays in your cash record.'],
].map((y) => `<li><div><div class="it"><span class="av" aria-hidden="true">${y[0]}</span><div class="g"><p class="b">${y[1]}</p><p class="sm mut">${y[2]}</p></div><button type="button" class="btn s" data-ok="${y[4]}">${y[3]}</button></div></div></li>`).join('');
$('#yes').addEventListener('click', (e) => {
  const b = e.target.closest('[data-ok]'); if (!b) return;
  const li = b.closest('li'); tip(b.dataset.ok); li.classList.add('gone'); b.disabled = true;
  setTimeout(() => { li.remove(); if (!$('#yes li')) $('#yes').innerHTML = '<li><div><p class="it">All done. Nothing is waiting for you.</p></div></li>'; }, 460);
});

$('#ending').innerHTML = ['ankita', 'pankaj', 'shruti', 'vikash'].map((k) => {
  const m = P[k];
  return `<li><div><div class="it"><button type="button" class="open" data-who="${k}">${av(m)}<span class="g"><span class="b">${m.n}</span> <span class="sm mut">${m.days} days left</span><span class="left ${m.days < 4 ? 'low' : ''}"><s style="--p:${m.p}"></s></span></span></button><button type="button" class="btn s soft" data-remind>Remind</button></div></div></li>`;
}).join('');
$('#ending').addEventListener('click', (e) => {
  const r = e.target.closest('[data-remind]'); if (!r) return;
  r.innerHTML = ic('check') + ' Sent'; r.disabled = true; tip('Marked as sent, so nobody sends it twice');
});
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-who]'); if (b) go('member', $('.av', b) || b, b.dataset.who);
  const t = e.target.closest('[data-tip]'); if (t) tip(t.dataset.tip);
});

const faceH = (f) => (P[f] ? `<button type="button" data-who="${f}" aria-label="${P[f].n}">${av(P[f])}</button>` : `<span class="av">${f}</span>`);
$('#faces').innerHTML = ['ankita', 'karan', 'shruti', 'vikash', 'NK', 'DR', 'SP', 'AJ', 'RM'].map(faceH).join('');
const extra = ['MK', 'TA', 'BS', 'VP', 'GS', 'LR']; let x = 0;
if (!calm) {
  setInterval(() => {
    if (document.hidden || $('#p-today').hidden || !$('#v-app').classList.contains('on')) return;
    const f = $('#faces');
    if (x % 3 === 2) { f.lastElementChild.remove(); inside -= 1; } else { f.insertAdjacentHTML('beforeend', faceH(extra[x % 6])); inside += 1; if (f.children.length > 10) f.children[4].remove(); }
    x += 1; if (inside > 24) inside = 18;
    odo($('#now'), String(inside));
  }, 4200);
}
$('#hours').innerHTML = [52, 78, 70, 44, 28, 18, 14, 12, 16, 24, 40, 66, 88, 100, 0, 0].map((h, i) => `<s class="${i === 13 ? 'n' : ''}" style="--h:${Math.max(h, 3)}"></s>`).join('');
$('#months').innerHTML = [['Jul', 30900], ['Aug', 14900], ['Sep', 22000], ['Oct', 28100], ['Nov', 21700], ['Dec', 24400]]
  .map(([m, v], i) => `<div><span><span class="full">${rs(v)}</span><span class="short">₹${(v / 1000).toFixed(1)}k</span></span><s style="--h:${(v / 30900) * 76};animation-delay:${i * 70}ms"></s>${m}</div>`).join('');

/* ---------- member ---------- */
const PRICE = { Monthly: [800, 30], Quarterly: [2100, 90], 'Half-yearly': [3900, 182], Yearly: [7000, 365] };
let who = 'rohit';
const dstr = (d) => { const t = new Date(2026, 11, d); return t.getDate() + ' ' + t.toLocaleString('en', { month: 'short' }); };
const paintMember = () => {
  const m = P[who]; const f = m.n.split(' ')[0];
  const dues = m.due ? `<p class="gap">Has till <b id="by">${dstr(m.by)}</b> to pay. Need to give more time?</p>
     <div class="dates">${[3, 7, 15].map((d) => `<button type="button" class="chip" data-add="${d}" aria-pressed="false">${d} more days</button>`).join('')}<label class="chip other">${ic('calendar-days')} Other date<input type="date" id="pick" aria-label="Other date" min="2026-12-13" max="2027-03-31"></label></div>
     <div class="msg"><span class="sm mut">What ${f} will get</span><p class="bub">Hi ${f}, ₹${m.due.toLocaleString('en-IN')} is due at Iron Paradise Fitness by <b id="by2">${dstr(m.by)}</b>.</p></div>
     <p class="said sm">${ic('bell-ring')}<span>The next reminder will go on <b id="rem">${dstr(m.by)}</b>. Only you and your manager can change this date.</span></p>`
    : `<p class="mut gap">${f} has paid everything.</p>`;
  $('#mbody').innerHTML = `<section class="mh">${m.img ? `<img src="img/${m.img}.jpg" alt="${m.n}">` : `<div class="num ini">${ini(m.n)}</div>`}
   <div class="r"><p class="mut">${m.plan} plan. Member since ${m.since}</p><h1>${m.n}</h1>
    <div class="days"><b>${m.days} days left</b><span class="mut">ends ${m.end}</span></div><div class="left ${m.days < 4 ? 'low' : ''}"><s style="--p:${m.p}"></s></div>
    <div class="acts"><button type="button" class="btn lime" id="rn">Renew plan</button><button type="button" class="round" aria-label="WhatsApp" data-tip="Opens WhatsApp with ${f}’s chat">${ic('message-circle')}</button><button type="button" class="round" aria-label="Call" data-tip="Calls ${f}">${ic('phone')}</button><button type="button" class="round" aria-label="Edit" data-tip="Opens ${f}’s details to edit">${ic('pencil')}</button></div></div></section>
   <div class="grid"><section class="box"><h2>${m.due ? `Owes <span class="hot">${rs(m.due)}</span>` : 'Nothing to pay'}</h2>${dues}</section>
    <section class="box"><h2>${m.v.length} visits in December</h2><p class="sm mut">Marked from ${f}’s phone on the gym Wi-Fi</p><div class="cal">${['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'].map((d) => `<span class="h">${d}</span>`).join('')}<span></span>${Array.from({ length: 31 }, (_, i) => i + 1).map((d) => `<span class="${m.v.includes(d) ? 'v' : ''} ${d === 13 ? 't' : ''}" style="animation-delay:${d * 28}ms">${d}</span>`).join('')}</div></section>
    <section class="box wide"><h2>Payments</h2><ul class="list">${m.pay.map((p) => `<li><div><div class="it">${ic(p[2] === 'Cash' ? 'banknote' : 'smartphone')}<div class="g"><p class="b">${rs(p[1])}</p><p class="sm mut">${p[0]}, ${p[2]}</p></div><button type="button" class="btn s soft" data-tip="Opens receipt ${p[3]}">Receipt ${p[3]}</button></div></div></li>`).join('')}</ul></section></div>`;
  const base = m.by;
  const move = (d, btn) => {
    m.by = d; $$('[data-add]').forEach((c) => c.setAttribute('aria-pressed', c === btn));
    ['#by', '#by2', '#rem'].forEach((s) => { const e = $(s); e.textContent = dstr(d); e.classList.remove('bump'); void e.offsetWidth; e.classList.add('bump'); });
    tip(`${f} now has till ${dstr(d)}`);
  };
  $$('[data-add]').forEach((b) => b.addEventListener('click', () => move(base + Number(b.dataset.add), b)));
  $('#pick')?.addEventListener('click', (e) => { try { e.target.showPicker(); } catch { /* the browser opens it itself */ } });
  $('#pick')?.addEventListener('change', (e) => {
    if (!e.target.value) return;
    const [y, mo, d] = e.target.value.split('-').map(Number);
    const n = Math.round((new Date(y, mo - 1, d) - new Date(2026, 11, 1)) / 864e5) + 1;
    if (n < 13) tip('Pick today or a later date'); else move(n, null);
  });
  $('#rn').addEventListener('click', openRenew);
};

const dlg = $('#renew');
const openRenew = () => {
  const m = P[who];
  const opt = (g, v, l, on, more = '') => `<label><input type="radio" name="${g}" value="${v}" ${on ? 'checked' : ''}><span>${l}</span>${more}</label>`;
  dlg.innerHTML = `<form method="dialog"><div class="dh"><h2 id="rt">Renew ${m.n.split(' ')[0]}</h2><button class="round" value="x" aria-label="Close">${ic('x')}</button></div>
   <fieldset><legend>Plan</legend><div class="opts">${Object.entries(PRICE).map(([k, v]) => opt('plan', k, k, k === m.plan, `<span>${rs(v[0])}</span>`)).join('')}</div></fieldset>
   <fieldset><legend>Offer</legend><div class="seg">${[['0', 'No offer'], ['p10', '10% off'], ['r200', '₹200 off'], ['d7', '7 free days']].map((o, i) => opt('offer', o[0], o[1], !i)).join('')}</div><p class="sm mut gap">You make the offers. Staff can only use the ones you allow.</p></fieldset>
   <fieldset><legend>Paid by</legend><div class="seg">${opt('how', 'Cash', 'Cash', true)}${opt('how', 'UPI', 'UPI')}</div></fieldset>
   <div class="sum"><div><p class="num" id="amt"></p><p class="mut" id="add"></p></div><button type="button" class="btn" id="done">Take payment</button></div></form>`;
  const form = $('form', dlg);
  const calc = () => {
    const d = new FormData(form); const [p, days] = PRICE[d.get('plan')]; const o = d.get('offer');
    return { a: o === 'p10' ? p * .9 : o === 'r200' ? p - 200 : p, x: days + (o === 'd7' ? 7 : 0), plan: d.get('plan'), how: d.get('how') };
  };
  const show = () => { const c = calc(); odo($('#amt'), rs(c.a)); $('#add').textContent = `adds ${c.x} days`; };
  form.addEventListener('change', show); show();
  $('#done').addEventListener('click', () => {
    const c = calc(); dlg.close();
    m.days += c.x; m.plan = c.plan; m.p = 100;
    const e = new Date(2026, 11, 13 + m.days);
    m.end = `${e.getDate()} ${e.toLocaleString('en', { month: 'short' })} ${e.getFullYear()}`;
    m.pay.unshift(['13 Dec', c.a, c.how, rec]);
    pay(m.n, m.hi, c.plan, c.a, c.how); setTimeout(paintMember, calm ? 0 : 1200);
  });
  dlg.showModal();
};
dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });

/* ---------- moving between screens ---------- */
const VIEWS = ['home', 'today', 'member'];
const show = (v) => {
  $('#v-home').classList.toggle('on', v === 'home'); $('#v-app').classList.toggle('on', v !== 'home');
  $('#p-today').hidden = v !== 'today'; $('#p-member').hidden = v !== 'member';
  $$('.strip [data-go]').forEach((b) => (b.dataset.go === v ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current')));
  $$('[data-tab]').forEach((b) => b.classList.toggle('on', b.dataset.tab === v));
  if (v === 'member') paintMember();
  if (v === 'today') { $('#total').dataset.v = ''; paintSum(); odo($('#now'), String(inside)); }
  scrollTo(0, 0);
};
function go(v, from, k) {
  if (k) who = k;
  const done = () => { show(v); try { history.replaceState(null, '', '#' + v); } catch { /* opened as a file */ } };
  if (!document.startViewTransition || calm) { done(); return; }
  const img = from && from.matches('img') ? from : null;
  if (img) img.style.viewTransitionName = 'face';
  document.startViewTransition(() => { if (img) img.style.viewTransitionName = ''; done(); });
}
$$('[data-go]').forEach((b) => b.addEventListener('click', () => go(b.dataset.go)));
$$('[data-tab]').forEach((b) => b.addEventListener('click', () => (VIEWS.includes(b.dataset.tab) ? go(b.dataset.tab) : tip(b.dataset.tab + ' is not part of this sample yet'))));
const first = location.hash.slice(1);
show(VIEWS.includes(first) ? first : 'home');
addEventListener('hashchange', () => { const n = location.hash.slice(1); if (VIEWS.includes(n)) show(n); });
}
