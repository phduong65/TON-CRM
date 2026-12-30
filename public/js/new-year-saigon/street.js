'use strict';
// Đường phố, xe máy, người xem ở bến Bạch Đằng, tàu và bóng nước sông Sài Gòn.
(() => {
  const { SYM, COL, hash, plot } = NY;
  const ROAD = 7, RAMP = 214, RAMP_LEN = 20;
  const BIKE = ['..h...', '..bb..', '.bbbs.', '.kkkkl', 'w.kk.w'];
  const WATERBUS = [
    '.....yyyyyyyyyyyyyyyy.......', '....cccccccccccccccccc......', '....cggcggcggcggcggcgcc.....',
    '....cggcggcggcggcggcggcc....', 'yyyyyyyyyyyyyyyyyyyyyyyyyyy.', '.yyyyyyyyyyyyyyyyyyyyyyyyy..', '..dddddddddddddddddddddd....'
  ];
  const CRUISE = [
    '........r..................', '......lclclclclclclc.......', '......cccccccccccccc.......', '...lclclclclclclclclclc....',
    '...cgcgcgcgcgcgcgcgcgcc....', '.ccccccccccccccccccccccccc.', '..rrrrrrrrrrrrrrrrrrrrrrr..', '...dddddddddddddddddddd....'
  ];
  const INK = { h: 'cream', s: 'creamMid', k: 'silverDark', w: 'ink', l: 'lamp', y: 'gold', c: 'cream', g: 'glassDark', d: 'tileDark', r: 'red' };
  const SHIRTS = ['red', 'glassLight', 'gold', 'cream', 'tile', 'shutter'];

  const CROWD = ['silverDark', 'tileDark', 'shutter', 'glass', 'creamDark'];

  const smooth = (v) => { v = Math.min(1, Math.max(0, v)); return v * v * (3 - 2 * v); };
  const onBridge = (wx) => smooth((wx - RAMP) / RAMP_LEN);
  const put = (g, x, y, color, alpha = 255, sym = SYM.big) => {      // vẽ đè, không so độ sáng
    x = Math.round(x); y = Math.round(y);
    if (x < 0 || y < 0 || x >= g.cols || y >= g.rows) return;
    const i = (y * g.cols + x) * 4;
    g.data[i] = sym; g.data[i + 1] = alpha; g.data[i + 2] = COL[color]; g.data[i + 3] = 255;
  };
  const sprite = (g, art, x, y, flip, shirt) => art.forEach((row, r) => [...row].forEach((ch, c) => {
    if (ch !== '.') put(g, x + (flip ? row.length - 1 - c : c), y + r, ch === 'b' ? shirt : INK[ch]);
  }));

  function drawStreet(g, t, toWorld) {
    const { cols, ground } = g;
    for (let x = 0; x < cols; x++) {                                 // mặt đường nối liền mặt cầu
      const wx = x + toWorld, s = onBridge(wx), top = Math.round(ground - 9 * s), thick = s > 0.98 ? 2 : Math.round(ROAD * (1 - s) + 2 * s);
      for (let r = 0; r < thick; r++) put(g, x, top + r, r === 0 ? (s ? 'silver' : 'creamDark') : s > 0.98 ? 'silverDark' : 'ink');
      if (s > 0.98 && ((wx % 5) + 5) % 5 === 0) put(g, x, top, 'lamp');
      if (!s && ((wx % 8) + 8) % 8 < 3) put(g, x, top + 4, 'creamDark', 150);
    }
    const n = Math.ceil(cols / 17), run = cols + 24;
    for (let m = 0; m < n; m++) {                                    // xe máy hai chiều
      const dir = m % 2 ? 1 : -1;
      const x = (((hash(m, 21) * run * 3 + dir * t * (11 + 8 * hash(m, 22))) % run) + run) % run - 12;
      const s = onBridge(x + toWorld + 3);
      const y = Math.round(ground - 9 * s) - 5 + Math.round((dir > 0 ? 6 : 2) * (1 - s));
      sprite(g, BIKE, x, y, dir < 0, SHIRTS[m % SHIRTS.length]);
      for (let k = 1; k < 5; k++) plot(g, x + (dir > 0 ? 5 + k : -k), y + 3, SYM.solid, 150 - k * 32, COL.lamp, 200);
    }
    for (let x = 0; x < cols; x++) {                                 // người đứng xem, vài người giơ điện thoại
      const wx = x + toWorld;
      if (wx > RAMP - 2) break;
      const id = Math.floor(wx / 3), k = ((wx % 3) + 3) % 3, base = ground + ROAD + 3;
      put(g, x, base, 'silverDark'); put(g, x, base - 1, 'ink');
      if (hash(id, 77) < 0.3) continue;
      const tall = hash(id, 78) < 0.5 ? 1 : 0, sway = Math.sin(t * 1.6 + id) > 0.75 ? 1 : 0;
      if (k < 2) for (let r = 1; r < 3 + tall; r++) put(g, x, base - r, CROWD[Math.floor(hash(id, 80) * 5)], 190);
      if (k === 0) put(g, x, base - 3 - tall, 'creamMid', 225);
      if (k === 1 && hash(id, 79) < 0.22) { put(g, x, base - 4 - tall - sway, 'glassLight'); }
    }
  }

  function drawWater(g, t, toWorld) {
    const { cols, rows, ground, data } = g;
    for (let x = 0; x < cols; x++) {
      const wx = x + toWorld;
      const top = wx > RAMP - 2 ? ground : ground + ROAD + 4;
      for (let y = top; y < rows; y++) {
        const depth = y - top, i = (y * cols + x) * 4;
        const src = ground - 1 - Math.floor(depth * 1.55);
        const wave = Math.round(Math.sin(y * 0.8 - t * 2.1 + Math.sin(x * 0.07 + t * 0.6)) * (0.8 + depth * 0.045));
        const s = (Math.max(0, src) * cols + Math.min(cols - 1, Math.max(0, x + wave))) * 4;
        if (src >= 0 && data[s] && data[s + 2] !== COL.far && (y + Math.floor(hash(x >> 2, y) * 3)) % 4) {
          data[i] = SYM.solid; data[i + 1] = data[s + 1] * 0.62 * Math.max(0.2, 1 - depth / (rows - top) * 0.9);
          data[i + 2] = data[s + 2]; data[i + 3] = 235;
        } else if (hash((x + Math.floor(t * 3 + y)) >> 2, y * 3) < 0.035) {
          data[i] = SYM.solid; data[i + 1] = 70; data[i + 2] = COL.glass; data[i + 3] = 220;
        }
      }
    }
    const room = rows - ground - ROAD - 4;
    if (room < 16) return;
    const lap = cols + 60;
    sprite(g, WATERBUS, ((t * 5 + cols * 0.72) % lap) - 30, ground + ROAD + 4 + Math.floor(room * 0.22), false);
    if (room > 34) sprite(g, CRUISE, cols + 30 - ((t * 2.6 + cols * 0.75) % lap), ground + ROAD + 4 + Math.floor(room * 0.58), true);
  }

  Object.assign(NY, { drawStreet, drawWater });
})();
