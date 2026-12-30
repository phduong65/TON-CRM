// Form đăng nhập: kiểm tra tại chỗ, báo lỗi cạnh ô, chặn gửi hai lần. Không lưu hay ghi mật khẩu ra đâu cả.
(() => {
  const $ = id => document.getElementById(id);
  const form = $('loginForm'), email = $('email'), password = $('password'), eye = $('passwordToggle');
  const submit = $('loginSubmitBtn'), label = $('loginSubmitText'), notice = $('formNotice');
  let sending = false;

  function setError(input, message) {
    const box = $(input.id + 'Error');
    box.textContent = message; box.hidden = !message;
    if (message) { input.setAttribute('aria-invalid', 'true'); input.setAttribute('aria-describedby', box.id); }
    else { input.removeAttribute('aria-invalid'); input.removeAttribute('aria-describedby'); }
  }
  const checks = [
    [email, () => !email.value.trim() ? 'Nhập email công ty của bạn.'
      : !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim()) ? 'Email chưa đúng dạng, ví dụ ten@congty.vn.' : ''],
    [password, () => password.value ? '' : 'Nhập mật khẩu của bạn.'],
  ];
  for (const [input] of checks) input.addEventListener('input', () => setError(input, ''));

  eye.addEventListener('click', () => {
    const show = password.type === 'password';
    password.type = show ? 'text' : 'password';
    eye.setAttribute('aria-pressed', String(show));
    eye.classList.toggle('is-on', show);
  });

  function setSending(on) {
    sending = on;
    submit.setAttribute('aria-disabled', String(on));
    submit.classList.toggle('is-sending', on);
    label.textContent = on ? 'Đang đăng nhập…' : 'Đăng nhập';
  }
  function say(message) { notice.textContent = message; notice.hidden = !message; }
  // Bấm Quay lại từ trang sau: trình duyệt dựng lại trang cũ, phải mở khoá nút.
  addEventListener('pageshow', e => { if (e.persisted) setSending(false); });

  form.addEventListener('submit', e => {
    e.preventDefault();
    if (sending) return;
    say('');
    let first = null;
    for (const [input, check] of checks) {
      const message = check();
      setError(input, message);
      if (message && !first) first = input;
    }
    if (first) { first.focus(); return; }
    if (!navigator.onLine) { say('Máy đang mất mạng. Kiểm tra kết nối rồi bấm Đăng nhập lại.'); return; }

    setSending(true);
    password.type = 'password'; // tránh trình duyệt nhớ mật khẩu như chữ thường
    eye.setAttribute('aria-pressed', 'false'); eye.classList.remove('is-on');
    const go = () => {
      if (navigator.onLine) { form.submit(); return; }
      setSending(false); say('Máy đang mất mạng. Kiểm tra kết nối rồi bấm Đăng nhập lại.');
    };
    if (!navigator.geolocation) { go(); return; }
    navigator.geolocation.getCurrentPosition(pos => {
      $('loginLat').value = pos.coords.latitude; $('loginLng').value = pos.coords.longitude; go();
    }, go, { enableHighAccuracy: true, timeout: 5000 });
  });

  const dialog = $('contactHrModal');
  $('contactHrOpen').addEventListener('click', () => dialog.showModal());
  dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });

  const count = $('newYearCountdown');
  if (count) {
    const target = Date.parse(`${count.dataset.year}-01-01T00:00:00+07:00`), two = n => String(n).padStart(2, '0');
    const tick = () => {
      const s = Math.floor((target - Date.now()) / 1000), days = Math.floor(s / 86400);
      count.hidden = s <= 0;
      if (s <= 0) { clearInterval(timer); return; }
      count.textContent = `Còn ${days ? `${days} ngày ` : ''}${two(Math.floor(s / 3600) % 24)}:${two(Math.floor(s / 60) % 60)}:${two(s % 60)} tới năm ${count.dataset.year}`;
    };
    const timer = setInterval(tick, 1000);
    tick();
  }
})();
