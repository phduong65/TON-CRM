// Gắn cảnh động vào trang đăng nhập. Form không phụ thuộc tệp này: cảnh hỏng thì vẫn đăng nhập được.
import { Clock } from './clock.js';
import { seasonal } from './env.js';
import { Notes } from './notes.js';
import { Pixels } from './pixels.js';
import { Player } from './player.js';

const stage = document.getElementById('loginStage'), canvas = document.getElementById('loginCanvas');
const card = document.getElementById('loginCard'), clock = document.getElementById('sceneClock');
const wide = matchMedia('(min-width: 900px)'), reduced = matchMedia('(prefers-reduced-motion: reduce)');
const notes = new Notes(document.getElementById('loginNotes'));
let player = null, stopped = false, visible = true;

const covered = () => wide.matches ? Math.max(0, stage.getBoundingClientRect().right - card.getBoundingClientRect().left) : 0;

function sync() {
  if (!player) return;
  const run = !stopped && visible && !document.hidden;
  if (run) player.play(); else player.stop();
}

// Không có WebGL2 hoặc mất ngữ cảnh: hiện ảnh tĩnh.
function fallback() {
  player?.stop(); player = null; notes.clear();
  stage.classList.add('is-static'); clock.hidden = true; tint('#2563eb');
}

// Màu nền trang và thanh trình duyệt đi theo màu trời.
let shade = '';
function tint(color) {
  if (color === shade) return;
  shade = color; document.documentElement.style.setProperty('--sky', color);
  document.querySelector('meta[name="theme-color"]').content = color;
}
const css = rgb => `rgb(${rgb.map(v => Math.round(v * 255)).join(' ')})`;

if (!reduced.matches) {
  new Pixels(card, { colors: ['#dbe7ff', '#bcd2ff', '#8fb3ff', '#5c8dfb'], radius: 76, rest: 17, quiet: 'h1, label, .forgot, .help, .status, .error' });
  new Pixels(document.getElementById('loginSubmitBtn'), { colors: ['#2a6af5', '#4681fa', '#6b9bff'], cell: 7, radius: 60, quiet: 'span', mute: 0 });
}

try {
  player = new Player(canvas, { cardWidth: covered(), festival: stage.dataset.festival });
  notes.resize();
  player.onframe = () => { tint(css(player.sky.base)); notes.draw(player); };
  document.fonts?.load("600 12px 'JetBrains Mono'").then(() => player && !player.playing && notes.draw(player), () => {});
  window.loginScene = player; // để kiểm thử seek(t)
  if (reduced.matches) { stopped = true; player.seek(6); }
  sync();
} catch (error) {
  fallback();
}

if (player) {
  canvas.addEventListener('webglcontextlost', e => { e.preventDefault(); fallback(); });
  const still = () => { if (player && !player.playing) player.seek(6); };
  const bar = new Clock(clock, hour => { if (player) { player.env.hour = hour; still(); } });
  // Thời tiết do máy chủ HRM lấy về và lưu tạm; không lấy được thì mô phỏng theo mùa.
  const weather = async () => {
    let now = null;
    try {
      const res = await fetch(stage.dataset.weather, { headers: { Accept: 'application/json' } });
      if (res.ok) now = (await res.json()).weather;
    } catch { /* mất mạng: dùng mô phỏng */ }
    if (!player) return;
    player.setWeather(now || seasonal()); bar.weather(now); still();
  };
  weather(); setInterval(() => document.hidden || weather(), 15 * 60e3);
  document.addEventListener('visibilitychange', sync);
  reduced.addEventListener('change', () => { stopped = reduced.matches; if (stopped) player?.seek(6); sync(); });
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; sync(); }).observe(stage);
  let size = '';
  new ResizeObserver(() => {
    const now = `${stage.clientWidth}x${stage.clientHeight}`;
    if (!player || now === size) return;
    size = now; player.cardWidth = covered(); notes.resize(); player.resize();
  }).observe(stage);

  // Ô email tự nhận focus khi mở trang: chỉ làm chậm cảnh khi người dùng thật sự thao tác.
  const form = document.getElementById('loginForm'), password = document.getElementById('password');
  const eye = document.getElementById('passwordToggle');
  let touched = false;
  const feel = () => {
    const el = document.activeElement, inField = touched && form.contains(el) && (el.matches('input') || el === eye);
    Object.assign(player?.want || {}, {
      calm: inField ? 1 : 0, shy: inField && (el === password || el === eye) ? 1 : 0, peek: password.type === 'text' ? 1 : 0,
    });
  };
  for (const type of ['pointerdown', 'keydown']) document.addEventListener(type, () => { touched = true; setTimeout(feel); }, true);
  form.addEventListener('focusin', feel);
  form.addEventListener('focusout', () => setTimeout(feel));
  form.addEventListener('click', () => setTimeout(feel));
}
