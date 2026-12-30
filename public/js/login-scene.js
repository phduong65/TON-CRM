'use strict';
// Trang đăng nhập ngày lễ: chạy cảnh ở khung đang hiện; dịp Tết Dương lịch có thêm đếm ngược.
(() => {
  const form = document.querySelector('.pcrm-auth-content');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');
  const wide = matchMedia('(min-width: 1280px)');
  const scenes = new Map();                              // mỗi khung chỉ dựng khi lần đầu hiện ra
  let paused = false, touched = false, scene = null;

  function show() {
    for (const host of document.querySelectorAll('[data-login-scene]')) {
      if (!host.clientWidth) continue;
      if (!scenes.has(host)) {
        const name = host.dataset.loginScene;
        const made = name === 'new-year-saigon'
          ? NY.mount(host, { year: host.dataset.year })
          : HolidayScene.mount(host, name, { focus: host.dataset.focus.split(',').map((v) => v / 100) });
        const button = host.querySelector('.login-scene-pause');
        const sync = () => {
          button.hidden = !made || !made.moving;
          button.querySelector('span').textContent = paused ? 'Chạy hình' : 'Dừng hình';
          button.querySelector('i').className = paused ? 'bi bi-play-fill' : 'bi bi-pause-fill';
          button.setAttribute('aria-label', paused ? 'Chạy hình' : 'Dừng hình');
        };
        button.addEventListener('click', () => { paused = !paused; made.pause(paused); sync(); });
        scenes.set(host, { made, sync });
        new ResizeObserver(sync).observe(host);
        reduced.addEventListener('change', sync);
      }
      scene = scenes.get(host).made;
      scene?.pause(paused);
      scenes.get(host).sync();
    }
  }
  show();
  wide.addEventListener('change', () => requestAnimationFrame(show));

  if (form) {
    // Ô email tự nhận focus khi mở trang: chỉ làm dịu cảnh khi người dùng thật sự thao tác.
    const field = (el) => el instanceof Element && el.matches('input:not([type="hidden"]), textarea, select');
    for (const type of ['pointerdown', 'keydown']) document.addEventListener(type, () => { touched = true; }, true);
    form.addEventListener('focusin', (e) => { if (touched && field(e.target)) scene?.calm(true); });
    form.addEventListener('click', (e) => { if (field(e.target)) scene?.calm(true); });
    form.addEventListener('input', () => scene?.calm(true));
    form.addEventListener('focusout', (e) => { if (!field(e.relatedTarget)) scene?.calm(false); });
  }

  const count = document.getElementById('newYearCountdown');
  if (count) {
    const target = Date.parse(`${count.dataset.year}-01-01T00:00:00+07:00`), two = (n) => String(n).padStart(2, '0');
    const tick = () => {
      const s = Math.floor((target - Date.now()) / 1000);
      count.hidden = s <= 0;
      if (s <= 0) return clearInterval(timer);
      const days = Math.floor(s / 86400);
      count.textContent = `Còn ${days ? `${days} ngày ` : ''}${two(Math.floor(s / 3600) % 24)}:${two(Math.floor(s / 60) % 60)}:${two(s % 60)} tới năm ${count.dataset.year}`;
    };
    const timer = setInterval(tick, 1000);
    tick();
  }
})();
