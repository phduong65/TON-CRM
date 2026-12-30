// Thanh giờ: hiện buổi và giờ Việt Nam; kéo để xem trước nền ở giờ khác, thả ra thì về giờ thật.
import { partOfDay, RISE, SET, vietnamHour } from './env.js';

const NAMES = { clear: 'Trời quang', cloudy: 'Nhiều mây', rain: 'Có mưa', storm: 'Mưa dông' };

export class Clock {
  constructor(root, onhour) {
    this.root = root; this.onhour = onhour; this.preview = null;
    this.range = root.querySelector('input'); this.label = root.querySelector('.clock-now'); this.sky = root.querySelector('.clock-weather');
    const bars = root.querySelector('.clock-bars');
    this.bars = Array.from({ length: 24 }, (_, h) => {
      const bar = document.createElement('i'), up = Math.max(0, Math.sin(Math.PI * (h + .5 - RISE) / (SET - RISE)));
      bar.style.height = `${12 + 26 * up}px`; bars.append(bar); return bar;
    });
    this.range.addEventListener('input', () => { this.preview = this.range.value / 60; clearTimeout(this.timer); this.timer = setTimeout(() => this.live(), 6000); this.show(); });
    this.show(); setInterval(() => this.preview === null && this.show(), 15000);
    root.hidden = false;
  }
  live() { this.preview = null; this.show(); }
  show() {
    const hour = this.preview ?? vietnamHour(), m = Math.floor(hour * 60 + 1e-6), two = n => String(n).padStart(2, '0');
    const time = `${two(Math.floor(m / 60) % 24)}:${two(m % 60)}`, part = partOfDay(hour);
    this.label.textContent = ''; this.label.append(`${part} `, Object.assign(document.createElement('b'), { textContent: time }));
    this.range.value = Math.min(1439, m); this.range.setAttribute('aria-valuetext', `${part} ${time}`);
    this.root.style.setProperty('--at', hour / 24);
    this.bars.forEach((bar, h) => bar.classList.toggle('is-past', h + 1 <= hour));
    this.root.classList.toggle('is-night', hour < RISE || hour > SET);
    this.onhour(hour);
  }
  // Nguồn thời tiết phải ghi theo giấy phép CC BY 4.0; mô phỏng thì không hiện số nào.
  weather(w) { 
    this.sky.textContent = '';
    if (w) this.sky.append(Object.assign(document.createElement('span'), { textContent: 'TP.HCM ' }), `${w.temp}°, ${NAMES[w.kind].toLowerCase()} · MET Norway`);
  }
}
