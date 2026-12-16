/* The live 3D barbell inside the gym's own pages: beside the sign-in form, and on Home.
   It starts after the page is ready to use, draws only while something moves, and rests when nobody looks.
   Sign in: every box you fill loads a plate, and pressing the button lifts the bar.
   Home: one plate for each thing that needs you today (five at most). Nothing left to do: the bar is up. */

const canvas = document.querySelector('[data-lift]');
const root = document.documentElement;
const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
const saver = navigator.connection && navigator.connection.saveData;

const start = async () => {
  const lib = await import(canvas.dataset.lib);
  const { clamp, lerp, smooth, span } = lib;
  const T = await lib.three();
  const inForm = canvas.dataset.lift === 'form';
  let dpr = Math.min(inForm ? 1.25 : 1.5, devicePixelRatio || 1);
  const { renderer, scene, camera } = lib.makeStage(T, canvas, dpr);
  const { bar, plates, clips } = await lib.makeBar(T, 56);
  const holder = new T.Group(); holder.add(bar); scene.add(holder);

  let W = 0, H = 0, pose;
  const fit = () => {
    W = canvas.clientWidth; H = canvas.clientHeight; if (!W || !H) return;
    renderer.setSize(W, H, false); camera.aspect = W / H; camera.updateProjectionMatrix();
    const wide = W / H;
    // far = which point of the bar sits in the middle: 2.3 is the loaded end, 0 the middle of the bar
    if (!inForm) pose = wide < 1.5 ? { x: 0.35, y: -0.05, z: 2.4, ry: -2.2, rx: 0.14, rz: 0.08, far: 2.3 } : { x: -0.55, y: -0.02, z: 4.3, ry: -2.2, rx: 0.14, rz: 0.06, far: 2.3 };
    else if (wide > 1.3) pose = { x: 0, y: -0.12, z: 1.4, ry: -2.62, rx: 0.16, rz: 0.05, far: 0.35 };
    else pose = { x: -0.1, y: 1.0, z: -0.6, ry: -2.22, rx: 0.15, rz: 0.08, far: 2.3 };
  };
  fit();
  await lib.warmUp(renderer, scene, camera);

  /* Springs: plates slide on and settle, the bar rises and settles */
  const spring = (stiff, damp) => ({ v: 0, p: 0, to: 0, step(dt) { this.v += ((this.to - this.p) * stiff - this.v * damp) * dt; this.p += this.v * dt; return this.p; }, get busy() { return Math.abs(this.to - this.p) > 0.002 || Math.abs(this.v) > 0.01; } });
  const on = [0, 1, 2, 3, 4].map(() => spring(70, 14)), lift = spring(34, 8), lock = spring(60, 13);
  let mx = 0, my = 0, tx = 0, ty = 0, roll = 0.6, kick = 0, until = 0, running = false, last = 0, slow = 0, seen = true;
  const t0 = performance.now();
  const forever = inForm && innerWidth > 900;

  const draw = (now) => {
    const dt = Math.min(0.034, (now - last) / 1000 || 0.016); last = now;
    slow = dt > 0.024 ? slow + 1 : Math.max(0, slow - 1);
    if (slow > 20 && dpr > 0.7) { dpr = Math.max(0.7, dpr * 0.8); renderer.setPixelRatio(dpr); fit(); slow = 0; } // fewer pixels instead of a slideshow
    const t = (now - t0) / 1000, intro = smooth(clamp(t / 1.2));
    const awake = forever ? 1 : clamp((until - now) / 1600); // comes to rest gently
    mx = lerp(mx, tx, 0.07); my = lerp(my, ty, 0.07); kick *= Math.exp(-dt * 7);
    roll += dt * 0.28 * awake;
    const up = lift.step(dt); const tight = clamp(lock.step(dt), 0, 1.2);
    holder.rotation.set(pose.rx + my * 0.2, pose.ry + mx * 0.36 + (1 - intro) * 0.9, pose.rz);
    const dirX = Math.cos(holder.rotation.y), dirZ = -Math.sin(holder.rotation.y);
    holder.position.set(pose.x - dirX * pose.far + (1 - intro) * 2.4, pose.y + Math.sin(t * 1.1) * 0.035 * awake - kick * 0.07 + up, pose.z - dirZ * pose.far);
    bar.rotation.x = roll;
    let busy = lift.busy || lock.busy || intro < 1 || kick > 0.02;
    plates.forEach((g) => {
      const { home, i, side } = g.userData, s = on[i];
      if (side > 0) { const before = s.p; s.step(dt); if (before < 0.96 && s.p >= 0.96 && s.v > 0.5) kick = 1; busy = busy || s.busy; }
      const away = 1 - s.p;
      g.visible = away < 0.985;
      g.position.x = home + Math.max(-0.02, away) * 2.6; g.position.y = away > 0 ? away * away * 0.9 : 0;
      g.rotation.x = away * 2.2 * (i % 2 ? 1 : -1); g.rotation.z = Math.max(0, away) * 0.35;
      g.scale.setScalar(1 - smooth(span(away, 0.4, 1)));
    });
    // the clip sits behind the last plate that is on
    const top = on.reduce((m, s, i) => (s.to ? i : m), -1), seat = top < 0 ? 1.75 : plates[top].userData.home + lib.KG[top].w / 2 + 0.1;
    clips.forEach((c) => { c.visible = tight > 0.01; c.position.x = lerp(c.position.x, seat, 0.2) + (1 - Math.min(1, tight)) * 0.4; });
    camera.position.set(mx * 0.3, -my * 0.2, 9); camera.lookAt(0, 0, 0);
    renderer.render(scene, camera);
    return busy;
  };
  const loop = (now) => {
    const busy = draw(now);
    if (seen && !document.hidden && (forever || busy || now < until)) requestAnimationFrame(loop); else running = false;
  };
  const wake = (ms = 4000) => { until = Math.max(until, performance.now() + ms); if (!running && seen && !document.hidden) { running = true; last = performance.now(); requestAnimationFrame(loop); } };

  /* How many plates */
  const load = (n, gap = 0) => { on.forEach((s, i) => setTimeout(() => { s.to = i < n ? 1 : 0; lock.to = n ? 1 : 0; wake(2500); }, gap * i)); };
  if (inForm) {
    const form = document.querySelector('.auth-form form');
    const boxes = form ? Array.from(form.querySelectorAll('input[required]')) : [];
    const base = Math.max(1, 5 - boxes.length);
    const filled = () => boxes.filter((b) => b.value.trim() || b.matches(':autofill')).length;
    const count = () => (boxes.length ? Math.min(5, base + Math.round(filled() / boxes.length * (5 - base))) : 5);
    let shown = base; load(base, 150);
    const sync = () => { const n = count(); if (n !== shown) { shown = n; load(n); } };
    if (form) { form.addEventListener('input', sync); form.addEventListener('change', sync); form.addEventListener('submit', () => { load(5); lift.to = canvas.clientWidth / canvas.clientHeight > 1.3 ? 0.5 : 0.75; wake(4000); }); }
    setTimeout(sync, 1100); setTimeout(sync, 2200); // boxes the browser fills by itself
    if (document.querySelector('.auth-form .is-invalid')) setTimeout(() => { kick = 1.6; wake(); }, 1300); // a wrong password rattles the bar
  } else {
    load(+canvas.dataset.plates || 5, 130);
    if (+canvas.dataset.plates === 0) setTimeout(() => { lift.to = 0.16; wake(5000); }, 900);
  }
  wake(7000);

  /* Follow the pointer, turn with the page, rest when out of sight */
  const area = inForm ? document : canvas.closest('.hello') || canvas;
  area.addEventListener('pointermove', (e) => { if (e.pointerType === 'touch') return; const r = inForm ? { left: 0, top: 0, width: innerWidth, height: innerHeight } : area.getBoundingClientRect(); tx = (e.clientX - r.left) / r.width - 0.5; ty = (e.clientY - r.top) / r.height - 0.5; wake(3000); }, { passive: true });
  if (!inForm) area.addEventListener('pointerleave', () => { tx = ty = 0; wake(2500); });
  let sy = scrollY; addEventListener('scroll', () => { roll += (scrollY - sy) * 0.006; sy = scrollY; wake(1800); }, { passive: true });
  new IntersectionObserver((es) => { seen = es[0].isIntersecting; if (seen) wake(2000); }).observe(canvas);
  document.addEventListener('visibilitychange', () => wake(2000));
  addEventListener('pageshow', (e) => { if (e.persisted) { lift.to = +canvas.dataset.plates === 0 ? 0.16 : 0; wake(3000); } });
  new ResizeObserver(() => { fit(); wake(400); }).observe(canvas);
  canvas.classList.add('is-on');
};

if (canvas) {
  const still = () => root.classList.add('no-3d'); // a picture of the same bar is shown instead
  const go = () => { if (canvas.clientWidth) start().catch((e) => { still(); console.info('3D is off here:', e && e.message); }); };
  if (calm || saver) still();
  else if (document.readyState === 'complete') go();
  else addEventListener('load', () => (window.requestIdleCallback ? requestIdleCallback(go, { timeout: 600 }) : setTimeout(go, 60)));
}
