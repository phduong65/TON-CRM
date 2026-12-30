// Mèo trắng nhìn ngang: đầu to, thân tròn, chân ngắn. Đơn vị trước khi nhân cỡ, quay mặt sang phải.
import { INK, TONE as T } from './looks.js';

export const PART = { TAIL: 1, FAR: 2, BODY: 3, HEAD: 4, NEAR: 5, FACE: 6 };
export const FOOT = 13; // khoảng cách từ tâm thân tới mặt đất khi đứng
const mix = (a, b, k) => a + (b - a) * k;

// Dáng phi nước đại theo pha: 0 là lúc duỗi dài nhất, PI là lúc co lại.
export function gallop(phase, power = 1) {
  const cos = (lag = 0) => Math.cos(phase - lag), sin = (lag = 0) => Math.sin(phase - lag);
  const leg = (dir, lag) => ({ x: dir * 7.2 * cos(lag) * power, y: 10.4 - 4.6 * power * Math.max(0, -dir * sin(lag)) });
  return {
    stretch: 1.9 * cos() * power,
    arch: (1 - cos(.15)) * 1.1 * power,
    // Thân nhấc lên sau khi chân sau đạp đất, trễ hơn chân.
    lift: (1.7 + 1.7 * cos(.55)) * power,
    pitch: .10 * sin(.35) * power,
    head: -.09 * sin(.95) * power, headY: 1.2 * cos(1.1) * power,
    ear: .22 * cos(1.4) * power,
    front: [leg(1, 0), leg(1, .5)], hind: [leg(-1, .1), leg(-1, .6)],
    tail: s => .85 - .42 * power * Math.cos(phase - .5 - .9 * s) + .9 * s * s,
    curl: 0, blink: 0, turn: 1, happy: 0,
  };
}

// Trộn hai dáng cùng cấu trúc; đuôi là hàm nên trộn theo giá trị.
export function blend(a, b, k) {
  const out = {};
  for (const key of Object.keys(a)) {
    if (key === 'hat') continue;
    if (key === 'tail') out.tail = s => mix(a.tail(s), b.tail(s), k);
    else if (Array.isArray(a[key])) out[key] = a[key].map((p, i) => ({ x: mix(p.x, b[key][i].x, k), y: mix(p.y, b[key][i].y, k) }));
    else out[key] = mix(a[key], b[key], k);
  }
  return out;
}

const pose = o => ({ ...gallop(Math.PI / 2, 0), ...o });
const four = (fx, fy, hx, hy) => ({ front: [{ x: fx, y: fy }, { x: fx + 2.2, y: fy - 1 }], hind: [{ x: hx, y: hy }, { x: hx + 2.2, y: hy - 1 }] });
export const POSES = {
  crouch: pose({ stretch: -1.8, arch: .8, lift: -3, pitch: -.16, ...four(3, 7, 3, 7), tail: s => .15 + .7 * s }),
  leap: pose({ stretch: 2.6, head: -.1, ...four(8, 5.5, -8, 7.5), ear: -.3, tail: s => .1 - .3 * s }),
  cling: pose({ stretch: .6, arch: -.8, head: .75, headY: 1, ...four(2, 10.4, 0, 10.4), tail: s => -.25 - .9 * s }),
  ball: pose({ curl: 1, ...four(0, 4, 0, 4) }),
};

function drawLeg(R, rx, ry, foot, bend, r, tone, part, grow) {
  const fx = rx + foot.x * grow, fy = ry + (foot.y - 3) * grow;
  const kx = (rx + fx) / 2 + bend * grow, ky = (ry + fy) / 2 - .3;
  R.limb(rx, ry, r + .8, kx, ky, r, tone, part);
  R.limb(kx, ky, r, fx, fy, r, tone, part);
  R.ellipse(fx + .7 * grow, fy + .4, r + .6, r - .2, 0, tone, part); // bàn chân tròn
}

export function drawCat(R, p) {
  const k = p.curl, open = 1 - k;
  const hip = [mix(-5.6 - p.stretch, -2, k), mix(.8, 1, k)], sho = [mix(4 + p.stretch * .7, 2, k), mix(0, 0, k)];
  const mid = [(hip[0] + sho[0]) / 2, -p.arch * open + .4];

  const drawTail = tone => {
    const N = 24, len = 18 / N;
    let x = hip[0] - 3.6 * open, y = hip[1] - 2 * open;
    for (let i = 0; i < N; i++) {
      const s = (i + .5) / N, a = p.tail(s), ang = 2.5 + s * 4.3; // khi cuộn, đuôi ôm quanh người
      x -= Math.cos(a) * len; y -= Math.sin(a) * len;
      const r = mix(1.7 + .35 * s, 2, k);
      R.ellipse(mix(x, Math.cos(ang) * 8.4, k), mix(y, Math.sin(ang) * 8.4, k), r, r, 0, tone, PART.TAIL);
    }
  };

  if (k < .5) drawTail(T.LIGHT);
  drawLeg(R, sho[0] - .6, sho[1] + 3, p.front[1], -.6, 2.3, T.MID, PART.FAR, open);
  drawLeg(R, hip[0] + 2, hip[1] + 2.6, p.hind[1], 1.2, 2.4, T.MID, PART.FAR, open);

  R.limb(hip[0], hip[1], mix(6.3, 8, k), mid[0], mid[1], mix(6.1, 8.8, k), T.LIGHT, PART.BODY);
  R.limb(mid[0], mid[1], mix(6.1, 8.8, k), sho[0], sho[1], mix(5.8, 8, k), T.LIGHT, PART.BODY);

  drawLeg(R, hip[0] + .3, hip[1] + 2.6, p.hind[0], 1.2, 2.7, T.LIGHT, PART.NEAR, open);
  drawLeg(R, sho[0] + .4, sho[1] + 3, p.front[0], -.6, 2.5, T.LIGHT, PART.NEAR, open);
  drawHead(R, mix(sho[0] + 3.6, 1.4, k), mix(sho[1] - 9 + p.headY, -1.4, k), p, mix(1, .74, k));
  if (k >= .5) drawTail(T.MID);
}

function drawHead(R, x, y, p, z) {
  const c = Math.cos(p.head), s = Math.sin(p.head), w = p.turn;
  const at = (u0, v) => { const u = u0 * w; return [x + (u * c - v * s) * z, y + (u * s + v * c) * z]; };
  const oval = (u, v, a, b, tone, part = PART.HEAD) => { const q = at(u, v); R.ellipse(q[0], q[1], a * z * (.75 + .25 * Math.abs(w)), b * z, p.head, tone, part); };
  const rod = (u0, v0, r0, u1, v1, r1, tone, part = PART.HEAD) => { const a = at(u0, v0), b = at(u1, v1); R.limb(a[0], a[1], r0 * z, b[0], b[1], r1 * z, tone, part); };
  const sway = p.ear * -5 * (1 - p.curl), up = 1 - .4 * p.curl;
  rod(5.4, -4.6, 3.9, 6.6 + sway, -13.6 * up, 1.1, T.LIGHT);
  rod(-5.4, -4.4, 4.2, -6.8 + sway, -13.8 * up, 1.2, T.LIGHT);
  rod(-5.6, -8, 1.3, -6.4 + sway * .8, -11.6 * up, .5, T.DARK);
  oval(0, 0, 11, 8.9, T.LIGHT);
  oval(1.4, 2.4, 10.6, 6.6, T.LIGHT); // má phúng phính
  if (p.hat && p.curl < .4) p.hat({
    limb: (u0, v0, r0, u1, v1, r1, col) => rod(u0 * 12 - .4, v0 * 12 - 7.6, r0 * 12, u1 * 12 - .4, v1 * 12 - 7.6, r1 * 12, INK(col)),
    oval: (u, v, a, b, col) => oval(u * 12 - .4, v * 12 - 7.6, a * 12, b * 12, INK(col)),
    poly: (pts, col) => R.blob(pts.map(([u, v]) => at(u * 12 - .4, v * 12 - 7.6)), INK(col), PART.HEAD, true),
  });
  if (Math.abs(w) <= .25 || p.curl > .5) return;
  const eye = (u, a, b) => {
    if (p.happy > .5 || p.blink > .5 || p.shy > .5) { // mắt cười cong lên, mắt chớp cong xuống
      const d = p.happy > .5 ? -1.3 : .9;
      rod(u - a, 1.8, .5, u, 1.8 + d, .55, T.DARK, PART.FACE); rod(u, 1.8 + d, .55, u + a, 1.8, .5, T.DARK, PART.FACE);
      return;
    }
    const q = at(u, 1.4); R.stamp(q[0], q[1], a * z, b * z, T.DARK, PART.FACE);
    const g = at(u + .5 * a, 1.4 - .5 * b); R.stamp(g[0], g[1], .55 * z, .55 * z, T.LIGHT, PART.FACE);
  };
  eye(1.2, 1.9, 2.5); eye(8.6, 1.35, 2.4);
  rod(5.1, 4, .55, 5.7, 4, .55, T.DARK, PART.FACE);
}
