// Cảnh vật Tết: cây mai treo bao lì xì, Landmark 81 và Bitexco. Đơn vị nhân cỡ cảnh, gốc ở mặt đất.
import { C, hash } from './looks.js';
import { blossom, onGround } from './props.js';

// Nhánh mai: [từ x, từ y, tới x, tới y, dày đầu, dày cuối]
const BRANCHES = [
  [0, 0, 1.4, -9, 1.7, 1.4], [1.4, -9, -.6, -18, 1.4, 1.1], [-.6, -18, 1.6, -29, 1.1, .6],
  [1.2, -10, 9, -17, 1, .7], [9, -17, 14, -25, .7, .4], [9, -17, 15.4, -17.6, .6, .35],
  [0, -15, -8, -21, .9, .6], [-8, -21, -13.4, -28, .6, .35], [-8, -21, -14.6, -20.4, .5, .3],
  [-.4, -20, 6.6, -28, .7, .4], [0, -22, -5.4, -31, .6, .35],
];
const FLOWERS = [
  [14, -25.4], [11.6, -21], [15.6, -17.6], [6.4, -14.6], [-13.4, -28.4], [-14.8, -20.4], [-10.4, -24.4], [-5, -18.6], [6.8, -28.4], [3.6, -24.2],
  [-5.6, -31.4], [-2.8, -26.4], [1.6, -30.6], [9.4, -26.4], [12.6, -15], [-8.6, -30], [-11.4, -17.6], [2.4, -19],
];
const ENVELOPES = [[13, -17.6, 5], [-13.2, -20.4, 4.4], [5, -26, 5.4], [-7.4, -20.6, 6.4]];

export function apricotTree(s, f, k, flip = 1) {
  const p = onGround(s, f, k), sway = y => Math.sin(s.t * 1.1 + f * 9) * .012 * y * y * .06;
  for (const [x0, y0, x1, y1, r0, r1] of BRANCHES) p.limb(x0 * flip + sway(y0), y0, r0, x1 * flip + sway(y1), y1, r1, C.BROWN);
  FLOWERS.forEach(([x, y], i) => blossom(p, x * flip + sway(y), y + Math.sin(s.t * 1.7 + i) * .15, 2.3 + .7 * hash(i, 41), C.GOLD, C.ORANGE));
  ENVELOPES.forEach(([x, y, drop], i) => {
    const swing = Math.sin(s.t * 1.6 + i * 1.9) * .9, cx = x * flip + sway(y) + swing, top = y + drop - 2;
    p.limb(x * flip + sway(y), y, .22, cx, top, .22, C.GOLD);
    p.poly([[cx - 1.9, top], [cx + 1.9, top], [cx + 1.9 + swing * .2, top + 5.6], [cx - 1.9 + swing * .2, top + 5.6]], C.RED);
    p.limb(cx - 1.6, top + 1.1, .25, cx + 1.6, top + 1.1, .25, C.GOLD); p.oval(cx + swing * .1, top + 3.3, .85, .85, C.GOLD);
  });
}

// Đèn cửa sổ: tối trời thì sáng nhiều, thỉnh thoảng đổi phòng.
function windows(s, p, seed, half, y0, y1) {
  for (let y = y0, r = 0; y < y1; y += 2.1, r++) for (let x = -half + 1, c = 0; x < half - .4; x += 1.9, c++) {
    if (hash(c + seed, r, Math.floor(s.t / 5 + hash(c, r, seed))) < .22 + .42 * s.night) p.limb(x, -y, .34, x, -y - .5, .34, C.GOLD);
  }
}

// Landmark 81: bó ống vuông giật cấp cao dần vào giữa, trên cùng là ngọn tháp nhọn.
export function landmark81(s, f, k) {
  const p = onGround(s, f, k), steps = [[7.4, 17], [6, 27], [4.7, 36], [3.3, 43.5], [2, 49]];
  for (const [w, h] of steps) p.poly([[-w, 2], [-w, -h], [w, -h], [w, 2]], C.NAVY);
  p.poly([[-1.4, -49], [0, -55], [1.4, -49]], C.NAVY); p.limb(0, -54, .4, 0, -61, .25, C.LIGHT);
  steps.forEach(([w, h], i) => { windows(s, p, i * 7 + 1, w, i ? steps[i - 1][1] + .8 : 1.5, h - 1); p.limb(-w, -h, .22, w, -h, .22, C.CLOUD); });
  if (Math.sin(s.t * 2.4) > 0) p.oval(0, -61.4, .7, .7, C.RED);
}

// Bitexco: thân cong như búp sen, sân đỗ trực thăng nhô ra một bên ở gần ba phần tư chiều cao.
export function bitexco(s, f, k) {
  const p = onGround(s, f, k), H = 42, half = y => 5.4 * (.72 + .5 * Math.sin(Math.min(1, y / 20) * 1.57)) * Math.pow(Math.max(0, 1 - (y / H) ** 2.6), .62);
  const lean = y => -1.6 * (y / H) ** 2, L = [], R = [];
  for (let y = 0; y <= H; y += 2) { L.push([lean(y) - half(y), -y]); R.unshift([lean(y) + half(y), -y]); }
  p.poly([[-3.9, 2], ...L, ...R, [3.9, 2]], C.NAVY);
  for (let y = 3; y < H - 5; y += 2.1) windows(s, p, y | 0, half(y) - .4, y, y + 1);
  p.poly([[0, -28.6], [9.8, -30.8], [9.8, -31.8], [0, -32]], C.CLOUD); p.oval(7, -31.7, 3.6, .8, C.LIGHT);
  p.limb(lean(H), -H + .6, .35, lean(H), -H - 4, .25, C.LIGHT);
}

// Dãy nhà thấp quanh hai toà tháp.
export function city(s) {
  for (let i = 0; i < 15; i++) {
    const f = (i + .5) / 15, h = 5 + 11 * hash(i, 51), w = 3.4 + 1.6 * hash(i, 52), p = onGround(s, f);
    p.poly([[-w, 2], [-w, -h], [w, -h], [w, 2]], C.HILL); windows(s, p, i + 20, w, 1.5, h - 1);
  }
}
