// Ô vuông sáng lên quanh con trỏ trong thẻ và trong nút, cùng nhịp với lưới của nền.
import { hash } from './looks.js';

const COOL = .7, WAVE = 330; // giây để tắt, điểm ảnh mỗi giây

export class Pixels {
  // colors: từ nhạt tới đậm. quiet: phần tử chữ, ô phía sau được làm nhạt để dễ đọc.
  constructor(host, { colors, cell = 8, radius = 58, rest = 0, quiet = '', mute = .3 }) {
    Object.assign(this, { host, colors, cell, radius, rest, quiet, mute, waves: [], x: null, y: null });
    this.canvas = document.createElement('canvas');
    this.canvas.className = 'pixels'; this.canvas.setAttribute('aria-hidden', 'true');
    host.prepend(this.canvas); this.ctx = this.canvas.getContext('2d');
    new ResizeObserver(() => this.resize()).observe(host);
    this.resize();
    const at = e => { const b = this.canvas.getBoundingClientRect(); return [e.clientX - b.left, e.clientY - b.top]; };
    host.addEventListener('pointermove', e => this.move(...at(e)));
    host.addEventListener('pointerleave', () => { this.x = null; this.wake(); });
    host.addEventListener('pointerdown', e => { const [x, y] = at(e); this.waves.push({ x, y, age: 0 }); this.wake(); });
  }
  resize() {
    this.canvas.style.height = '0'; // không tự tính chính mình, nếu không thẻ co lại mà lớp này vẫn cao như cũ
    const k = Math.min(2, devicePixelRatio || 1), w = this.host.clientWidth, h = Math.max(this.host.clientHeight, this.rest ? this.host.scrollHeight : 0);
    this.canvas.style.height = `${h}px`;
    if (w === this.w && h === this.h) return;
    this.w = w; this.h = h;
    this.canvas.width = Math.round(w * k); this.canvas.height = Math.round(h * k); this.ctx.setTransform(k, 0, 0, k, 0, 0);
    this.cols = Math.ceil(w / this.cell); this.rows = Math.ceil(h / this.cell);
    this.heat = new Float32Array(this.cols * this.rows); this.damp = null;
    this.draw(0);
  }
  // Đo chỗ có chữ khi bắt đầu rê, vì thông báo lỗi có thể làm bố cục đổi.
  measure() {
    this.damp = new Float32Array(this.cols * this.rows).fill(1);
    if (!this.quiet) return;
    const o = this.canvas.getBoundingClientRect(), s = this.cell;
    for (const el of this.host.querySelectorAll(this.quiet)) {
      const b = el.getBoundingClientRect();
      for (let r = Math.max(0, Math.floor((b.top - o.top) / s)); r < Math.min(this.rows, (b.bottom - o.top) / s); r++)
        for (let c = Math.max(0, Math.floor((b.left - o.left) / s)); c < Math.min(this.cols, (b.right - o.left) / s); c++) this.damp[r * this.cols + c] = this.mute;
    }
  }
  move(x, y) {
    if (this.x === null) { this.measure(); this.x = x; this.y = y; }
    const steps = Math.max(1, Math.ceil(Math.hypot(x - this.x, y - this.y) / 14));
    for (let k = 1; k <= steps; k++) this.warm(this.x + (x - this.x) * k / steps, this.y + (y - this.y) * k / steps);
    this.x = x; this.y = y; this.wake();
  }
  warm(x, y) {
    const { cell: s, radius: R, cols, rows, heat } = this;
    for (let r = Math.max(0, Math.floor((y - R) / s)); r < Math.min(rows, (y + R) / s); r++)
      for (let c = Math.max(0, Math.floor((x - R) / s)); c < Math.min(cols, (x + R) / s); c++) {
        const k = 1 - Math.hypot((c + .5) * s - x, (r + .5) * s - y) / R - hash(c, r, 8) * .45, i = r * cols + c;
        if (k > 0) heat[i] = Math.max(heat[i], Math.min(1, k * 1.7));
      }
  }
  wake() {
    if (this.raf) return;
    let last = performance.now();
    const step = now => {
      const dt = Math.min(.05, Math.max(0, now - last) / 1000); last = now;
      this.raf = this.draw(dt) ? requestAnimationFrame(step) : 0;
      if (!this.raf) this.onidle?.();
    };
    this.raf = requestAnimationFrame(step);
  }
  draw(dt) {
    const { ctx, cell: s, cols, rows, heat, colors, rest } = this;
    const beat = Math.floor(performance.now() / 130);
    let live = false;
    if (!this.damp) this.measure();
    this.waves = this.waves.filter(w => (w.age += dt) < 1.3);
    ctx.clearRect(0, 0, this.w, this.h);
    for (let r = 0, i = 0; r < rows; r++) for (let c = 0; c < cols; c++, i++) {
      let h = heat[i];
      if (h > 0) { h = heat[i] = Math.max(0, h - dt / COOL); live = true; }
      for (const w of this.waves) {
        const q = (Math.hypot((c + .5) * s - w.x, (r + .5) * s - w.y) - w.age * WAVE) / 16;
        if (q * q < 4) h = Math.max(h, Math.exp(-q * q) * (1 - w.age / 1.3));
      }
      // Lúc yên: vài ô nhạt ở mép trên và mép dưới thẻ, tan dần vào giữa.
      const edge = rest ? Math.max(0, 1 - Math.min(r, rows - 1 - r) / rest - hash(c, r, 9) * .8) * (this.damp[i] < 1 ? .25 : 1) : 0;
      if (h < .03 && edge < .05) continue;
      const lit = h * this.damp[i], tone = lit < .03 ? (edge > .45 ? 1 : 0) : Math.min(colors.length - 1, Math.floor(lit * colors.length * (.75 + .5 * hash(i, beat, 7))));
      const size = s * (.3 + .56 * Math.max(edge * .8, h));
      ctx.globalAlpha = Math.max(Math.min(1, edge * 1.3), Math.min(1, lit * 1.9)); ctx.fillStyle = colors[tone];
      ctx.fillRect(c * s + (s - size) / 2, r * s + (s - size) / 2, size, size);
    }
    ctx.globalAlpha = 1;
    return live || this.waves.length > 0;
  }
}
