/* The landing page: a real 3D barbell that loads itself as you scroll, and the sections around it.
   No scroll hijacking: the page scrolls normally, and the pictures follow the scroll position.
   One rule keeps it from feeling stuck: at every point of the page, scrolling a little moves something.
   Each part starts moving before the one before it has finished, and nothing jumps in by itself.
   Without WebGL, with "less motion" or with data saver on, a still picture of the page is shown instead. */

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
const root = document.documentElement;
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const phoneMq = matchMedia('(max-width: 900px)');
const small = phoneMq.matches;
const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
const lerp = (a, b, t) => a + (b - a) * t;
const span = (p, a, b) => clamp((p - a) / (b - a)); // where p is between a and b, as 0..1
const smooth = (t) => t * t * (3 - 2 * t);
const glideIn = (t) => 1 - (1 - t) * (1 - t);        // arrives softly, without standing still at the end
const put = (el, k, v) => { const c = el.__v || (el.__v = {}); if (c[k] !== v) { c[k] = v; el.style.setProperty(k, v); } }; // writes only what changed

/* ───────────── Scroll: every [data-scrub] section knows where it is, counted in screens ─────────────
   v = 0 when the section reaches the top and holds still, v = hold when it moves on.
   Below 0 it is still coming up from the bottom, above hold it is leaving. */
const scrubs = $$('[data-scrub]').map((el) => ({ el, name: el.dataset.scrub, v: -1, to: -1, hold: 0, on: false, fn: null }));
const scrub = (name, fn) => { const s = scrubs.find((x) => x.name === name); if (s) s.fn = fn; };
let vh = innerHeight, sy = scrollY; addEventListener('scroll', () => { sy = scrollY; }, { passive: true });
let zoneEnd = 0, nightSpans = [];
const track = $('.lx-track');
const measure = () => {
  // the sideways section is exactly as long as what it has to show: one pixel down is one pixel across
  const t = scrubs.find((s) => s.name === 'tools');
  if (t && !calm) t.el.style.height = phoneMq.matches ? '' : `${innerHeight + Math.max(0, track.scrollWidth - innerWidth)}px`;
  vh = $('.lx-pin').offsetHeight || innerHeight; const y = scrollY;
  scrubs.forEach((s) => { const r = s.el.getBoundingClientRect(); s.top = r.top + y; s.h = r.height; s.hold = Math.max(0, (s.h - vh) / vh); });
  zoneEnd = $('.lx-board-sec').getBoundingClientRect().top + y; // from here on the 3D is covered, so it isn't drawn
  nightSpans = $$('.lx-board-sec, .lx-final, .lx-foot').map((n) => { const r = n.getBoundingClientRect(); return [r.top + y, r.bottom + y]; });
};
measure(); addEventListener('resize', measure); addEventListener('load', measure); new ResizeObserver(measure).observe(document.body);
const readScroll = () => { scrubs.forEach((s) => { const v = (sy - s.top) / vh; s.on = v > -1.15 && v < s.hold + 1.15; s.to = clamp(v, -1.1, s.hold + 1.1); }); };
let stage = null; const storyAt = scrubs.find((s) => s.name === 'story');

/* ───────────── Headline: letters lift weight ───────────── */
$$('[data-kinetic]').forEach((h) => {
  const letters = [];
  h.setAttribute('aria-label', h.textContent.trim().replace(/\s+/g, ' '));
  const cut = (node) => {
    Array.from(node.childNodes).forEach((n) => {
      if (n.nodeType === 3) {
        const frag = document.createDocumentFragment();
        n.nodeValue.split(/(\s+)/).forEach((w) => {
          if (!w.trim()) { frag.append(w ? ' ' : ''); return; }
          const word = document.createElement('span'); word.className = 'k-w'; word.setAttribute('aria-hidden', 'true');
          [...w].forEach((c) => { const i = document.createElement('span'); i.className = 'k-c'; i.textContent = c; i.style.setProperty('--i', letters.length); letters.push(i); word.append(i); });
          frag.append(word);
        });
        n.replaceWith(frag);
      } else if (n.nodeType === 1) cut(n);
    });
  };
  cut(h);
  h.classList.add('is-cut');
});

/* ───────────── The 3D barbell ─────────────
   x counts the plates: at x = 0 the first one is landing, at x = 1 the second, after 5 the bar is lifted.
   Below 0 we are still in the headline: the plates of the first picture come off one by one. */
const X = { lead: 0.4, total: 7.9 };
const onAt = (x, i) => glideIn(span(x, i - 0.5, i + 0.62)); // how far plate i has come, 1 = on the bar
const offAt = (x, i) => smooth(span(x, -2.75 + (4 - i) * 0.26, -1.95 + (4 - i) * 0.26)); // outermost leaves first

async function buildStage(canvas) {
  const lib = await import(canvas.dataset.lib);
  const T = await lib.three();
  const maxDpr = 1.25;
  let dpr = Math.min(maxDpr, devicePixelRatio || 1);
  const { renderer, scene, camera } = lib.makeStage(T, canvas, dpr);
  const { bar, plates, clips } = await lib.makeBar(T, small ? 44 : 72);
  const holder = new T.Group(); holder.add(bar); scene.add(holder);

  // Chalk dust: hangs in the air, and jumps when a plate lands
  const N = small ? 24 : 80; const dust = new Float32Array(N * 3); const seed = Array.from({ length: N }, () => [Math.random(), Math.random(), Math.random(), 0.3 + Math.random()]);
  const dg = new T.BufferGeometry(); dg.setAttribute('position', new T.BufferAttribute(dust, 3));
  const dc = document.createElement('canvas'); dc.width = dc.height = 32; const dx = dc.getContext('2d'); const grd = dx.createRadialGradient(16, 16, 0, 16, 16, 16); grd.addColorStop(0, 'rgba(255,255,255,1)'); grd.addColorStop(1, 'rgba(255,255,255,0)'); dx.fillStyle = grd; dx.fillRect(0, 0, 32, 32);
  const dm = new T.PointsMaterial({ size: 0.035, map: new T.CanvasTexture(dc), transparent: true, depthWrite: false, opacity: 0.5 });
  scene.add(new T.Points(dg, dm));

  let W = 0, H = 0;
  const fit = () => { W = canvas.clientWidth; H = canvas.clientHeight; renderer.setSize(W, H, false); camera.aspect = W / H; camera.updateProjectionMatrix(); };
  fit(); addEventListener('resize', fit);
  const dustTint = () => dm.color.set(root.dataset.theme === 'dark' ? 0xcfdcff : 0x7f93c4);
  dustTint(); new MutationObserver(dustTint).observe(root, { attributes: true, attributeFilter: ['data-theme'] });
  await lib.warmUp(renderer, scene, camera);

  let mx = 0, my = 0, tx = 0, ty = 0, roll = 0, kick = 0;
  addEventListener('pointermove', (e) => { if (e.pointerType === 'touch') return; tx = e.clientX / innerWidth - 0.5; ty = e.clientY / innerHeight - 0.5; }, { passive: true });
  const landed = [true, true, true, true, true];
  const t0 = performance.now();
  let slow = 0, last = t0;

  return {
    draw(now, x, v, hold) {
      const dt = Math.min(0.05, (now - last) / 1000); last = now;
      // a struggling phone gets fewer pixels instead of a slideshow
      slow = dt > 0.022 ? slow + 1 : Math.max(0, slow - 1);
      if (slow > 20 && dpr > 0.7) { dpr = Math.max(0.7, dpr * 0.8); renderer.setPixelRatio(dpr); fit(); slow = 0; }
      const t = (now - t0) / 1000;
      mx = lerp(mx, tx, 0.05); my = lerp(my, ty, 0.05); kick *= 0.9;
      const tall = W / H < 0.9;

      const intro = smooth(clamp(t / 1.7));
      const leave = smooth(span(x, -3, -0.5));      // hero → beside the text
      const pull = smooth(span(x, 4.75, 6));        // step back to see all of it
      const lift = span(x, 5.6, 7.3);               // the whole loaded bar goes up, and is held there
      const gone = Math.max(0, v - hold);           // after that it leaves with the page
      const along = clamp(x, 0, 5) - 2.5;           // the view keeps walking round the bar while plates load

      // hero: close on the loaded end; story: a little further; end: the full barbell from the front
      const A = tall ? { x: -0.12, y: -1.75, z: -3.4, ry: -2.2, rx: 0.16, rz: 0.1 } : { x: 1.34, y: -0.1, z: 3.2, ry: -2.16, rx: 0.13, rz: 0.12 };
      const B = tall ? { x: 0.15, y: 0.95, z: -3.6, ry: -2.3 + along * 0.1, rx: 0.12, rz: 0.04 } : { x: 1.5, y: 0.16 + along * 0.03, z: 1.4 + along * 0.1, ry: -2.3 + along * 0.11, rx: 0.12 - along * 0.015, rz: 0.06 };
      const C = tall ? { x: 0, y: -0.9, z: -15.5, ry: -3.14159, rx: 0.05, rz: 0 } : { x: 0, y: -0.9, z: -5.2, ry: -3.14159, rx: 0.05, rz: 0 };
      const k = {}; for (const n of Object.keys(A)) k[n] = lerp(lerp(A[n], B[n], leave), C[n], pull);
      const far = 2.36; // the near end sits here on the bar; keep it in the middle of the shot
      const keep = 1 - pull;
      holder.rotation.set(k.rx + my * 0.16, k.ry + mx * 0.3 + (1 - intro) * 1.1, k.rz);
      const dirX = Math.cos(holder.rotation.y), dirZ = -Math.sin(holder.rotation.y);
      const up = lift < 0.22 ? -0.09 * Math.sin(lift / 0.22 * Math.PI) : smooth((lift - 0.22) / 0.78) * (tall ? 2.9 : 1.75) + gone * (9 - k.z) * 0.5735; // 0.5735 = how tall the view is for each step away from the camera
      holder.position.set(k.x - dirX * far * keep + (1 - intro) * 3, k.y + Math.sin(t * 0.9) * 0.05 * (1 - leave) + up - kick * 0.05, k.z - dirZ * far * keep);
      roll += dt * 0.2 * (1 - leave * 0.6);
      bar.rotation.x = roll * (1 - pull) + (x + 3) * 0.55 * (1 - pull); // the bar turns in its sleeves as the page moves

      plates.forEach((g) => {
        const { home, i, side } = g.userData;
        const coming = x > i - 0.5, on = onAt(x, i);
        const away = coming ? 1 - on : offAt(x, i); // 1 = off the bar
        g.visible = away < 0.995;
        g.position.x = home + away * 2.8;
        g.position.y = coming ? away * away * 1.1 : 0;
        g.rotation.x = away * 2.4 * (i % 2 ? 1 : -1);
        g.rotation.z = coming ? away * 0.35 : 0;
        g.scale.setScalar(1 - smooth(span(away, 0.45, 1))); // grows out of the distance, never pops in
        if (side > 0) { const is = !coming || on > 0.97; if (is && !landed[i] && coming) kick = 1; landed[i] = is; }
      });
      const clipOn = x < 3 ? 1 - smooth(span(x, -3, -2.5)) : smooth(span(x, 4.55, 5.2));
      clips.forEach((c) => { c.visible = clipOn > 0.01; c.position.x = c.userData.home + (1 - clipOn) * 1.4; c.rotation.x = (1 - clipOn) * 6; });

      for (let i = 0; i < N; i++) {
        const s = seed[i];
        dust[i * 3] = (s[0] - 0.5) * 11 + Math.sin(t * 0.2 * s[3] + i) * 0.3 + mx * s[3] * 0.6;
        dust[i * 3 + 1] = (((s[1] + t * 0.012 * s[3] + (x + 3) * 0.05 * s[3]) % 1) - 0.5) * 7 + kick * (s[2] - 0.2) * 0.6;
        dust[i * 3 + 2] = (s[2] - 0.5) * 6 + 1;
      }
      dg.attributes.position.needsUpdate = true; dm.opacity = 0.35 + kick * 0.4;
      camera.position.x = mx * 0.35; camera.position.y = -my * 0.25; camera.lookAt(0, 0, 0);
      renderer.render(scene, camera);
    },
  };
}

/* ───────────── The story beside it: one plate, one job ───────────── */
const openText = $('.lx-open'), doneText = $('.lx-done'), load = $('.lx-load');
const steps = $$('.lx-step'), cards = $$('.lx-ui'), dots = $$('.lx-load i'), washes = $$('.lx-wash i');
const kgs = steps.map((s) => +s.dataset.kg);
const kgOut = $('[data-kg]:not(article)');
let x = -3;
const show = (el, a, move) => { put(el, 'visibility', a > 0.004 ? 'visible' : 'hidden'); if (a > 0.004) { put(el, 'opacity', a.toFixed(3)); put(el, 'transform', move); } };
const onStory = (v, hold) => {
  x = v / Math.max(0.1, hold) * X.total - X.lead;
  show(openText, smooth(span(x, phoneMq.matches ? -1.35 : -2.3, phoneMq.matches ? -0.75 : -1.2)) * (1 - smooth(span(x, -0.3, 0.02))), `translateY(${(span(x, -2.4, 0.02) * -46).toFixed(1)}px)`);
  let total = 0;
  steps.forEach((s, i) => {
    const t = x - i, come = smooth(span(t, -0.12, 0.2)), go = smooth(span(t, 0.64, 0.9)), a = come * (1 - go);
    const drift = (0.4 - t) * (phoneMq.matches ? 22 : 44); // keeps climbing a little the whole time it is read
    show(s, a, `translateY(${((1 - come) * 46 - go * 40 + drift).toFixed(1)}px)`);
    if (a > 0.004) put(s, '--in', come.toFixed(3));
    show(cards[i], a, `translateY(${((1 - come) * 74 - go * (phoneMq.matches ? 16 : 56) + drift * 1.5).toFixed(1)}px) rotateY(${((0.4 - t) * 16).toFixed(1)}deg) scale(${(0.9 + come * 0.1 - go * 0.05).toFixed(3)})`);
    cards[i].classList.toggle('is-on', a > 0.6);
    const w = smooth(span(t, -0.5, 0.35)) * (1 - smooth(span(t, 0.5, 1.35))); put(washes[i], 'visibility', w > 0.004 ? 'visible' : 'hidden'); put(washes[i], 'opacity', w.toFixed(3)); // one colour melts into the next
    const on = onAt(x, i); total += kgs[i] * on;
    put(dots[i], 'transform', `translateX(${((1 - on) * 40).toFixed(1)}px)`); put(dots[i], 'opacity', span(on, 0.1, 0.5).toFixed(2));
  });
  const kg = String(Math.round(total)); if (kgOut.textContent !== kg) kgOut.textContent = kg;
  show(load, smooth(span(x, -0.4, 0)) * (1 - smooth(span(x, 4.9, 5.3))), 'none');
  const d = smooth(span(x, 5.05, 5.6)); show(doneText, d, `translateY(${((1 - d) * 70 - span(x, 5.6, 7.5) * 30).toFixed(1)}px) scale(${(0.94 + d * 0.06).toFixed(3)})`);
};

/* ───────────── Dashboard that lands, phone that turns, tools that slide ───────────── */
const roll = (el, p) => { // numbers count with the scroll
  const s = Math.round(+el.dataset.roll * smooth(p)).toLocaleString('en-IN'); const full = (el.dataset.pre || '') + s; if (el.textContent !== full) el.textContent = full;
};
const boardNums = $$('.lx-board [data-roll]');
const board = $('.lx-board'), boardHead = $('.lx-board-head');
const onBoard = (v, hold) => {
  const q = smooth(span(v, -0.7, hold * 0.62)), rest = span(v, hold * 0.4, hold + 0.5); // rises while it comes in, then keeps climbing slowly
  put(board, 'transform', `translateY(${((1 - q) * 30 - rest * 9).toFixed(2)}vh) rotateX(${((1 - q) * 40 - rest * 3).toFixed(2)}deg) scale(${(0.82 + q * 0.18).toFixed(3)})`);
  put(boardHead, 'transform', `translateY(${((1 - q) * 9 - rest * 6).toFixed(2)}vh)`);
  board.classList.toggle('is-live', v > -0.42);
  boardNums.forEach((n) => roll(n, span(v, -0.5, hold * 0.45)));
};

const halos = $$('.lx-halo i');
const phone = $('.lx-phone'), reel = $('.lx-reel'), screens = $$('.lx-screen'), says = $$('.lx-say');
const TURN = [-26, 20, -18, 16, -8]; // the side the phone shows on each screen
const onPhone = (v, hold) => {
  const p = span(v, -0.35, hold), u = p * 4; // four screens, the first already begins while the phone comes in
  const n = Math.min(3, Math.floor(u)), f = u - n;
  put(phone, 'transform', `rotateX(${lerp(16, -2, p).toFixed(2)}deg) rotateY(${lerp(TURN[n], TURN[n + 1], f).toFixed(2)}deg) translateY(${(span(v, -1, -0.1) * -40 + 40).toFixed(1)}px)`);
  halos.forEach((h, i) => put(h, 'transform', `rotate(${((v + 1) * (i % 2 ? -1 : 1) * (95 - i * 18)).toFixed(1)}deg)`)); // plates behind the phone turn with the page
  const pos = Math.min(3, n + smooth(span(f, 0.62, 1))); // screens roll past like a film
  put(reel, 'transform', `translateY(${(-pos * 25).toFixed(3)}%)`);
  const at = Math.min(3, Math.round(pos));
  screens.forEach((s, i) => s.classList.toggle('is-on', i === at));
  says.forEach((s, i) => { const near = clamp(1.35 - Math.abs(i - pos) * 1.35); put(s, '--near', near.toFixed(3)); put(s, '--fill', clamp(u - i).toFixed(3)); if (phoneMq.matches) put(s, 'visibility', near > 0.01 ? 'visible' : 'hidden'); });
};

const onTools = (v, hold) => {
  if (phoneMq.matches) { if (track.__v) { track.style.transform = ''; track.__v = null; } return; } // on a phone the cards are swiped by hand
  put(track, 'transform', `translate3d(${(v < 0 ? -v * 190 : -v * vh - Math.max(0, v - hold) * 0).toFixed(1)}px,0,0)`);
};

scrub('story', onStory);
scrub('board', onBoard);
scrub('phone', onPhone);
scrub('tools', onTools);

/* ───────────── One loop for everything ───────────── */
const canvas = $('.lx-stage');
const topbar = $('.lx-top');
let before0 = performance.now(), night = null;
const frame = (now) => {
  const step0 = Math.min(0.1, (now - before0) / 1000); before0 = now;
  const ease = 1 - Math.exp(-step0 * 12); // one wheel click flows into the next instead of stepping
  readScroll();
  const y = sy + 40, dark = nightSpans.some(([a, b]) => y > a && y < b);
  if (dark !== night) { night = dark; topbar.classList.toggle('is-night', dark); }
  scrubs.forEach((s) => {
    if (!s.on && s.first && Math.abs(s.v - s.to) < 0.001) return;
    const before = s.v; s.v = !s.first || Math.abs(s.to - s.v) < 0.0003 ? s.to : lerp(s.v, s.to, ease);
    if (s.fn && (s.v !== before || !s.first)) { s.first = 1; s.fn(s.v, s.hold); }
  });
  if (stage && sy < zoneEnd && !document.hidden) stage.draw(now, x, storyAt.v, storyAt.hold);
  requestAnimationFrame(frame);
};
root.classList.add('lx-ready');
if (!calm) requestAnimationFrame(frame);
else { screens[0].classList.add('is-on'); board.classList.add('is-live'); boardNums.forEach((n) => roll(n, 1)); }

const saver = navigator.connection && navigator.connection.saveData;
if (canvas && !calm && !saver) {
  buildStage(canvas).then((s) => { stage = s; s.draw(performance.now(), x, storyAt.v, storyAt.hold); canvas.classList.add('is-on'); root.classList.add('has-3d'); })
    .catch((e) => { root.classList.add('no-3d'); console.info('3D is off here:', e && e.message); });
} else root.classList.add('no-3d');

/* ───────────── Buttons that lean towards the cursor, cards that tilt ───────────── */
if (!calm && matchMedia('(hover: hover)').matches) {
  $$('[data-magnet]').forEach((b) => {
    b.addEventListener('pointermove', (e) => { const r = b.getBoundingClientRect(); b.style.translate = `${(e.clientX - r.left - r.width / 2) * 0.22}px ${(e.clientY - r.top - r.height / 2) * 0.34}px`; });
    b.addEventListener('pointerleave', () => { b.style.translate = ''; });
  });
}
