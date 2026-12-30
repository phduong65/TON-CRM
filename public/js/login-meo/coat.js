// Phủ chất liệu cho chủ thể: ô vuông trắng, to nhỏ theo mảng sáng trôi chậm; nét mặt là khoảng hở lộ nền.
import { C, G, TONE } from './looks.js';
import { SS } from './raster.js';
import { A, at } from './sky.js';

function put(grid, i, color, cover) {
  grid[i * 4] = G.FULL; grid[i * 4 + 1] = 255; grid[i * 4 + 2] = color;
  grid[i * 4 + 3] = Math.round(148 * (.35 + .65 * cover));
}

// Phủ lớp đạo cụ ngày lễ nằm sau chủ thể.
export function paintProps(grid, R) {
  const { gridCols: cols, gridRows: rows, tone } = R, full = SS * SS;
  for (let r = 0, i = 0; r < rows; r++) for (let c = 0; c < cols; c++, i++) {
    let n = 0, hue = 0;
    for (let k = 0; k < full; k++) {
      const v = tone[(r * SS + (k / SS | 0)) * R.cols + c * SS + k % SS];
      if (v >= 10) { n++; hue = v - 10; }
    }
    if (n) put(grid, i, hue, n / full);
  }
}

// solid = true chỉ dùng để duyệt dáng. mask nhận 1 ở những ô thuộc chủ thể.
export function paintCoat(grid, R, t, mask, solid = false) {
  const { gridCols: cols, gridRows: rows, tone } = R, full = SS * SS;
  for (let r = 0, i = 0; r < rows; r++) for (let c = 0; c < cols; c++, i++) {
    let light = 0, mid = 0, dark = 0, ink = 0, hue = 0;
    for (let k = 0; k < full; k++) {
      const v = tone[(r * SS + (k / SS | 0)) * R.cols + c * SS + k % SS];
      if (v >= 10) { ink++; hue = v - 10; } else if (v === TONE.LIGHT) light++; else if (v === TONE.MID) mid++; else if (v) dark++;
    }
    mask[i] = light + mid + dark + ink ? 1 : 0;
    if (!mask[i]) continue;
    if (ink * 2 >= full || (ink && !light && !mid)) { put(grid, i, hue, ink / full); continue; }
    const cover = (light + mid) / full;
    if (!cover) { grid[i * 4] = 0; continue; }
    const glow = Math.min(1, Math.max(0, (at(A, c * .8 - t * 5, (r * .9 | 0) + 64) - .32) * 2.9));
    const depth = mid > light ? .74 : 1;
    grid[i * 4] = solid ? G.SOLID : G.FULL;
    grid[i * 4 + 1] = mid > light ? 205 : 222 + glow * 33;
    grid[i * 4 + 2] = C.LIGHT;
    grid[i * 4 + 3] = Math.round(128 * (.98 + .24 * glow) * depth * (.35 + .65 * cover));
  }
}
