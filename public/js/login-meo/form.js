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
    let submitted = false;
    const go = () => {
      if (submitted) return;
      submitted = true;
      clearTimeout(limit);
      if (!navigator.onLine) { setSending(false); say('Máy đang mất mạng. Kiểm tra kết nối rồi bấm Đăng nhập lại.'); return; }
      form.submit();
      // Vẫn còn ở trang này sau 15 giây: trả nút lại để người dùng thử tiếp.
      setTimeout(() => { setSending(false); say('Máy chủ chưa phản hồi. Thử bấm Đăng nhập lại, hoặc tải lại trang.'); }, 15000);
    };
    // Vị trí chỉ để ghi nhật ký, không được giữ chân người dùng: có thì gửi kèm, quá 1,2 giây thì gửi luôn.
    const limit = setTimeout(go, 1200);
    locate().then(go);
  });

  // Hỏi vị trí từ lúc bắt đầu gõ mật khẩu để tới khi bấm nút thường đã có sẵn.
  let place = null;
  function locate() {
    return place ??= new Promise(done => {
      if (!navigator.geolocation) { done(); return; }
      navigator.geolocation.getCurrentPosition(pos => {
        $('loginLat').value = pos.coords.latitude; $('loginLng').value = pos.coords.longitude; done();
      }, () => done(), { enableHighAccuracy: true, timeout: 8000 });
    });
  }
  password.addEventListener('input', locate, { once: true });

  const dialog = $('contactHrModal');
  $('contactHrOpen').addEventListener('click', () => dialog.showModal());
  dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
})();
