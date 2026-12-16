/* Posters drawn in the browser: nothing is uploaded, and they are ready to share at once. */
(function () {
  'use strict';
  const box = document.querySelector('[data-posters]');
  if (!box) return;
  const D = JSON.parse(box.dataset.posters);
  const canvas = box.querySelector('canvas');
  const ctx = canvas.getContext('2d');
  const $ = (s) => box.querySelector(s);
  const val = (n) => (box.querySelector(`[name="${n}"]:checked`) || {}).value;
  const title = $('#pp-title'), text = $('#pp-text');
  let logo = null, qr = null, touched = false;
  if (D.logo) { const i = new Image(); i.onload = () => { logo = i; draw(); }; i.src = D.logo; }

  const words = () => {
    const k = val('kind');
    if (k === 'join') return ['Start today', 'Fill the joining form on your phone in 2 minutes. Scan the code.'];
    if (k === 'offer') {
      const o = D.offers[+$('#pp-offer').value];
      return o ? [o.what, o.name + (o.till ? '. ' + o.till + '.' : '')] : ['Special offer', 'Ask at the desk for details.'];
    }
    if (k === 'birthday') {
      const b = D.birthdays[+$('#pp-bday').value];
      return ['Happy Birthday' + (b ? ' ' + b.name.split(' ')[0] : ''), 'Wishing you a strong and healthy year ahead. From all of us at ' + D.gym + '.'];
    }
    if (k === 'festival') return [$('#pp-fest').value, 'Warm wishes to you and your family from ' + D.gym + '.'];
    return ['Gym closed', 'The gym stays closed on the day. Your plan gets the day back.'];
  };
  const fill = () => { if (touched) return; const [a, b] = words(); title.value = a; text.value = b; };
  const wrap = (s, max, font) => {
    ctx.font = font;
    const out = []; let line = '';
    s.split(/\s+/).forEach((w) => { const t = line ? line + ' ' + w : w; if (ctx.measureText(t).width > max && line) { out.push(line); line = w; } else line = t; });
    if (line) out.push(line);
    return out;
  };

  function draw() {
    const tall = val('size') === 'tall';
    canvas.width = 1080; canvas.height = tall ? 1920 : 1080;
    const W = canvas.width, H = canvas.height, c = val('color'), k = val('kind');
    ctx.fillStyle = c; ctx.fillRect(0, 0, W, H);
    // soft shapes
    ctx.globalAlpha = 0.12; ctx.fillStyle = '#fff';
    ctx.beginPath(); ctx.arc(W * 0.92, H * 0.08, W * 0.42, 0, 7); ctx.fill();
    ctx.beginPath(); ctx.arc(W * 0.05, H * 0.95, W * 0.32, 0, 7); ctx.fill();
    ctx.globalAlpha = 1;
    const pad = 84;
    let y = pad;
    if (logo) { ctx.save(); ctx.beginPath(); ctx.arc(pad + 44, y + 44, 44, 0, 7); ctx.clip(); ctx.drawImage(logo, pad, y, 88, 88); ctx.restore(); }
    ctx.fillStyle = '#fff'; ctx.font = '600 40px Geist, system-ui, sans-serif'; ctx.textBaseline = 'middle';
    ctx.fillText(D.gym, logo ? pad + 112 : pad, y + 44);
    ctx.textBaseline = 'alphabetic';
    // big line
    y = tall ? H * 0.36 : H * 0.36;
    const big = wrap(title.value || ' ', W - pad * 2, '700 120px Geist, system-ui, sans-serif');
    big.slice(0, 3).forEach((l, i) => ctx.fillText(l, pad, y + i * 128));
    y += Math.min(3, big.length) * 128 + 10;
    ctx.globalAlpha = 0.9;
    wrap(text.value, W - pad * 2 - (k === 'join' ? 0 : 0), '400 44px Geist, system-ui, sans-serif').slice(0, 4).forEach((l, i) => ctx.fillText(l, pad, y + 20 + i * 60));
    ctx.globalAlpha = 1;
    // footer: phone and place, and the joining code
    const foot = H - pad;
    if (k === 'join' && qr) {
      const s = tall ? 380 : 260;
      ctx.fillStyle = '#fff'; ctx.fillRect(W - pad - s - 20, foot - s - 20, s + 40, s + 40);
      ctx.drawImage(qr, W - pad - s, foot - s, s, s);
    }
    ctx.fillStyle = '#fff';
    ctx.font = '600 42px Geist, system-ui, sans-serif'; ctx.fillText('Call ' + D.phone, pad, foot - 54);
    ctx.globalAlpha = 0.85; ctx.font = '400 34px Geist, system-ui, sans-serif'; ctx.fillText(D.place.slice(0, 44), pad, foot); ctx.globalAlpha = 1;
  }

  // the joining QR, drawn once as a picture
  if (window.qrcode) {
    window.qrcode.stringToBytes = window.qrcode.stringToBytesFuncs['UTF-8'];
    const q = window.qrcode(0, 'M'); q.addData(D.join); q.make();
    const img = new Image(); img.onload = () => { qr = img; draw(); };
    img.src = q.createDataURL(10, 0);
  }

  const show = () => {
    const k = val('kind');
    box.querySelectorAll('[data-for]').forEach((n) => { n.hidden = n.dataset.for !== k; });
    if (k === 'offer' && !D.offers.length) $('#pp-offer').value = '-1';
    if (k === 'birthday' && !D.birthdays.length) $('#pp-bday').value = '-1';
  };
  box.addEventListener('change', (e) => {
    if (e.target.name === 'kind' || e.target.tagName === 'SELECT') { touched = false; show(); fill(); }
    draw();
  });
  [title, text].forEach((i) => i.addEventListener('input', () => { touched = true; draw(); }));
  const blob = () => new Promise((r) => canvas.toBlob(r, 'image/png'));
  const name = () => D.gym.replace(/\W+/g, '-').toLowerCase() + '-' + val('kind') + '.png';
  $('[data-poster-save]').addEventListener('click', async () => {
    const a = document.createElement('a'); a.href = URL.createObjectURL(await blob()); a.download = name(); a.click();
  });
  $('[data-poster-share]').addEventListener('click', async () => {
    const file = new File([await blob()], name(), { type: 'image/png' });
    if (navigator.canShare && navigator.canShare({ files: [file] })) {
      try { await navigator.share({ files: [file], title: D.gym }); } catch { /* closed */ }
    } else { $('[data-poster-save]').click(); window.toast && window.toast('Downloaded. Share it from your photos.', 'info'); }
  });
  show(); fill();
  (document.fonts ? document.fonts.ready : Promise.resolve()).then(draw);
})();
