// Ghép nền, chủ thể, tương tác và máy vẽ; giữ thời gian và seek(t).
import { Raster } from './raster.js';
import { Renderer } from './renderer.js';
import { paintCoat, paintProps } from './coat.js';
import { seasonal, skyAt, vietnamHour } from './env.js';
import { FESTIVALS } from './festival.js';
import { C } from './looks.js';
import { paintSky } from './sky.js';
import { drawStory } from './story.js';
import { Touch } from './touch.js';
import { flashAt, paintBolt, paintRain } from './weather.js';

const pick = ({ kind, cloud, rain }) => ({ cloud, rain, storm: kind === 'storm' ? 1 : 0 });

export class Player {
  constructor(canvas, { cardWidth = 0, columns, festival = '' } = {}) {
    this.canvas = canvas; this.cardWidth = cardWidth; this.columns = columns;
    this.festival = FESTIVALS[festival] || null; this.want = { calm: 0, shy: 0, peek: 0 };
    // env: nơi cần tới; now: đang hiển thị, trôi dần tới env để màu trời không nhảy.
    this.env = { hour: vietnamHour(), ...pick(seasonal()) }; this.now = { ...this.env };
    this.renderer = new Renderer(canvas);
    this.t = 0; this.playing = false;
    this.resize();
    const cellAt = e => {
      const b = canvas.getBoundingClientRect(), k = canvas.width / b.width / this.renderer.cell;
      return [(e.clientX - b.left) * k, (e.clientY - b.top) * k];
    };
    canvas.addEventListener('pointermove', e => this.playing && this.touch.move(...cellAt(e)));
    canvas.addEventListener('pointerdown', e => this.playing && this.touch.press(...cellAt(e)));
  }
  resize() {
    const w = this.canvas.clientWidth, h = this.canvas.clientHeight, dpr = Math.min(2, devicePixelRatio || 1);
    this.renderer.resize(w, h, dpr, this.columns || (w < 768 ? 98 : 206));
    const { cols, rows, cell } = this.renderer;
    this.raster = new Raster(cols, rows); this.mask = new Uint8Array(cols * rows);
    this.props = this.festival && new Raster(cols, rows);
    const wall = cols - this.cardWidth * dpr / cell;
    this.stage = { wall, ground: Math.round(rows * .7), size: Math.min(wall / 108, rows * .7 / 66) };
    this.seek(this.t);
  }
  // Vẽ đúng khung hình ở thời điểm t; khi chưa chạm vào gì thì chỉ phụ thuộc t.
  seek(t) {
    this.now = { ...this.env };
    this.touch = new Touch(this.renderer.cols, this.renderer.rows);
    this.touch.want = this.want; this.touch.hat = this.festival?.hat || null;
    this.render(t);
  }
  render(t) {
    this.t = t;
    const { renderer: v, raster: R, stage, touch } = this;
    const sky = this.sky = skyAt(this.now.hour, this.now, flashAt(t, this.now.storm));
    v.tint(sky);
    paintSky(v.grid, v.cols, v.rows, t, stage, sky);
    const scene = { ...stage, t, z: stage.size, cols: v.cols, rows: v.rows, grid: v.grid, R: this.props, night: sky.night };
    paintBolt(scene, this.now.storm);
    if (this.festival) {
      this.props.clear(); this.festival.props?.(scene); this.props.identity();
      this.festival.air?.(scene); paintProps(v.grid, this.props);
    }
    paintRain(scene, this.now.rain);
    R.clear();
    this.subject = drawStory(R, t, stage, touch);
    paintCoat(v.grid, R, t, this.mask, this.solid);
    this.cutOut();
    touch.spark(v.grid, this.mask);
    v.draw(stage.ground / v.rows, touch.ripple);
    this.onframe?.(t);
  }
  // Chừa một ô trống quanh mèo khi nó đứng trước mặt trời, mặt trăng hoặc đạo cụ màu sáng.
  cutOut() {
    const { grid, cols, rows } = this.renderer, m = this.mask;
    for (let i = cols; i < cols * (rows - 1); i++) {
      if (m[i] || grid[i * 4 + 2] < C.MOON || !(m[i - 1] || m[i + 1] || m[i - cols] || m[i + cols])) continue;
      grid[i * 4] = 0;
    }
  }
  setWeather(weather) { Object.assign(this.env, pick(weather)); }
  advance(dt) {
    const k = 1 - Math.exp(-dt * 3), to = this.env, now = this.now;
    now.hour += (((to.hour - now.hour + 36) % 24) - 12) * (1 - Math.exp(-dt * 7));
    for (const key of ['cloud', 'rain', 'storm']) now[key] += (to[key] - now[key]) * k;
    this.touch.step(dt, this.subject);
    this.render(this.t + dt * this.touch.speed * (1 - .55 * this.touch.calm)); // đổi tốc độ bằng cách cộng dồn, hình không nhảy
  }
  play() {
    if (this.playing) return;
    this.playing = true; let last = performance.now();
    const step = now => {
      if (!this.playing) return;
      this.advance(Math.min(.05, Math.max(0, now - last) / 1000)); last = now;
      this.raf = requestAnimationFrame(step);
    };
    this.raf = requestAnimationFrame(step);
  }
  stop() { this.playing = false; cancelAnimationFrame(this.raf); }
}
