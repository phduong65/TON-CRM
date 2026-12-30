// Đạo cụ dựng sẵn cho các cảnh lễ hội. Toạ độ x tính theo tỉ lệ bề ngang vùng cảnh, cỡ theo z.
import { C, G, INK, hash } from './looks.js';
import { groundAt } from './sky.js';

const part = 9;
// Bút vẽ đặt tại (x, y) của lưới, đơn vị nhân cỡ k.
export function pen(R, x, y, k, rot = 0) {
  R.place(x, y, rot, k, k);
  return {
    limb: (a, b, r0, c, d, r1, col) => R.limb(a, b, r0, c, d, r1, INK(col), part),
    oval: (a, b, rx, ry, col, turn = 0) => R.ellipse(a, b, rx, ry, turn, INK(col), part),
    poly: (pts, col) => R.blob(pts, INK(col), part, true),
  };
}
export const onGround = (s, f, k = 1) => pen(s.R, s.wall * f, groundAt(s.wall * f, s.ground) + 1, s.z * k);

export function star(p, x, y, r, col, turn = 0) {
  p.poly(Array.from({ length: 10 }, (_, i) => {
    const a = turn - Math.PI / 2 + i * Math.PI / 5, q = i % 2 ? r * .42 : r;
    return [x + Math.cos(a) * q, y + Math.sin(a) * q];
  }), col);
}

// Cờ đỏ sao vàng trên cột, bay theo gió.
export function flag(s, f, k) {
  const p = onGround(s, f, k), W = 21, wave = u => Math.sin(s.t * 4.2 - u * .34) * 1.1 * (u / W);
  p.limb(0, 0, .5, 0, -34, .5, C.LIGHT); p.oval(0, -34.6, 1, 1, C.GOLD);
  for (let u = 1; u <= W; u += .5) p.limb(u, -32 + wave(u), .4, u, -19 + wave(u), .4, C.RED);
  star(p, 11, -25.5 + wave(11), 4.4, C.GOLD);
}

export function pine(s, f, k) {
  const p = onGround(s, f, k);
  p.limb(0, 0, 1.2, 0, -4, 1.2, C.NAVY);
  for (const [y, w] of [[-3, 9], [-9, 7], [-15, 5]]) p.poly([[-w, y], [0, y - 10], [w, y]], C.TEAL);
  [[-4, -5], [3, -6.5], [-1, -10], [2.6, -13], [-1.6, -17]].forEach(([x, y], i) =>
    p.oval(x, y, .95, .95, (Math.floor(s.t * 2) + i) % 3 ? C.GOLD : C.RED));
  star(p, 0, -26, 2.8, C.GOLD);
}

export function lantern(s, f, y, k, i) {
  const p = pen(s.R, s.wall * f, 0, s.z * k, Math.sin(s.t * 1.3 + i) * .07);
  p.limb(0, 0, .3, 0, y, .3, C.GOLD);
  p.oval(0, y + 6, 6.4, 5.4, C.RED);
  for (const x of [-3, 0, 3]) p.limb(x, y + 2.4, .28, x * 1.2, y + 9.6, .28, C.GOLD);
  p.limb(-2.4, y + .8, .7, 2.4, y + .8, .7, C.GOLD); p.limb(-2.4, y + 11.3, .7, 2.4, y + 11.3, .7, C.GOLD);
  for (const x of [-1.2, 0, 1.2]) p.limb(x, y + 12, .3, x, y + 16, .3, C.RED);
}

export function blossom(p, x, y, r, col, core = C.GOLD) {
  for (let i = 0; i < 5; i++) { const a = -Math.PI / 2 + i * Math.PI * .4; p.oval(x + Math.cos(a) * r * .62, y + Math.sin(a) * r * .62, r * .48, r * .48, col); }
  p.oval(x, y, r * .3, r * .3, core);
}

export function flower(s, f, h, col, i, tulip) {
  const p = onGround(s, f), lean = Math.sin(s.t * 1.5 + i) * .8;
  p.limb(0, 0, .55, lean, -h, .5, C.TEAL); p.oval(1.8, -h * .4, 2.2, .8, C.TEAL, -.6);
  if (tulip) { p.oval(lean, -h - 1.4, 2.4, 2.6, col); p.poly([[lean - 2.4, -h - 1], [lean - 2.2, -h - 5], [lean, -h - 2.6], [lean + 2.2, -h - 5], [lean + 2.4, -h - 1]], col); }
  else blossom(p, lean, -h - 1, 3.6, col);
}

export function pumpkin(s, f, k, i) {
  const p = onGround(s, f, k), lit = Math.sin(s.t * 7 + i * 2) > -.7 ? C.GOLD : C.MOON;
  p.limb(0, -10, .8, 1.4, -13, .7, C.TEAL);
  for (const x of [-4.6, 4.6]) p.oval(x, -5.4, 4, 5.2, C.ORANGE);
  p.oval(0, -5.4, 5, 5.8, C.ORANGE);
  for (const d of [-1, 1]) p.poly([[d * 1.4, -5.8], [d * 3, -8.8], [d * 4.6, -5.8]], lit);
  p.poly([[-5, -4], [-2.5, -3], [0, -4], [2.5, -3], [5, -4], [2.6, -1], [-2.6, -1]], lit);
}

export function bat(s, i) {
  const w = s.wall, x = ((hash(i, 1) * w + s.t * (7 + 4 * hash(i, 2))) % (w + 20)) - 10, y = s.ground * (.12 + .4 * hash(i, 3)) + Math.sin(s.t * 1.7 + i) * 4;
  const p = pen(s.R, x, y, s.z * (.7 + .4 * hash(i, 4))), up = Math.sin(s.t * 9 + i * 2) * 2.4;
  p.oval(0, 0, 1.5, 1.9, C.NAVY);
  for (const d of [-1, 1]) {
    p.poly([[d * .6, -1], [d * 4, -2.4 - up], [d * 8.4, -.6 - up * 1.3], [d * 5.8, 1 - up * .4], [d * 3.4, .6], [d * 1, 1.6]], C.NAVY);
    p.poly([[d * .3, -1.2], [d * 1.2, -3.2], [d * 1.5, -.8]], C.NAVY);
  }
}

export function balloon(s, f, y, col, i, k = 1) {
  const bob = Math.sin(s.t * 1.1 + i * 1.7) * 2.2, p = pen(s.R, s.wall * f, s.ground * y + bob, s.z * k);
  p.limb(0, 6, .25, Math.sin(s.t + i) * 1.2, 17, .25, C.LIGHT);
  p.oval(0, 0, 5, 6, col); p.poly([[-1.2, 7.2], [0, 5.4], [1.2, 7.2]], col); p.oval(-1.8, -2.4, .9, 1.4, C.LIGHT, .4);
}

export function dove(s, i) {
  const w = s.wall, x = ((hash(i, 11) * w + s.t * (6 + 3 * hash(i, 12))) % (w + 24)) - 12, y = s.ground * (.14 + .34 * hash(i, 13)) + Math.sin(s.t * 1.2 + i) * 3;
  const p = pen(s.R, x, y, s.z * .9), up = Math.sin(s.t * 7 + i * 2);
  p.oval(0, 0, 4, 1.8, C.LIGHT, -.12); p.oval(4, -1.4, 1.6, 1.5, C.LIGHT); p.poly([[5.2, -1.7], [7, -1.1], [5.2, -.7]], C.ORANGE);
  p.poly([[-3, 0], [-7.4, -1.6], [-7, 1.8]], C.LIGHT);
  p.poly([[1.8, -.6], [-.4, -1 - up * 6], [-3.4, -1.2 - up * 6.4], [-2.2, .4]], C.LIGHT);
}

export function gear(s, f, y, r, dir, col) {
  const p = pen(s.R, s.wall * f, s.ground * y, s.z, s.t * .5 * dir);
  for (let i = 0; i < 8; i++) { const a = i * Math.PI / 4; p.limb(0, 0, r * .17, Math.cos(a) * r, Math.sin(a) * r, r * .15, col); }
  p.oval(0, 0, r * .8, r * .8, col);
  s.R.ellipse(0, 0, r * .36, r * .36, 0, 0, 0); // lỗ giữa để lộ nền
}

export function cake(s, f, k) {
  const p = onGround(s, f, k);
  p.limb(-7, -3, 2.8, 7, -3, 2.8, C.PINK); p.limb(-4.6, -9, 2.6, 4.6, -9, 2.6, C.LIGHT);
  for (const x of [-7, -3.5, 0, 3.5, 7]) p.oval(x, -5.6, 1.5, 1.2, C.LIGHT);
  for (const [i, x] of [-4, 0, 4].entries()) { p.limb(x, -12, .6, x, -16, .6, C.GOLD); p.oval(x + Math.sin(s.t * 8 + i) * .3, -18, .8, 1.4, C.ORANGE); }
}

// ---- Hạt bay: ghi thẳng vào lưới nền, vị trí là hàm của t ----
function dot(s, x, y, glyph, col, power, size) {
  const c = Math.floor(x), r = Math.floor(y);
  if (c < 0 || r < 0 || c >= s.cols || r >= s.rows || r > groundAt(c, s.ground)) return;
  const i = (r * s.cols + c) * 4;
  s.grid[i] = glyph; s.grid[i + 1] = power; s.grid[i + 2] = col; s.grid[i + 3] = size;
}

export function falling(s, count, colors, { speed = 9, sway = 4, glyphs = [G.FULL], big = 0 } = {}) {
  const H = s.ground + 6;
  for (let i = 0; i < count; i++) {
    const y = (hash(i, 21) * H + s.t * speed * (.6 + .8 * hash(i, 22))) % H, x = hash(i, 23) * s.cols + Math.sin(s.t * (.6 + hash(i, 24)) + i) * sway;
    const g = glyphs[i % glyphs.length], col = colors[i % colors.length], sz = 100 + 60 * hash(i, 25);
    dot(s, x, y, g, col, 235, sz);
    if (hash(i, 26) < big) { dot(s, x + 1, y, g, col, 235, sz); dot(s, x, y + 1, g, col, 235, sz * .8); }
  }
}

export function fireworks(s, channels = 3) {
  const cols = [C.GOLD, C.RED, C.PINK, C.LIGHT, C.GREEN];
  for (let k = 0; k < channels; k++) {
    const T = 2.7, u = s.t / T + k / channels, n = Math.floor(u), age = (u - n) * T;
    const x0 = s.wall * (.1 + .84 * hash(n, k, 31)), y0 = s.ground * (.14 + .3 * hash(n, k, 32)), size = s.z * (17 + 9 * hash(n, k, 33));
    const col = cols[Math.floor(hash(n, k, 34) * cols.length)];
    if (age < .5) { for (let j = 0; j < 5; j++) dot(s, x0, s.ground - (s.ground - y0) * age / .5 + j * 1.5, G.FULL, C.GOLD, 230 - j * 40, 120 - j * 15); continue; }
    const a = age - .5, r = size * (1 - Math.exp(-a * 3.2)), fade = Math.max(0, 1 - a / 2.1);
    for (let j = 0; j < 26; j++) for (let q = 0; q < 5; q++) {
      const th = j * Math.PI / 13 + hash(n, k), rr = r * (1 - q * .13) * (j % 2 ? 1 : .68);
      if (hash(j, q, Math.floor(s.t * 9)) < .25 * (1 - fade)) continue;
      dot(s, x0 + Math.cos(th) * rr, y0 + Math.sin(th) * rr + a * a * 2.4, G.FULL, j % 2 ? col : C.GOLD, 255 * Math.min(1, fade * 1.6) * (1 - q * .13), 156 - q * 20);
    }
  }
}
