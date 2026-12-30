'use strict';
// Bảng màu, ký hiệu và 7 địa danh. Toạ độ: u = lệch ngang so với tâm, h = cao từ mặt đất (đơn vị ô).
window.NY = window.NY || {};
(() => {
  const SYM = { none: 0, dot: 1, ring0: 2, ring: 3, ringCore: 4, box: 5, boxCore: 6, solid: 7, cross: 8, plus: 9, big: 10 };
  // Chỉ số dưới 20: vật thể được pháo hoa hắt sáng. Từ 20: bản thân pháo hoa.
  const HEX = {
    cream: 'F7E7BD', creamMid: 'CDB583', creamDark: '8A744E', gold: 'F4C977', goldDeep: 'C99A42',
    lamp: 'FFDF96', tile: 'CC6C3C', tileDark: '8E4526', brick: 'BC5F42', brickDark: '7A3829',
    silver: 'C3CDDD', silverDark: '6E7C98', glass: '3E6DB4', glassDark: '2A4C8C', glassLight: '9CC3EE',
    ink: '0A1230', red: 'DE3F3D', shutter: '4A7A62', tree: '1D4638', far: '1E3567',
    fGold: 'FFC457', fRed: 'FF6260', fOrange: 'FFA250', fPink: 'FF9CC4', fCyan: '86E1FF', fGreen: 'A5EE9F', fWhite: 'FFFFFF', fBlue: '8FAEFF'
  };
  const COL = Object.fromEntries(Object.keys(HEX).map((k, i) => [k, i]));
  const PALETTE = new Float32Array(Object.values(HEX).flatMap((h) => [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16) / 255)));
  const hash = (a, b = 0) => {
    let h = Math.imul(a | 0, 374761393) ^ Math.imul(b | 0, 668265263);
    h = Math.imul(h ^ (h >>> 13), 1274126177);
    return ((h ^ (h >>> 16)) >>> 0) / 4294967296;
  };

  // Bút vẽ: lệnh sau đè lệnh trước
  function brush(buf, width, ground, cx) {
    const set = (u, h, color, alpha = 255 - h * 0.9, sym = SYM.big) => {
      const x = Math.round(cx + u), y = ground - 1 - Math.round(h);
      if (x < 0 || x >= width || y < 0 || y >= ground) return;
      const i = (y * width + x) * 4;
      buf[i] = sym; buf[i + 1] = alpha; buf[i + 2] = COL[color]; buf[i + 3] = 255;
    };
    const rect = (u0, u1, h0, h1, color, alpha, sym) => {
      for (let u = u0; u <= u1; u++) for (let h = h0; h <= h1; h++) set(u, h, color, alpha, sym);
    };
    // Hình thang: nửa rộng a ở đáy thu về b ở đỉnh
    const trap = (c, a, b, h0, h1, color, edge) => {
      for (let h = h0; h <= h1; h++) {
        const half = Math.round(a + (b - a) * (h - h0) / Math.max(1, h1 - h0));
        for (let u = -half; u <= half; u++) set(c + u, h, edge && Math.abs(u) === half ? edge : color);
      }
    };
    const arch = (c, half, h0, h1, color, alpha) => {
      for (let u = -half; u <= half; u++) {
        const top = h1 - Math.round(half - Math.sqrt(Math.max(0, half * half - u * u * 0.85)));
        for (let h = h0; h <= top; h++) set(c + u, h, color, alpha);
      }
    };
    const disc = (c, h0, r, color) => {
      for (let u = -Math.ceil(r); u <= r; u++) for (let h = -Math.ceil(r); h <= r; h++) if (u * u + h * h <= r * r) set(c + u, h0 + h, color, 255);
    };
    return { set, rect, trap, arch, disc };
  }
  const both = (fn) => { fn(-1); fn(1); };
  const span = (s, a, b) => (s > 0 ? [a, b] : [-b, -a]);

  function benThanh({ set, rect, trap, arch, disc }) {
    both((s) => {
      rect(...span(s, 12, 24), 12, 15, 'tileDark');
      rect(...span(s, 12, 24), 0, 11, 'creamMid');
      rect(...span(s, 12, 24), 11, 12, 'tile');
      for (const c of [15, 20]) { arch(s * c, 2, 0, 7, 'ink'); rect(s * c - 1, s * c + 1, 2, 3, 'glass'); }
    });
    rect(-12, 12, 0, 16, 'cream');                       // khối cổng
    rect(-12, 12, 16, 17, 'creamMid');
    both((s) => { rect(...span(s, 7, 10), 0, 4, 'creamDark'); rect(...span(s, 7, 10), 11, 12, 'creamDark'); });
    arch(0, 5, 0, 12, 'creamMid');
    arch(0, 4, 0, 11, 'ink');
    rect(-3, 3, 0, 3, 'lamp', 230);
    trap(0, 7, 6, 18, 33, 'cream', 'creamMid');          // tháp đồng hồ
    for (let u = -9; u <= 9; u++) if ((u + 10) % 4) set(u, 19, 'red', 255); // hàng chữ trên cổng
    disc(0, 26, 3.7, 'creamDark'); disc(0, 26, 2.9, 'fWhite');
    set(0, 26, 'ink', 255); set(0, 27, 'ink', 255); set(1, 26, 'ink', 255); set(0, 28, 'ink', 255);
    rect(-4, 4, 32, 32, 'creamDark');
    trap(0, 10, 4, 34, 38, 'tile', 'tileDark');          // mái thấp chìa rộng
    rect(-10, 10, 34, 34, 'tileDark');
    rect(-1, 1, 39, 39, 'tile'); rect(0, 0, 40, 43, 'silver');
  }

  function ducBa({ set, rect, trap, arch, disc }) {
    rect(-6, 6, 0, 25, 'brick');                         // gian giữa
    trap(0, 6, 0, 26, 33, 'brick', 'cream');
    disc(0, 20, 3.6, 'cream'); disc(0, 20, 2.6, 'glassDark'); set(0, 20, 'lamp', 255);
    for (const [a, b] of [[1, 0], [-1, 0], [0, 1], [0, -1]]) set(a * 2, 20 + b * 2, 'lamp', 255);
    rect(-6, 6, 13, 13, 'creamMid');
    arch(0, 3, 0, 9, 'cream'); arch(0, 2, 0, 8, 'ink'); rect(-1, 1, 0, 4, 'lamp', 235);
    both((s) => {
      const c = s * 11;
      rect(c - 4, c + 4, 0, 37, 'brick');
      rect(c + s * 4, c + s * 4, 0, 37, 'brickDark'); rect(c - s * 4, c - s * 4, 14, 37, 'brickDark');
      for (const h of [13, 23, 37]) rect(c - 4, c + 4, h, h, 'cream');
      arch(c, 2, 0, 7, 'cream'); arch(c, 1, 0, 6, 'ink');
      for (const w of [-2, 2]) { rect(c + w - (w > 0 ? 1 : 0), c + w + (w < 0 ? 1 : 0), 26, 34, 'ink'); rect(c + w, c + w, 26, 33, 'lamp', 190); }
      disc(c, 18, 1.5, 'ink');
      for (const w of [-4, 4]) rect(c + w, c + w, 38, 41, 'silver');   // tháp nhỏ ở góc
      trap(c, 3, 0, 38, 56, 'silver', 'silverDark');     // chóp kẽm xám bạc
      rect(c, c, 57, 62, 'cream', 255); rect(c - 1, c + 1, 60, 60, 'cream', 255);
    });
  }

  function buuDien({ set, rect, arch, disc }) {
    both((s) => {
      rect(...span(s, 10, 31), 0, 17, 'gold');
      rect(...span(s, 10, 31), 8, 9, 'cream'); rect(...span(s, 10, 32), 18, 18, 'cream'); rect(...span(s, 10, 31), 19, 19, 'goldDeep');
      for (const c of [13, 17, 21, 25, 29]) {            // dãy cửa vòm cánh chớp xanh
        arch(s * c, 1, 10, 15, 'shutter'); set(s * c, 13, 'lamp', 255); set(s * c, 12, 'lamp', 255);
        rect(s * c - 1, s * c + 1, 1, 6, 'shutter'); rect(s * c, s * c, 2, 5, 'lamp', 230);
      }
    });
    rect(-10, 10, 0, 24, 'gold');                        // khối giữa mái bằng
    both((s) => { rect(...span(s, 9, 10), 0, 24, 'cream'); rect(...span(s, 7, 7), 2, 21, 'goldDeep'); });
    rect(-11, 11, 23, 24, 'cream'); rect(-9, 9, 25, 26, 'goldDeep'); rect(-10, 10, 27, 27, 'cream');
    arch(0, 6, 0, 15, 'cream'); arch(0, 5, 0, 14, 'shutter');
    for (let a = 0; a <= 6; a++) for (let r = 1; r <= 4; r++) set(Math.cos(a * Math.PI / 6) * r, 9 + Math.sin(a * Math.PI / 6) * r, 'lamp', 240);
    rect(-5, 5, 7, 8, 'cream'); rect(-3, 3, 0, 5, 'ink'); rect(-1, 1, 0, 4, 'lamp', 235);
    disc(0, 19, 2.3, 'cream'); disc(0, 19, 1.2, 'fWhite'); set(0, 19, 'ink', 255);
    for (let h = 28; h <= 46; h++) {                     // cột ăng-ten đỏ trắng
      const c = Math.floor((h - 28) / 3) % 2 ? 'cream' : 'red';
      if (h < 38) { set(-1, h, c, 220); set(1, h, c, 220); if (h % 2) set(0, h, c, 220); } else set(0, h, c, 230);
    }
  }

  function uyBan({ set, rect, trap, arch, disc }) {
    both((s) => {
      rect(...span(s, 18, 33), 0, 13, 'cream');          // cánh dài, thấp
      rect(...span(s, 18, 33), 7, 7, 'creamMid'); rect(...span(s, 18, 33), 13, 13, 'creamMid');
      rect(...span(s, 19, 33), 14, 15, 'tile'); rect(...span(s, 20, 32), 16, 16, 'tileDark');
      for (const c of [20, 24, 28, 32]) { arch(s * c, 1, 0, 5, 'creamDark'); set(s * c, 2, 'lamp', 255); set(s * c, 3, 'lamp', 255); arch(s * c, 1, 9, 12, 'creamDark'); set(s * c, 10, 'lamp', 255); }
      const c = s * 13;                                  // khối góc mái ngói cam
      rect(c - 5, c + 5, 0, 20, 'cream'); rect(c - 6, c + 6, 20, 21, 'creamMid'); rect(c - 5, c + 5, 8, 8, 'creamMid');
      arch(c, 3, 10, 18, 'creamDark'); arch(c, 2, 10, 17, 'lamp', 215); rect(c, c, 10, 16, 'creamDark');
      arch(c, 2, 0, 6, 'creamDark'); rect(c - 1, c + 1, 0, 4, 'lamp', 215);
      trap(c, 5, 3, 22, 29, 'tile', 'tileDark'); rect(c - 3, c + 3, 30, 30, 'cream');
      set(c - 3, 31, 'cream'); set(c + 3, 31, 'cream');
    });
    rect(-7, 7, 0, 21, 'cream'); rect(-7, 7, 8, 8, 'creamMid'); rect(-7, 7, 20, 20, 'creamMid');
    for (const c of [-5, 0, 5]) { arch(c, 1, 0, 6, 'creamDark'); set(c, 2, 'lamp', 255); set(c, 3, 'lamp', 255); arch(c, 1, 10, 17, 'creamDark'); rect(c, c, 11, 15, 'lamp', 235); }
    trap(0, 7, 1, 22, 27, 'cream', 'creamMid'); disc(0, 24, 1.2, 'goldDeep');
    rect(-3, 3, 26, 33, 'cream'); rect(-4, 4, 34, 34, 'creamMid');   // tháp chuông mảnh, nhiều tầng
    disc(0, 30, 2, 'creamDark'); disc(0, 30, 1.2, 'fWhite');
    rect(-2, 2, 35, 41, 'cream'); rect(0, 0, 36, 40, 'ink'); rect(-3, 3, 42, 42, 'creamMid');
    trap(0, 2, 0, 43, 47, 'cream', 'creamMid');
    rect(0, 0, 48, 55, 'silver', 255); rect(1, 9, 50, 55, 'red', 255);   // cờ đỏ sao vàng
    for (const [u, h] of [[5, 54], [3, 53], [4, 53], [5, 53], [6, 53], [7, 53], [4, 52], [5, 52], [6, 52], [4, 51], [6, 51]]) set(u, h, 'fGold', 255);
  }

  function bitexco({ set, rect }) {
    const top = 72, wide = 27;                           // búp sen: một bên cong hơn, đỉnh vát
    const left = (h) => (h < wide ? -8 + 2.5 * ((wide - h) / wide) ** 2 : -8 + 9 * ((h - wide) / (top - wide)) ** 2);
    const right = (h) => (h < wide ? 8 - 1.5 * ((wide - h) / wide) ** 2 : 8 - 4 * ((h - wide) / (top - wide)) ** 1.8);
    for (let h = 0; h < top; h++) {
      const a = Math.round(left(h)), b = Math.round(right(h));
      const fold = Math.round(a + (b - a) * (0.36 + 0.22 * h / top)); // nếp gấp chạy lên đỉnh
      for (let u = a; u <= b; u++) {
        if (h > top - 2 - (b - u) * 1.6) continue;
        const face = u < fold ? 'glassDark' : 'glass';
        const lit = h % 3 === 1 && hash(u, h + 5) < 0.42;
        const band = h % 9 === 4 && !lit;
        set(u, h, u === a || u === b || u === fold || band ? 'glassLight' : lit ? 'lamp' : face, band ? 120 : lit ? 215 : 245);
      }
    }
    rect(4, 15, 53, 53, 'silver', 255); rect(5, 13, 52, 52, 'silverDark', 255); rect(6, 10, 51, 51, 'silverDark', 230); // đĩa đỗ trực thăng
    for (const u of [6, 9, 12, 15]) set(u, 54, 'red', 235);
  }

  function landmark81({ set, rect }) {
    const tubes = [[-9, 40], [9, 45], [-6, 67], [6, 73], [-3, 92], [3, 98], [0, 111]]; // bó ống vuông, thu dần về giữa
    for (const [c, top] of tubes) {
      for (let h = 0; h < top; h++) {
        for (let u = -1; u <= 1; u++) {
          const crown = h > top - 3, glow = Math.max(0, 1 - (top - h) / 14); // đèn rọi gần đỉnh mỗi ống
          const lit = u >= 0 && h % 2 === 0 && hash(c + u, h) < 0.3 + glow * 0.7;
          set(c + u, h, crown || lit ? 'lamp' : u === -1 ? 'glassDark' : 'glass', crown ? 255 : lit ? 205 : 250);
        }
      }
    }
    rect(-1, 1, 111, 114, 'silver', 255);
    for (let h = 115; h <= 128; h++) set(0, h, 'silver', 255);
  }

  // Trụ cong trắng, dây dài một bên và ngắn một bên
  function cauBaSon({ set, rect }) {
    const deck = 8, top = 60;
    const axis = (h) => 15 * (h / top) ** 1.9;
    const cable = (h, end) => {
      const x0 = axis(h), n = Math.ceil(Math.hypot(end - x0, h - deck) * 1.2);
      for (let i = 0; i <= n; i++) set(x0 + (end - x0) * i / n, h + (deck - h) * i / n, 'silver', 150, SYM.solid);
    };
    for (let i = 0; i < 8; i++) cable(22 + i * 5.1, -5 - i * 3.5);
    for (let i = 0; i < 4; i++) cable(46 + i * 4, 34 + i * 5);
    for (const u of [-28, 40, 80, 120]) rect(u, u + 1, 0, deck, 'silverDark');
    for (let h = 0; h <= top; h++) {
      const half = 3.1 * (1 - h / top) + 0.5;
      for (let u = Math.round(axis(h) - half); u <= Math.round(axis(h) + half); u++) set(u, h, u > axis(h) + half * 0.35 && h < top - 8 ? 'silver' : 'fWhite', 255);
    }
  }

  const WORLD = 300;
  const PLACES = [
    { name: 'Chợ Bến Thành', x: 26, draw: benThanh }, { name: 'Nhà thờ Đức Bà', x: 68, draw: ducBa },
    { name: 'Bưu điện Thành phố', x: 117, draw: buuDien }, { name: 'UBND Thành phố', x: 184, draw: uyBan },
    { name: 'Bitexco', x: 150, draw: bitexco, back: true }, { name: 'Landmark 81', x: 281, draw: landmark81, back: true },
    { name: 'Cầu Ba Son', x: 247, draw: cauBaSon }
  ];

  function buildSkyline(width, ground) {
    const buf = new Uint8Array(width * ground * 4);
    const off = Math.round((width - WORLD) / 2);
    const world = brush(buf, width, ground, off);
    for (let x = -off; x < width - off; x++) {           // phố xa, chìm trong nền
      for (const [w, seed, min, extra] of [[11, 7, 12, 30], [8, 31, 5, 18]]) {
        const b = Math.floor(x / w), top = min + hash(b, seed) * extra;
        if (((x % w) + w) % w === w - 1) continue;
        for (let h = 0; h < top; h++) {
          const lit = hash(x, h * 31 + seed) < 0.1 && h % 2;
          world.set(x, h, lit ? 'gold' : 'far', lit ? 130 : seed === 7 ? 120 : 190);
        }
      }
    }
    const order = [...PLACES].sort((a, b) => (b.back ? 1 : 0) - (a.back ? 1 : 0));
    for (const p of order) p.draw(brush(buf, width, ground, off + p.x));
    const clump = (x, r) => {
      for (let u = -r; u <= r; u++) for (let h = 0; h <= r * 1.5; h++) {
        if (u * u + (h - r * 0.7) ** 2 <= r * r * (0.8 + 0.4 * hash(x + u, h))) world.set(x + u, h, 'tree', hash(x + u, h + 3) < 0.3 ? 170 : 245);
      }
    };
    for (const x of [-9, -2, 51, 85, 149, 219]) clump(x, 4);
    for (let x = -off; x < 0; x += 7) clump(x, 4);
    for (let x = 262; x < width - off; x += 5) clump(x, 2);
    return { buf, off };
  }

  Object.assign(NY, { SYM, COL, PALETTE, HEX, hash, WORLD, PLACES, buildSkyline });
})();
