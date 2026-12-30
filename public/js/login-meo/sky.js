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

export function paintSky(grid, cols, rows, t, { ground, wall, size, moonAt = [.5, .19] }) {
  // Ngày thường trăng nằm giữa hai tai của icon mặt; ngày lễ dời đi hoặc bỏ để không chìm vào mũ.
  const mx = moonAt ? wall * moonAt[0] : -1e4, my = moonAt ? ground * moonAt[1] : 0, mr = 7.6 * size;
  for (let r = 0; r < rows; r++) {
    const jag = Math.floor(hash(r, 3) * 5) - 2;
    // Mây đậm ở giữa trời, thưa dần ở mép trên và sát chân trời.
    const band = Math.max(0, Math.sin(Math.PI * Math.min(1, (r + 4) / ground)));
    for (let c = 0; c < cols; c++) {
      const i = (r * cols + c) * 4, g = groundAt(c, ground);
      const far = g - 5 - 11 * at(A, c * .8 + 40, 20), moon = Math.hypot(c + .5 - mx, r + .5 - my) - mr;
      const v = at(A, (c + jag) * .62 + t * 1.5, r * 1.7 | 0) * .66 + at(B, (c + jag) * .9 + t * 3.1, (r * 2.3 | 0) + 31) * .34;
      let glyph = 0, power = 0, color = C.CLOUD, dim = 128;
      if (r >= g) {
        // Đồi gần: đặc ở sống đồi, tan dần xuống nền phẳng để chữ tiêu đề dễ đọc.
        const k = Math.max(0, 1 - (r - g) / (rows - ground) * 1.7) * (.62 + .6 * v);
        if (k > .12) { glyph = G.FULL; dim = 50 + k * 90; power = 70 + k * 130; }
      } else if (moon < 0) {
        glyph = G.FULL; dim = 152; power = 255; color = C.MOON;
      } else {
        const k = Math.min(1, Math.max(0, (v - .49) * 4.4) * band), halo = 1 - moon / (9 * size);
        if (k > .08) { glyph = G.FULL; dim = 40 + k * 92; power = 60 + k * 170; }
        if (r >= far && k < .4) { glyph = G.FULL; dim = 66; power = 96; }
        if (halo > 0 && halo > k) { glyph = G.FULL; dim = 24 + halo * 80; power = 60 + halo * 170; color = C.MOON; }
      }
      grid[i] = glyph; grid[i + 1] = power; grid[i + 2] = color; grid[i + 3] = dim;
    }
  }
}
