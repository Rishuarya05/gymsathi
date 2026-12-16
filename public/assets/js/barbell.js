/* The 3D barbell, in one place: the landing page, the sign-in page and Home all show this same bar.
   Plates have the real colours and sizes of Olympic bumper plates. Nothing here starts by itself. */

export const KG = [
  { kg: 25, color: 0xd7262b, r: 1.0, w: 0.30, ink: '#fff' },
  { kg: 20, color: 0x1f4fe8, r: 1.0, w: 0.27, ink: '#fff' },
  { kg: 15, color: 0xf2ad00, r: 1.0, w: 0.23, ink: '#161616' },
  { kg: 10, color: 0x14924f, r: 1.0, w: 0.19, ink: '#fff' },
  { kg: 5, color: 0xeef1f5, r: 0.62, w: 0.14, ink: '#1a1d24' },
];

export const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v));
export const lerp = (a, b, t) => a + (b - a) * t;
export const span = (p, a, b) => clamp((p - a) / (b - a)); // where p is between a and b, as 0..1
export const smooth = (t) => t * t * (3 - 2 * t);

export const three = () => import('./vendor/three-170.module.min.js');

/** A see-through canvas, and a photo studio of light panels for the steel and rubber to reflect. */
export function makeStage(T, canvas, dpr, fov = 32) {
  const renderer = new T.WebGLRenderer({ canvas, alpha: true, antialias: true, powerPreference: 'high-performance' });
  renderer.toneMapping = T.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.08;
  renderer.setPixelRatio(dpr);

  const studio = new T.Scene();
  studio.background = new T.Color(0x2a3140);
  const panel = (w, h, x, y, z, power, tint = 0xffffff) => {
    const m = new T.Mesh(new T.PlaneGeometry(w, h), new T.MeshBasicMaterial({ color: new T.Color(tint).multiplyScalar(power), side: T.DoubleSide }));
    m.position.set(x, y, z); m.lookAt(0, 0, 0); studio.add(m);
  };
  panel(9, 3.4, 0, 7, 1, 9); panel(2.2, 8, -7, 1, 3, 7, 0xeaf1ff); panel(1.6, 8, 7, 0, 2, 6, 0xfff2e4); panel(7, 1.2, 0, -5, 5, 1.4, 0xbfd2ff); panel(1, 5, 3, 1, 8, 4); panel(5, 5, 0, 1, -8, 1.6, 0x9fb8ff);
  const pm = new T.PMREMGenerator(renderer);
  const scene = new T.Scene();
  scene.environment = pm.fromScene(studio, 0.035).texture;
  pm.dispose();

  const key = new T.DirectionalLight(0xffffff, 2.5); key.position.set(-3, 5, 5);
  const rim = new T.DirectionalLight(0x9dbbff, 1.6); rim.position.set(5, 1.5, -4);
  scene.add(key, key.target, rim);

  const camera = new T.PerspectiveCamera(fov, 1, 0.1, 60);
  camera.position.set(0, 0, 9);
  return { renderer, scene, camera };
}

/** The bar with five plates on each end. Each plate knows its place: userData { home, i, side }. */
export async function makeBar(T, seg = 64) {
  await document.fonts.load('700 80px Geist').catch(() => {});
  const label = (p) => {
    const c = document.createElement('canvas'); c.width = c.height = 512;
    const x = c.getContext('2d'); const s = c.width; x.translate(s / 2, s / 2); x.fillStyle = p.ink; x.textAlign = 'center'; x.textBaseline = 'middle';
    const arc = (text, r, mid, size, flip) => {
      x.font = `700 ${size * s}px Geist, system-ui, sans-serif`;
      const gap = size * s * 0.08; const widths = [...text].map((ch) => x.measureText(ch).width + gap); const total = widths.reduce((a, b) => a + b, 0) / (r * s);
      let a = mid - (flip ? -1 : 1) * total / 2;
      [...text].forEach((ch, i) => { const w = widths[i] / (r * s); a += (flip ? -1 : 1) * w / 2; x.save(); x.rotate(a); x.translate(0, (flip ? 1 : -1) * r * s); x.fillText(ch, 0, 0); x.restore(); a += (flip ? -1 : 1) * w / 2; });
    };
    if (p.r > 0.8) { arc('GYMSATHI', 0.335, 0, 0.088, false); arc(p.kg + ' KG', 0.335, 0, 0.088, true); x.fillRect(-0.365 * s, -0.008 * s, 0.06 * s, 0.016 * s); x.fillRect(0.305 * s, -0.008 * s, 0.06 * s, 0.016 * s); }
    else { arc(p.kg + ' KG', 0.31, 0, 0.13, false); arc('GYMSATHI', 0.31, 0, 0.085, true); }
    const t = new T.CanvasTexture(c); t.colorSpace = T.SRGBColorSpace; t.anisotropy = 8; return t;
  };

  const steel = new T.MeshStandardMaterial({ color: 0xdfe4ec, metalness: 1, roughness: 0.2 });
  const brushed = new T.MeshStandardMaterial({ color: 0xc4cbd6, metalness: 1, roughness: 0.34 });
  // Knurling: the fine diamond grip cut into the bar
  const kc = document.createElement('canvas'); kc.width = kc.height = 64; const kx = kc.getContext('2d'); kx.fillStyle = '#808080'; kx.fillRect(0, 0, 64, 64); kx.lineWidth = 3;
  for (let i = -64; i < 128; i += 16) { kx.strokeStyle = '#fff'; kx.beginPath(); kx.moveTo(i, 0); kx.lineTo(i + 64, 64); kx.stroke(); kx.strokeStyle = '#222'; kx.beginPath(); kx.moveTo(i + 64, 0); kx.lineTo(i, 64); kx.stroke(); }
  const kt = new T.CanvasTexture(kc); kt.wrapS = kt.wrapT = T.RepeatWrapping; kt.repeat.set(8, 60); kt.anisotropy = 8;
  const grip = new T.MeshStandardMaterial({ color: 0xaab2bf, metalness: 1, roughness: 0.38, bumpMap: kt, bumpScale: 1.6 });

  const cyl = (r, len, mat, x = 0) => { const m = new T.Mesh(new T.CylinderGeometry(r, r, len, 40), mat); m.rotation.z = Math.PI / 2; m.position.x = x; return m; };
  // a shape cut on a lathe; its outline has to run upwards, or the solid comes out inside out
  const turned = (pts) => new T.LatheGeometry((pts[0][1] > pts.at(-1)[1] ? [...pts].reverse() : pts).map(([a, b]) => new T.Vector2(a, b)), seg);
  const part = (geo, mat) => { const m = new T.Mesh(geo, mat); m.rotation.z = -Math.PI / 2; return m; };

  // Both ends use the same shapes and pictures, so the graphics chip gets them once
  const made = KG.map((p) => {
    const R = p.r, h = p.w / 2;
    return {
      p, h, R, label: new T.MeshBasicMaterial({ map: label(p), transparent: true, opacity: 0.94, toneMapped: false, polygonOffset: true, polygonOffsetFactor: -2 }),
      rubber: new T.MeshStandardMaterial({ color: new T.Color(p.color).multiplyScalar(p.kg === 5 ? 1 : 0.72), roughness: 0.5, metalness: 0, envMapIntensity: 0.3 }),
      face: new T.CircleGeometry(0.83 * R, seg),
      body: turned([[0.24 * R + 0.02, h * 0.5], [0.44 * R, h * 0.5], [0.5 * R, h * 0.62], [0.83 * R, h * 0.62], [0.87 * R, h * 0.95], [0.9 * R, h], [0.965 * R, h], [0.99 * R, h * 0.86], [R, h * 0.6], [R, -h * 0.6], [0.99 * R, -h * 0.86], [0.965 * R, -h], [0.9 * R, -h], [0.87 * R, -h * 0.95], [0.83 * R, -h * 0.62], [0.5 * R, -h * 0.62], [0.44 * R, -h * 0.5], [0.24 * R + 0.02, -h * 0.5]]),
      hub: turned([[0.104, h * 0.72], [0.2 * R + 0.02, h * 0.72], [0.24 * R + 0.03, h * 0.56], [0.24 * R + 0.03, -h * 0.56], [0.2 * R + 0.02, -h * 0.72], [0.104, -h * 0.72]]),
    };
  });
  const collar = turned([[0, -0.06], [0.15, -0.06], [0.17, -0.04], [0.17, 0.04], [0.15, 0.06], [0, 0.06]]), capGeo = turned([[0, 0.03], [0.07, 0.03], [0.1, 0.0], [0.104, -0.05], [0, -0.05]]), clipGeo = turned([[0.104, 0.07], [0.19, 0.07], [0.205, 0.05], [0.205, -0.05], [0.19, -0.07], [0.104, -0.07]]);

  const bar = new T.Group(), plates = [], clips = [];
  bar.add(cyl(0.058, 3.2, grip));
  [1, -1].forEach((side) => {
    const end = new T.Group(); end.scale.x = side; bar.add(end);
    const c = part(collar, steel); c.position.x = 1.6; end.add(c);
    end.add(cyl(0.1, 1.75, brushed, 2.5));
    const cap = part(capGeo, steel); cap.position.x = 3.39; end.add(cap);
    let at = 1.67;
    made.forEach((m, i) => {
      const g = new T.Group();
      g.add(part(m.body, m.rubber), part(m.hub, steel));
      const face = new T.Mesh(m.face, m.label); face.rotation.y = Math.PI / 2; face.position.x = m.h * 0.62 + 0.002; if (side < 0) face.scale.x = -1; g.add(face);
      at += m.h; g.position.x = at; g.userData = { home: at, i, side }; at += m.h + 0.012;
      end.add(g); plates.push(g);
    });
    const clip = new T.Group(); clip.add(part(clipGeo, steel)); clip.position.x = at + 0.09; clip.userData = { home: at + 0.09 };
    end.add(clip); clips.push(clip);
  });
  return { bar, plates, clips, steel, brushed };
}

/** Gets the shaders ready in the background, so the first picture doesn't freeze the page. */
export const warmUp = (renderer, scene, camera) => (renderer.compileAsync ? renderer.compileAsync(scene, camera).catch(() => {}) : Promise.resolve());
