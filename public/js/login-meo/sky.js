// Mây, đồi và mặt đất vẽ bằng ký hiệu. Chỉ phụ thuộc toạ độ ô và thời gian.
import { C, G, hash } from './looks.js';

const NW = 256, NH = 128;
function noiseTile(seed) {
  const out = new Float32Array(NW * NH), ease = t => t * t * (3 - 2 * t);
  let total = 0;
  for (const [fx, fy, amp] of [[8, 8, 1], [16, 16, .5], [32, 32, .26], [64, 64, .13]]) {
    total += amp;
    for (let y = 0; y < NH; y++) for (let x = 0; x < NW; x++) {
      const u = x / NW * fx, v = y / NH * fy, i = Math.floor(u), j = Math.floor(v), a = ease(u - i), b = ease(v - j);
      const h = (p, q) => hash((i + p) % fx, (j + q) % fy, seed + fx);
      out[y * NW + x] += amp * ((h(0, 0) * (1 - a) + h(1, 0) * a) * (1 - b) + (h(0, 1) * (1 - a) + h(1, 1) * a) * b);
    }
  }
  return out.map(v => v / total);
}
export const A = noiseTile(11);
const B = noiseTile(47);
export function at(tile, x, y) {
  const i = Math.floor(x), f = x - i, r = ((y % NH) + NH) % NH, w = k => ((k % NW) + NW) % NW;
  return tile[r * NW + w(i)] * (1 - f) + tile[r * NW + w(i + 1)] * f;
}

export function groundAt(x, ground) { return ground + Math.sin(x * .045) * 1.2 + Math.sin(x * .017 + 2) * 1.4; }

export function paintSky(grid, cols, rows, t, { ground, wall, size }, { orb, night, day, cloud, rain }) {
  const mx = wall * orb.x, my = ground * orb.y, mr = (day ? 8.4 : 7) * size;
  const veil = Math.max(0, cloud - .55) * 1.4, sharp = .545 - .15 * cloud; // mây càng nhiều càng phủ rộng và che mặt trời
  const rays = day && cloud < .6 && rain < .03;
  for (let r = 0; r < rows; r++) {
    const jag = Math.floor(hash(r, 3) * 5) - 2;
    // Mây đậm ở giữa trời, thưa dần ở mép trên và sát chân trời.
    const band = Math.max(0, Math.sin(Math.PI * Math.min(1, (r + 4) / ground)));
    for (let c = 0; c < cols; c++) {
      const i = (r * cols + c) * 4, g = groundAt(c, ground);
      const far = g - 5 - 11 * at(A, c * .8 + 40, 20), moon = Math.hypot(c + .5 - mx, r + .5 - my) - mr;
      const v = at(A, (c + jag) * .62 + t * 1.5, r * 1.7 | 0) * .66 + at(B, (c + jag) * .9 + t * 3.1, (r * 2.3 | 0) + 31) * .34;
      let glyph = 0, power = 0, color = C.CLOUD, dim = 128;
      const k = Math.min(1, Math.max(0, (v - sharp) * 4.4) * (band + (1 - band) * veil));
      if (r >= g) {
        // Đồi gần: đặc ở sống đồi, tan dần xuống nền phẳng để chữ tiêu đề dễ đọc.
        const k = Math.max(0, 1 - (r - g) / (rows - ground) * 1.7) * (.62 + .6 * v);
        if (k > .12) { glyph = G.FULL; dim = 50 + k * 90; power = 70 + k * 130; color = C.GROUND; }
      } else if (moon < 0 && rain < .25) {
        // Trăng có vài vết lõm; mặt trời thì tròn đặc.
        const pit = !day && (Math.hypot(c - mx + 2 * size, r - my - size) < 1.7 * size || Math.hypot(c - mx - 2.6 * size, r - my + 2 * size) < 1.2 * size);
        glyph = G.FULL; dim = (pit ? 96 : 152) - 74 * k * Math.min(1, veil * 1.6); power = 255 - 90 * k * Math.min(1, veil * 1.6); color = C.MOON;
      } else {
        const reach = moon / size, halo = (1 - reach / 9) * (1 - veil * .7) * (rain < .25 ? 1 : .35);
        if (k > .08) { glyph = G.FULL; dim = 40 + k * 92; power = 60 + k * 170; }
        if (r >= far && k < .4) { glyph = G.FULL; dim = 66; power = 96; }
        if (!glyph && night > .1 && hash(c, r, 5) > .9955) {
          const w = .5 + .5 * Math.sin(t * (1 + 2 * hash(c, r, 6)) + c); // sao nhấp nháy
          glyph = w > .75 ? G.PLUS : G.FULL; dim = w > .75 ? 120 : 44; power = 255 * night * (.35 + .65 * w); color = C.LIGHT;
        }
        if (rays && reach > 3 && reach < 15 && Math.cos(Math.atan2(r - my, c - mx) * 12 + t * .5) > .7) {
          glyph = G.FULL; dim = 118 - reach * 4; power = 255 - reach * 9; color = C.MOON; // tia nắng quay chậm
        }
        if (halo > 0 && halo > k) { glyph = G.FULL; dim = 24 + halo * 80; power = 60 + halo * 170; color = C.MOON; }
      }
      grid[i] = glyph; grid[i + 1] = power; grid[i + 2] = color; grid[i + 3] = dim;
    }
  }
}
