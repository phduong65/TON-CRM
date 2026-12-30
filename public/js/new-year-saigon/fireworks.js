'use strict';
// Pháo hoa tính thẳng theo thời gian, bắn theo hồi: thưa, dồn dập, chữ số năm, liễu vàng, nghỉ.
(() => {
  const { SYM, COL, hash } = NY;
  const CYCLE = 26, RISE = 1.1, YEAR_AT = 14.2, YEAR_LIFE = 5.2;
  const PAIRS = [['fGold', 'fRed'], ['fCyan', 'fWhite'], ['fRed', 'fGold'], ['fPink', 'fWhite'], ['fGold', 'fWhite'], ['fBlue', 'fGold'], ['fOrange', 'fGold'], ['fGreen', 'fWhite']];
  const LIFE = { cuc: 2.2, tia: 2.7, lieu: 3.8, mai: 2.6, sao: 2.6, doi: 2.4 };
  const GLYPHS = {
    2: ['01110', '10001', '00001', '00110', '01000', '10000', '11111'],
    0: ['01110', '10001', '10001', '10001', '10001', '10001', '01110'],
    1: ['00100', '01100', '00100', '00100', '00100', '00100', '01110'],
    3: ['11110', '00001', '00001', '01110', '00001', '00001', '11110'],
    4: ['00010', '00110', '01010', '10010', '11111', '00010', '00010'],
    5: ['11111', '10000', '11110', '00001', '00001', '10001', '01110'],
    6: ['01110', '10000', '10000', '11110', '10001', '10001', '01110'],
    7: ['11111', '00001', '00010', '00010', '00100', '00100', '00100'],
    8: ['01110', '10001', '10001', '01110', '10001', '10001', '01110'],
    9: ['01110', '10001', '10001', '01111', '00001', '00001', '01110']
  };

  function plot(g, x, y, sym, alpha, color, size = 255) {
    x = Math.round(x); y = Math.round(y);
    if (x < 0 || y < 0 || x >= g.cols || y >= g.rows || alpha < 10) return;
    const i = (y * g.cols + x) * 4;
    if (g.data[i] && g.data[i + 1] > alpha) return;
    g.data[i] = sym; g.data[i + 1] = alpha; g.data[i + 2] = color; g.data[i + 3] = size;
  }

  // Lịch bắn của một vòng, vị trí theo tỉ lệ khung
  const program = [];
  const add = (t, x, y, r, type, pair) => program.push({ t, x, y, r, type, pair });
  [[0.4, 0.3, 0.3, 0.2, 'tia', 0], [1.7, 0.58, 0.2, 0.17, 'doi', 1], [2.9, 0.14, 0.38, 0.16, 'mai', 0], [4.1, 0.74, 0.28, 0.2, 'cuc', 2],
    [5.4, 0.42, 0.22, 0.2, 'doi', 5], [6.5, 0.2, 0.2, 0.17, 'cuc', 3], [7.4, 0.62, 0.3, 0.17, 'sao', 0]].forEach((a) => add(...a));
  const mix = ['cuc', 'tia', 'doi', 'cuc', 'mai', 'doi', 'tia'];
  for (let i = 0; i < 13; i++) add(8.6 + i * 0.36, 0.08 + 0.84 * ((i * 0.382 + 0.1) % 1), 0.14 + 0.28 * hash(i, 51), 0.12 + 0.08 * hash(i, 52), mix[i % 7], [1, 0, 2, 3, 0, 5, 6, 7, 1, 4, 0, 2, 3][i]);
  add(15.8, 0.1, 0.5, 0.09, 'cuc', 2); add(16.8, 0.76, 0.42, 0.09, 'cuc', 1);
  [0.16, 0.38, 0.6, 0.82].forEach((x, i) => add(19.9 + i * 0.22, x, 0.2 + (i % 2) * 0.08, 0.23, 'lieu', 0));

  function direction(type, j, n, seed) {
    if (type === 'mai' || type === 'sao') {
      const ring = j % 5 === 0 ? 0.24 : j % 5 === 1 ? 0.72 : 1;
      const a = (j / n) * Math.PI * 2;
      const k = ((a / (Math.PI * 0.4)) % 1 + 1) % 1;     // vị trí trong một phần năm vòng
      let r;
      if (type === 'mai') r = 0.4 + 0.6 * Math.sqrt(Math.abs(Math.sin(k * Math.PI)));
      else {                                             // cạnh thẳng giữa đỉnh nhọn và góc lõm
        const q = Math.abs(k * 2 - 1), half = Math.PI / 5, th = (1 - q) * half, inner = 0.4;
        r = inner * Math.sin(half) / (inner * Math.sin(half - th) + Math.sin(th));
        r = Math.min(1, r);
      }
      return [Math.sin(a) * r * ring, -Math.cos(a) * r * ring, ring < 0.5];
    }
    const inner = type === 'doi' && j % 3 === 0;         // quả cầu 3 chiều chiếu lên màn hình
    const z = 1 - 2 * (j + 0.5) / n, phi = j * 2.399963 + seed, s = Math.sqrt(1 - z * z);
    const speed = (inner ? 0.48 : 1) * (0.86 + 0.2 * hash(seed, j));
    const x = Math.cos(phi) * s, y = Math.sin(phi) * s, tilt = seed % 3;
    return [(x * Math.cos(tilt) - z * Math.sin(tilt)) * speed, y * speed, inner];
  }

  function shell(g, s, age, power) {
    if (age < -RISE) return;
    if (age < 0) {
      for (let i = 0; i < 9; i++) {                      // vệt bay lên, thon dần
        const q = 1 + age / RISE - i * 0.022;
        if (q < 0) break;
        const y = g.ground - 8 + (s.y - g.ground + 8) * (1 - (1 - q) ** 2);
        plot(g, s.x + (1 - q) * s.sway, y, i < 2 ? SYM.big : SYM.dot, (230 - i * 24) * power, i < 2 ? COL.fWhite : COL.fGold, i < 4 ? 210 : 255);
      }
      return;
    }
    const life = LIFE[s.type];
    if (age > life) return;
    const long = s.type === 'tia' || s.type === 'lieu';
    const shaped = s.type === 'mai' || s.type === 'sao';
    const n = Math.round((shaped ? 7 : long ? 5.2 : 7.5) * s.r + 60);
    const gravity = (s.type === 'lieu' ? 0.13 : shaped ? 0.035 : 0.08) * s.r;
    const drag = s.type === 'lieu' ? 2 : 2.7;
    const steps = s.type === 'lieu' ? 13 : long ? 10 : shaped ? 3 : 6;
    const k = age / life;
    const fade = power * (k < 0.55 ? 1 : ((1 - k) / 0.45) ** 1.2);
    const tick = Math.floor(age * 14);
    for (let j = 0; j < n; j++) {
      const [dx, dy, inner] = direction(s.type, j, n, s.seed);
      const dying = k > 0.55 && hash(j + tick * 7, s.seed) < 0.3;   // tàn nhấp nháy
      const color = age < 0.09 ? COL.fWhite : long && k > 0.25 ? COL.fGold : inner ? s.c2 : s.c1;
      for (let m = 0; m < steps; m++) {
        const t = age - m * (long ? 0.075 : 0.05);
        if (t < 0) break;
        const d = s.r * (1 - Math.exp(-drag * t));
        const a = 255 * fade * (1 - m / steps) ** (long ? 1 : 1.5) * (dying && !m ? 0.25 : 1);
        const sym = m === 0 ? (k > 0.6 ? SYM.plus : SYM.big) : m < steps * 0.45 ? SYM.solid : SYM.dot;
        plot(g, s.x + dx * d, s.y + dy * d + gravity * t * t, sym, a, color, m === 0 ? 255 : 225);
      }
    }
    if (age < 0.14) {
      const r = 3 * (1 - age / 0.14) + 1;
      for (let a = -4; a <= 4; a++) for (let b = -4; b <= 4; b++) if (a * a + b * b < r * r) plot(g, s.x + a, s.y + b, SYM.big, 255 * power, COL.fWhite);
    }
  }

  // Chữ số năm (g.year) là các đốm lửa rời, bung ra từ một điểm rồi rơi thành tàn
  function year(g, age, power) {
    if (age < 0 || age > YEAR_LIFE) return;
    const step = Math.max(2, Math.min(4, Math.round(Math.min(g.cols * 0.44 / 46, g.ground * 0.3 / 14))));
    const tight = g.cols < 240;
    const cx = g.cols * (tight ? 0.5 : 0.4), cy = g.ground * (tight ? 0.36 : 0.27);
    const open = 1 - Math.exp(-4.2 * age), drop = Math.max(0, age - 3.3);
    const fade = power * Math.max(0, 1 - drop / 1.8);
    g.year.split('').forEach((digit, d) => GLYPHS[digit].forEach((row, r) => [...row].forEach((bit, c) => {
      if (bit !== '1') return;
      for (let q = 0; q < 4; q++) {
        const id = d * 997 + r * 97 + c * 13 + q;
        const x = ((d * 6 + c) * 2 + (q & 1) - 22.5) * step, y = (r * 2 + (q >> 1) - 6.5) * step;
        const glint = hash(id, Math.floor(age * 9)) < 0.16;
        for (let m = 0; m < 3; m++) {
          const o = m ? 1 - Math.exp(-4.2 * Math.max(0, age - m * 0.06)) : open;
          const fy = drop * drop * step * (2 + 4 * hash(id, 3)) - (m && drop ? m : 0);
          if (!m && step > 2) for (const [a, b] of [[1, 0], [0, 1]]) plot(g, cx + x * o + a, cy + y * o + fy + b, SYM.solid, 150 * fade, COL.fOrange);
          plot(g, cx + x * o, cy + y * o + fy, m ? SYM.dot : glint ? SYM.plus : SYM.big, (m ? 110 : 255) * fade, glint ? COL.fWhite : COL.fGold);
        }
      }
    })));
  }

  // Trả về các chớp sáng để shader hắt lên trời, nhà và sông
  function drawFireworks(g, t, power, extra) {
    const flashes = [], unit = Math.min(g.cols * 0.62, g.ground) * 1.12;
    const run = (s, age, p) => {
      shell(g, s, age, p);
      if (age >= 0 && age < 1.8) flashes.push([s.x, s.y, Math.exp(-age * 2.4) * Math.min(1, s.r / 30) * p, s.c1]);
    };
    const cycle = Math.floor(t / CYCLE);
    for (const c of [cycle - 1, cycle]) {
      if (c < 0) continue;
      program.forEach((p, i) => {
        const age = t - c * CYCLE - p.t;
        if (age < -RISE || age > 4) return;
        const pair = PAIRS[(p.pair + (p.type === 'cuc' || p.type === 'doi' ? c * 3 : 0)) % PAIRS.length];
        const x = (c % 2 && p.type !== 'lieu' ? 1 - p.x : p.x) * g.cols;
        const gold = p.type === 'mai' || p.type === 'sao';
        run({ x, y: p.y * g.ground, r: p.r * unit, type: p.type, seed: i * 17 + c, sway: 8 * (hash(i, c) - 0.5), c1: COL[gold ? 'fGold' : pair[0]], c2: COL[p.type === 'mai' ? 'fRed' : pair[1]] }, age, power);
      });
      const age = t - c * CYCLE - YEAR_AT;
      year(g, age, power);
      if (age >= 0 && age < 4.5) flashes.push([g.cols * 0.4, g.ground * 0.27, 0.45 * Math.min(1, age * 4) * Math.max(0, 1 - age / 4.5) * power, COL.fGold]);
    }
    for (const s of extra) run(s, t - s.t0, 1);
    return flashes.sort((a, b) => b[2] - a[2]).slice(0, 6);
  }

  const TYPES = ['cuc', 'doi', 'tia', 'mai', 'sao'];
  function userShell(g, x, y, t, k) {
    const pair = PAIRS[k % PAIRS.length], type = TYPES[k % TYPES.length];
    return { x, y, t0: t, r: Math.min(g.cols * 0.62, g.ground) * 0.17, type, seed: k * 29 + 5, sway: 0, c1: COL[type === 'mai' || type === 'sao' ? 'fGold' : pair[0]], c2: COL[type === 'mai' ? 'fRed' : pair[1]] };
  }

  Object.assign(NY, { plot, drawFireworks, userShell });
})();
