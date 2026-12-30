{{-- Bố cục trang đăng nhập. Dưới 1280 px: tranh tràn viền + tấm đăng nhập. Từ 1280 px: thẻ trong cột phải. --}}
<style>
    .auth-page, .auth-page > .grid, .auth-form-col { height: 100vh; height: 100dvh; }
    .login-panel { position: relative; background: #fff; }
    .login-title { font-family: 'Bricolage Grotesque', var(--font-sans, 'Inter Tight'), sans-serif; font-size: 28px; line-height: 1.2; font-weight: 700; letter-spacing: -0.015em; color: #111827; text-wrap: balance; }
    .login-sub { margin-top: 6px; font-size: 15px; line-height: 1.5; color: #4b5563; }
    .login-count { margin-top: 8px; font-size: 14px; font-weight: 600; font-variant-numeric: tabular-nums; color: var(--theme-accent, #12296a); }
    .login-count[hidden] { display: none; }
    .login-form { margin-top: 24px; display: grid; gap: 18px; }
    .login-field { position: relative; }
    .login-field label { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600; line-height: 20px; color: #111827; }
    .login-form .login-field .auth-input { height: 52px !important; min-height: 52px !important; font-size: 16px; border-color: #cbd5e1; }
    .login-form .auth-input::placeholder { color: #6b7280; }
    .login-form .auth-input:focus { border-color: var(--theme-accent, #12296a); }
    .login-form .auth-input.has-error { border-color: #dc2626; }
    .login-error { margin-top: 6px; font-size: 14px; line-height: 1.45; color: #b91c1c; }
    /* Đứng sau ô mật khẩu trong thứ tự Tab, nhưng nằm ngang hàng với nhãn */
    .login-forgot { position: absolute; top: -12px; right: 0; display: inline-flex; align-items: center; height: 44px; font-size: 14px; font-weight: 600; color: var(--theme-accent, #12296a); }
    .login-forgot:hover, .login-help button:hover { text-decoration: underline; text-underline-offset: 3px; }
    .login-eye { position: absolute; inset: 0 0 0 auto; width: 48px; display: grid; place-items: center; font-size: 18px; color: #4b5563; border-radius: 10px; }
    .login-eye:hover { color: #111827; }
    .login-submit { width: 100%; height: 52px !important; margin-top: 4px; display: flex; align-items: center; justify-content: center; gap: 10px; font-size: 16px; }
    .login-submit.is-sending { cursor: progress; }
    .login-spinner { display: none; width: 18px; height: 18px; border: 2px solid #ffffff59; border-top-color: #fff; border-radius: 50%; animation: login-spin .8s linear infinite; }
    .is-sending .login-spinner { display: block; }
    @keyframes login-spin { to { transform: rotate(1turn); } }
    .login-help { margin-top: 14px; text-align: center; font-size: 14px; color: #4b5563; }
    .login-help button { min-height: 44px; padding: 0 4px; font-weight: 600; color: var(--theme-accent, #12296a); }
    .login-trust { text-align: center; font-size: 13px; color: #4b5563; }
    .login-forgot:focus-visible, .login-eye:focus-visible, .login-help button:focus-visible, .login-submit:focus-visible, .login-hero-logo:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--theme-accent, #12296a) 45%, #fff); outline-offset: 2px; border-radius: 8px;
    }
    /* Linh vật đứng trên mép tấm đăng nhập */
    .login-mascot { position: absolute; right: 20px; bottom: 100%; width: 88px; height: 88px; margin-bottom: -7px; pointer-events: none; }

    @media (max-width: 1279.98px) {
        .auth-page { background: #fff !important; }
        .auth-form-col { padding: 0 !important; }
        .auth-decoration, .auth-form-logo { display: none !important; }
        .login-hero { position: relative; flex: none; height: clamp(220px, 42svh, 460px); background: var(--theme-accent, #12296a); }
        .login-hero-art { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .login-hero::after { content: ''; position: absolute; inset: 0 0 auto; height: 120px; background: linear-gradient(#070d24e6, #070d2499 45%, #070d2400); pointer-events: none; }
        .login-hero-logo { position: absolute; z-index: 2; left: 20px; top: 16px; display: flex; align-items: center; min-height: 44px; }
        .login-hero-logo img { height: 34px; width: auto; }
        .login-hero-plain { height: 168px; }
        .login-hero-plain::after { display: none; }
        .login-hero .login-scene-pause { top: 16px; right: 16px; bottom: auto; padding: 0; width: 44px; font-size: 20px; background: #101c3c99; border-color: #ffffff40; }
        .login-hero .login-scene-pause span { display: none; }
        .auth-form-body { padding: 0 !important; margin-top: -24px; flex: 1 0 auto; background: #fff; border-radius: 24px 24px 0 0; }
        .auth-form-body > div { padding: 26px 20px max(20px, env(safe-area-inset-bottom)); }
        .login-panel { background: none; }
        .login-mascot { right: 0; margin-bottom: 19px; }
    }
    @media (max-width: 1279.98px) and (max-height: 700px) {
        .login-hero:not(.login-hero-plain) { height: 220px; }
        .login-form { margin-top: 18px; gap: 14px; }
    }
    @media (max-width: 1279.98px) and (max-height: 480px) {
        .login-hero:not(.login-hero-plain), .login-hero-plain { height: 140px; }
        .login-mascot { display: none; }
    }
    @media (min-width: 1280px) {
        .login-hero { display: none; }
        .auth-form-logo { margin-bottom: 36px !important; }
        .login-panel { padding: 32px 32px 18px; border: 1px solid #dbe3ef; border-radius: 16px; }
        .login-mascot { width: 104px; height: 104px; right: 28px; }
        .login-trust { margin-top: 20px; }
    }
    @media (min-width: 1280px) and (max-height: 760px) {
        .auth-form-logo { margin-bottom: 24px !important; }
        .login-panel { padding: 24px 28px 10px; }
        .login-form { margin-top: 18px; gap: 14px; }
        .login-mascot { width: 84px; height: 84px; }
    }
    @media (prefers-reduced-motion: reduce) { .login-spinner { animation-duration: 3s; } }
</style>
