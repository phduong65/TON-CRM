// Tương tác chuột và chạm: ô bị đẩy khỏi con trỏ rồi đàn hồi về, sóng tròn khi bấm.
import { G, hash } from './looks.js';

const RADIUS = 11;       // tầm đẩy, đo ở tham chiếu khoảng 70-80 px với ô 7 px
const HEAT = 6;          // ô nền cách đường con trỏ dưới 6 ô thì đổi ký hiệu
const COOL = .55;        // giây để nguội
const WAVE_SPEED = 55;   // ô mỗi giây
const LIMIT = 3;         // độ lệch tối đa, phải khớp với vùng dò trong shader
const SPARK = [G.RING, G.RING_CORE, G.X, G.PLUS, G.SQ, G.SQ_CORE];

export class Touch {
  constructor(cols, rows) {
    const n = cols * rows;
    Object.assign(this, { cols, rows, x: -99, y: -99, energy: 0, idle: 9, waves: [], clock: 0, live: false });
    this.ox = new Float32Array(n); this.oy = new Float32Array(n);
    this.vx = new Float32Array(n); this.vy = new Float32Array(n);
    this.heat = new Float32Array(n); this.shift = new Int8Array(n * 2);
    this.look = [0, 0]; this.follow = 0; this.happy = 0; this.bounce = 0; this.bounceV = 0; this.speed = 1;
    this.calm = 0; this.shy = 0; this.peek = 0; this.want = { calm: 0, shy: 0, peek: 0 }; this.hat = null;
  }

  move(x, y) {
    const fresh = this.idle > 1, x0 = fresh ? x : this.x, y0 = fresh ? y : this.y, far = Math.hypot(x - x0, y - y0);
    const steps = Math.max(1, Math.ceil(far / 3));
    for (let k = 1; k <= steps; k++) this.warm(x0 + (x - x0) * k / steps, y0 + (y - y0) * k / steps);
    this.x = x; this.y = y; this.idle = 0; this.live = true;
    this.energy = Math.min(1, this.energy + .25 + far * .12);
  }
  warm(x, y) {
    for (let r = Math.max(0, Math.floor(y - HEAT)); r < Math.min(this.rows, y + HEAT); r++)
      for (let c = Math.max(0, Math.floor(x - HEAT)); c < Math.min(this.cols, x + HEAT); c++) {
        const k = 1 - Math.hypot(c + .5 - x, r + .5 - y) / HEAT, i = r * this.cols + c;
        if (k > 0) this.heat[i] = Math.max(this.heat[i], Math.min(1, k * 1.6));
      }
  }
  press(x, y) {
    this.move(x, y); this.waves.push({ x, y, age: 0 }); if (this.waves.length > 3) this.waves.shift();
    this.bounceV += 3.2; this.speed = 1.7;
  }

  // Cập nhật theo dt; subject là tâm và bán kính chủ thể ở khung trước.
  step(dt, subject) {
    this.clock += dt; this.idle += dt;
    this.energy *= Math.exp(-dt / .38);
    this.speed += (1 - this.speed) * (1 - Math.exp(-dt * 1.6));
    this.bounceV += (-190 * this.bounce - 11 * this.bounceV) * dt; this.bounce += this.bounceV * dt;
    const ease = 1 - Math.exp(-dt * 9), dx = this.x - subject.x, dy = this.y - subject.y, clamp = v => Math.max(-1, Math.min(1, v));
    this.look[0] += (clamp(dx / 45) - this.look[0]) * ease; this.look[1] += (clamp(dy / 38) - this.look[1]) * ease;
    this.follow += ((this.idle < 3 ? 1 : 0) - this.follow) * ease;
    // Đang nhập form: cảnh chậm lại trong khoảng 1 giây, mèo nhìn về phía thẻ rồi nhắm mắt khi gõ mật khẩu.
    this.calm += (this.want.calm - this.calm) * (1 - Math.exp(-dt * 3.5));
    this.shy += (this.want.shy - this.shy) * (1 - Math.exp(-dt * 12)); this.peek += (this.want.peek - this.peek) * (1 - Math.exp(-dt * 10));
    if (this.want.calm && this.idle > 1.5) { this.look[0] += (.9 - this.look[0]) * ease; this.follow += (1 - this.follow) * ease * 2; }
    const petting = this.idle < 1.4 && Math.hypot(dx, dy) < subject.r * .8;
    this.happy += ((petting ? 1 : 0) - this.happy) * (1 - Math.exp(-dt * 12));
    this.waves = this.waves.filter(w => (w.age += dt) < 2.2);
    if (this.live) this.cells(dt);
  }

  cells(dt) {
    const { cols, rows, ox, oy, vx, vy, heat, shift, waves, energy } = this;
    const cool = dt / COOL, h = Math.min(dt, .034), hot = [1e9, 1e9, -1, -1];
    let most = 0, warmth = 0;
    for (let r = 0, i = 0; r < rows; r++) for (let c = 0; c < cols; c++, i++) {
      if (heat[i] > 0) { heat[i] = Math.max(0, heat[i] - cool); warmth = 1; }
      let tx = 0, ty = 0;
      const dx = c + .5 - this.x, dy = r + .5 - this.y, d2 = dx * dx + dy * dy;
      if (energy > .02 && d2 < RADIUS * RADIUS) {
        const d = Math.sqrt(d2) || .1, f = (1 - d / RADIUS) ** 1.6 * energy;
        tx = dx / d * f * 4 + (hash(c, r, 1) - .5) * f * 3; ty = dy / d * f * 4 + (hash(c, r, 2) - .5) * f * 3;
      }
      for (const w of waves) {
        const ex = c + .5 - w.x, ey = r + .5 - w.y, d = Math.sqrt(ex * ex + ey * ey) || .1, q = (d - w.age * WAVE_SPEED) / 9;
        if (q * q > 6) continue;
        const f = Math.exp(-q * q) * 1.5 * Math.exp(-w.age * 1.3);
        tx += ex / d * f; ty += ey / d * f;
      }
      if (!tx && !ty && !ox[i] && !oy[i]) { shift[i * 2] = shift[i * 2 + 1] = 0; continue; }
      vx[i] += ((tx - ox[i]) * 260 - vx[i] * 22) * h; vy[i] += ((ty - oy[i]) * 260 - vy[i] * 22) * h;
      ox[i] += vx[i] * h; oy[i] += vy[i] * h;
      const m = Math.hypot(ox[i], oy[i]);
      if (m > LIMIT) { ox[i] *= LIMIT / m; oy[i] *= LIMIT / m; }
      if (m < .012 && !tx && !ty && Math.abs(vx[i]) + Math.abs(vy[i]) < .05) ox[i] = oy[i] = vx[i] = vy[i] = 0;
      shift[i * 2] = Math.round(ox[i] * 40); shift[i * 2 + 1] = Math.round(oy[i] * 40);
      if (m > .012) { most = Math.max(most, Math.min(LIMIT, m)); hot[0] = Math.min(hot[0], c); hot[1] = Math.min(hot[1], r); hot[2] = Math.max(hot[2], c); hot[3] = Math.max(hot[3], r); }
    }
    const reach = Math.min(LIMIT, Math.ceil(most + .02));
    this.ripple = most ? { shift, reach, hot: [hot[0] - 3, hot[1] - 3, hot[2] + 4, hot[3] + 4] } : null;
    this.live = !!(most || warmth || waves.length || energy > .02);
  }

  // Ô nền còn ấm đổi ký hiệu 9 lần mỗi giây.
  spark(grid, tone) {
    if (!this.live) return;
    const beat = Math.floor(this.clock * 9);
    for (let i = 0; i < this.heat.length; i++) {
      const h = this.heat[i];
      if (h < .05 || tone[i]) continue;
      const pick = hash(i, beat, 3);
      if (pick > .25 + h * .5) continue;
      grid[i * 4] = SPARK[Math.floor(hash(i, beat, 4) * SPARK.length)];
      grid[i * 4 + 1] = Math.max(grid[i * 4 + 1], 70 + h * 170); grid[i * 4 + 3] = 128;
    }
  }
}
