// Lớp chú thích kỹ thuật: khung bao, bốn góc, thước và nhãn 01/02/03. Số đo lấy từ hình đang vẽ.
const LAG = .08, CORNER = 15, PAD = 10;

export class Notes {
  constructor(canvas) { this.canvas = canvas; this.ctx = canvas.getContext('2d'); this.box = null; this.dirty = null; this.t = 0; this.speed = 0; }

  resize() {
    const k = this.k = Math.min(2, devicePixelRatio || 1);
    this.w = this.canvas.clientWidth; this.h = this.canvas.clientHeight;
    this.canvas.width = Math.round(this.w * k); this.canvas.height = Math.round(this.h * k);
    this.ctx.setTransform(k, 0, 0, k, 0, 0); this.box = this.dirty = null;
  }

  clear() {
    if (this.dirty) this.ctx.clearRect(...this.dirty);
    this.dirty = null;
  }

  // Bao quanh các ô đang thuộc chủ thể: trái, trên, phải, dưới và điểm cao nhất, trước nhất, sau nhất.
  static measure(mask, cols, rows, wall) {
    let l = cols, r = -1, top = rows, bottom = -1, topAt = 0, rightAt = 0, leftAt = 0;
    for (let y = 0, i = 0; y < rows; y++) for (let x = 0; x < cols; x++, i++) {
      if (!mask[i] || x >= wall) continue;
      if (y < top) { top = y; topAt = x; }
      if (x < l) { l = x; leftAt = y; }
      if (x > r) { r = x; rightAt = y; }
      bottom = y;
    }
    return r < 0 ? null : [l, top, r + 1, bottom + 1, topAt, rightAt, leftAt];
  }

  draw(player) {
    const { renderer: v, stage, mask, t, subject } = player, now = Notes.measure(mask, v.cols, v.rows, stage.wall), dt = t - this.t;
    this.clear();
    this.tag = `rgb(${player.sky.base.map(a => Math.round(a * 140)).join(' ')})`;
    const jump = !this.box || !now || dt <= 0 || dt > .2, k = jump ? 1 : 1 - Math.exp(-dt / LAG);
    this.speed = jump ? 0 : this.speed + ((subject.x - this.x) / dt - this.speed) * k;
    this.t = t; this.x = subject.x;
    if (!now) { this.box = null; return; }
    this.box = jump ? now : this.box.map((a, i) => a + (now[i] - a) * k);

    const c = this.ctx, cell = v.cell / this.k, wide = this.w >= 560, limit = stage.wall * cell - 8;
    const [l, top, r, bottom, topAt, rightAt, leftAt] = this.box.map(a => a * cell);
    const x0 = l - PAD, y0 = top - PAD, x1 = r + PAD, y1 = bottom + PAD;
    c.lineWidth = 1; c.strokeStyle = '#ffffff4d'; c.strokeRect(x0, y0, x1 - x0, y1 - y0);
    c.beginPath();
    for (let x = x0, i = 0; x <= x1; x += cell * 5, i++) { c.moveTo(x, y1); c.lineTo(x, y1 + (i % 2 ? 4 : 8)); }
    for (let y = y1, i = 0; y >= y0; y -= cell * 5, i++) { c.moveTo(x0, y); c.lineTo(x0 - (i % 2 ? 4 : 8), y); }
    c.strokeStyle = '#ffffff80'; c.stroke();
    c.beginPath();
    for (const [x, y, sx, sy] of [[x0, y0, 1, 1], [x1, y0, -1, 1], [x1, y1, -1, -1], [x0, y1, 1, -1]]) {
      c.moveTo(x + CORNER * sx, y); c.lineTo(x, y); c.lineTo(x, y + CORNER * sy);
    }
    c.lineWidth = 2.5; c.strokeStyle = '#fff'; c.stroke();

    const n = value => String(Math.round(Math.abs(value)));
    c.font = "600 12px 'JetBrains Mono', monospace"; c.textBaseline = 'middle';
    const labels = [
      ['01', `CAO ${n(stage.ground - now[1])} ô`, topAt, top, x1 + 14, y0 + 8],
      ['02', `${n(this.speed)} ô/s`, r, rightAt, x1 + 14, rightAt],
      ['03', `DÀI ${n(now[2] - now[0])} ô`, l, leftAt, x0 - 14, leftAt],
    ];
    const spots = [];
    let min = x0 - 10, max = x1 + 4;
    if (this.h < 300) labels.length = 0; // cảnh thấp trên điện thoại: chỉ giữ khung, nhãn sẽ chồng nhau
    labels.forEach(([id, value, px, py, lx, ly], i) => {
      const text = wide ? `${id}  ${value}` : id, w = c.measureText(text).width + 12, left = i === 2;
      let x = left ? lx - w : lx;
      if (x + w > limit) x = Math.min(x0 - 14 - w, limit - w);
      x = Math.max(6, x);
      let y = Math.max(wide ? 16 : 72, ly);
      while (spots.some(([sx, sy, sw]) => Math.abs(sy - y) < 26 && x < sx + sw && sx < x + w)) y += 26; // không chồng nhãn
      spots.push([x, y, w]);
      c.lineWidth = 1; c.strokeStyle = '#ffffffb3';
      c.beginPath(); c.moveTo(px, py); c.lineTo(x > px ? x : x + w, y); c.stroke();
      c.fillStyle = this.tag; c.fillRect(x, y - 11, w, 22);
      c.fillStyle = '#fff'; c.fillText(text, x + 6, y + .5);
      min = Math.min(min, x); max = Math.max(max, x + w);
    });
    const yMin = Math.min(y0, 4) - 4;
    this.dirty = [min - 6, yMin, max - min + 12, Math.max(y1 + 12, ...spots.map(p => p[1] + 14)) - yMin];
  }
}
