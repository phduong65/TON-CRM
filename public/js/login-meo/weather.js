// Mưa, tia nước bắn và sấm chớp, vẽ thẳng vào lưới. Mọi thứ là hàm của t.
import { C, G, hash } from './looks.js';
import { groundAt } from './sky.js';

const EVERY = 5.2; // giây giữa hai lần chớp

function cell(s, x, y, glyph, color, power, size) {
  const c = Math.floor(x), r = Math.floor(y);
  if (c < 0 || r < 0 || c >= s.cols || r >= s.rows) return;
  const i = (r * s.cols + c) * 4;
  s.grid[i] = glyph; s.grid[i + 1] = power; s.grid[i + 2] = color; s.grid[i + 3] = size;
}

// Độ sáng của ánh chớp: loé một lần rồi tắt dần, không nháy liên tục.
export function flashAt(t, storm) {
  if (storm < .5) return 0;
  const n = Math.floor(t / EVERY), age = t - n * EVERY - .6;
  return hash(n, 91) < .2 || age < 0 ? 0 : Math.exp(-age * 4.5);
}

export function paintBolt(s, storm) {
  const n = Math.floor(s.t / EVERY), age = s.t - n * EVERY - .6;
  if (storm < .5 || hash(n, 91) < .2 || age < 0 || age > .42) return;
  const end = s.ground * (.62 + .25 * hash(n, 92)), power = 255 * (1 - age / .6);
  let x = s.wall * (.08 + .84 * hash(n, 93));
  const branch = Math.floor(end * (.35 + .2 * hash(n, 94)));
  let bx = 0;
  for (let y = 2; y < end; y++) {
    const step = Math.floor(y / 3), lean = hash(n, step, 95) < .5 ? -1 : 1;
    x += lean * (.5 + .7 * hash(n, step, 96));
    cell(s, x, y, G.BIG, C.LIGHT, power, 150); cell(s, x + 1, y, G.FULL, C.MOON, power * .8, 120);
    if (y === branch) bx = x;
    if (y > branch && y < branch + end * .28) { bx += hash(n, 97) < .5 ? -1.1 : 1.1; cell(s, bx, y, G.FULL, C.LIGHT, power * .75, 110); }
  }
}

export function paintRain(s, rain) {
  if (rain < .03) return;
  const H = s.ground + 8, count = Math.round(s.cols * (.35 + 1.5 * rain)), wind = .16 + .16 * rain;
  for (let i = 0; i < count; i++) {
    const speed = 62 + 46 * hash(i, 61), run = s.t * speed + hash(i, 62) * H, lap = Math.floor(run / H), y = run % H;
    const x0 = hash(i, lap, 63) * (s.cols + H * wind), len = 2 + Math.floor((2 + 3 * rain) * hash(i, 64));
    for (let q = 0; q < len; q++) {
      const yy = y - q, x = x0 - yy * wind;
      if (yy < groundAt(x, s.ground)) cell(s, x, yy, G.FULL, C.LIGHT, 245 - q * 30, 104 - q * 8);
    }
  }
  // Nước bắn trên mặt đất.
  for (let i = 0; i < count * .35; i++) {
    const u = s.t * 2.6 + hash(i, 71), lap = Math.floor(u), k = u - lap, x = hash(i, lap, 72) * s.cols;
    if (k > .45) continue;
    const g = groundAt(x, s.ground) + hash(i, lap, 73) * 6, d = 1 + k * 4;
    cell(s, x - d, g - k * 2.5, G.FULL, C.MID, 200, 60); cell(s, x + d, g - k * 2.5, G.FULL, C.MID, 200, 60);
  }
}
