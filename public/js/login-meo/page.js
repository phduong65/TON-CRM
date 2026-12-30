// Gắn cảnh động vào trang đăng nhập. Form không phụ thuộc tệp này: cảnh hỏng thì vẫn đăng nhập được.
import { Notes } from './notes.js';
import { Player } from './player.js';

const stage = document.getElementById('loginStage'), canvas = document.getElementById('loginCanvas');
const card = document.getElementById('loginCard'), pause = document.getElementById('scenePause');
const wide = matchMedia('(min-width: 900px)'), reduced = matchMedia('(prefers-reduced-motion: reduce)');
const notes = new Notes(document.getElementById('loginNotes'));
let player = null, stopped = false, visible = true;

const covered = () => wide.matches ? Math.max(0, stage.getBoundingClientRect().right - card.getBoundingClientRect().left) : 0;

function sync() {
  if (!player) return;
  const run = !stopped && visible && !document.hidden;
  if (run) player.play(); else player.stop();
  pause.setAttribute('aria-pressed', String(stopped));
  pause.querySelector('span').textContent = stopped ? 'Chạy hình' : 'Dừng hình';
  pause.classList.toggle('is-stopped', stopped);
}

// Không có WebGL2 hoặc mất ngữ cảnh: hiện ảnh tĩnh.
function fallback() {
  player?.stop(); player = null; notes.clear();
  stage.classList.add('is-static'); pause.hidden = true;
}

try {
  player = new Player(canvas, { cardWidth: covered(), festival: stage.dataset.festival });
  notes.resize();
  player.onframe = () => notes.draw(player);
  document.fonts?.load("600 12px 'JetBrains Mono'").then(() => player && !player.playing && notes.draw(player), () => {});
  window.loginScene = player; // để kiểm thử seek(t)
  if (reduced.matches) { stopped = true; player.seek(6); }
  pause.hidden = false;
  sync();
} catch (error) {
  fallback();
}

if (player) {
  canvas.addEventListener('webglcontextlost', e => { e.preventDefault(); fallback(); });
  pause.addEventListener('click', () => { stopped = !stopped; sync(); });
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
