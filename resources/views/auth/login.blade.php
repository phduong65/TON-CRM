@php
    use App\Support\LoginCatScene;

    $theme = $activeTheme ?? null;
    $content = $theme['content'] ?? [];
    $festival = LoginCatScene::festival($theme);
    // Lời chào trong theme hay mở đầu bằng emoji; trang này chỉ dùng phần chữ.
    $greeting = trim(preg_replace('/^[^\p{L}\p{N}]+/u', '', $content['loginGreeting'] ?? '')) ?: 'Chào mừng trở lại';
@endphp
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2563EB">
    <title>Đăng nhập — {{ config('app.name', 'TON-HR') }}</title>
    <link rel="icon" href="{{ asset('assets/images/logos/tonhrm-mark-256.png') }}">
    <link rel="preload" href="{{ asset('fonts/login/inter-latin-wght-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ LoginCatScene::asset('css/login-meo.css') }}">
    <script type="importmap">{!! json_encode(LoginCatScene::importMap(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR) !!}</script>
</head>
<body>
    <section id="loginStage" class="stage" data-festival="{{ $festival }}" data-weather="{{ route('login.weather') }}" aria-label="Giới thiệu TonHRM">
        <img class="stage-still" src="{{ asset('assets/images/login-meo.webp') }}" alt="" loading="lazy">
        <canvas id="loginCanvas" aria-hidden="true"></canvas>
        <canvas id="loginNotes" class="stage-notes" aria-hidden="true"></canvas>
        <noscript><style>.stage canvas { display: none; } .stage-still { display: block; }</style></noscript>
        <a href="{{ url('/') }}" class="stage-logo"><img src="{{ asset('assets/images/logos/tonhrm-logo-dark.webp') }}" alt="TonHRM, về trang chủ"></a>
        <div class="stage-copy">
            <h2>Nhân sự rõ ràng, vận hành vững vàng</h2>
            <p>Xếp ca, chấm công GPS và WiFi, điểm thưởng, kỷ luật và tính lương trong một hệ thống.</p>
        </div>
        <div id="sceneClock" class="clock" hidden>
            <p class="clock-now"></p>
            <div class="clock-dial">
                <div class="clock-bars" aria-hidden="true"></div>
                <span class="clock-orb" aria-hidden="true"></span>
                <input type="range" min="0" max="1439" step="5" aria-label="Xem trước nền theo giờ">
            </div>
            <div class="clock-hours" aria-hidden="true"><span>00:00</span><span>06:00</span><span>12:00</span><span>18:00</span></div>
            <p class="clock-weather"></p>
        </div>
    </section>

    <main id="loginCard" class="card">
        <div class="card-main">
            <h1>{{ $greeting }}</h1>
            @if (session('status'))
                <p class="status" role="status">{{ session('status') }}</p>
            @endif
            <p id="formNotice" class="status is-bad" role="alert" hidden></p>

            <form id="loginForm" method="POST" action="{{ route('login') }}" novalidate>
                @csrf
                <input type="hidden" name="lat" id="loginLat">
                <input type="hidden" name="lng" id="loginLng">

                <div class="field">
                    <label for="email">Email</label>
                    <div class="entry">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M4 7.5l8 6 8-6"/></svg>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" placeholder="ten@congty.vn"
                        required autofocus autocomplete="username" autocapitalize="none" spellcheck="false"
                        @error('email') aria-invalid="true" aria-describedby="emailError" @enderror>
                    </div>
                    <p id="emailError" class="error" role="alert" @unless($errors->has('email')) hidden @endunless>{{ $errors->first('email') }}</p>
                </div>

                <div class="field">
                    <label for="password">Mật khẩu</label>
                    <div class="entry secret">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4.5" y="10.5" width="15" height="10" rx="3"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></svg>
                        <input id="password" type="password" name="password" placeholder="Nhập mật khẩu" required autocomplete="current-password"
                            @error('password') aria-invalid="true" aria-describedby="passwordError" @enderror>
                        <button type="button" id="passwordToggle" class="eye" aria-label="Hiện mật khẩu" aria-pressed="false">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M4 4l16 16"/></svg>
                        </button>
                    </div>
                    <p id="passwordError" class="error" role="alert" @unless($errors->has('password')) hidden @endunless>{{ $errors->first('password') }}</p>
                    <a href="{{ route('password.request') }}" class="forgot">Quên mật khẩu?</a>
                </div>

                <button type="submit" id="loginSubmitBtn" class="submit">
                    <span class="spinner" aria-hidden="true"></span>
                    <span id="loginSubmitText" aria-live="polite">Đăng nhập</span>
                </button>
            </form>

            <p class="help">Tài khoản chưa được kích hoạt? <button type="button" id="contactHrOpen" class="link">Liên hệ HR</button></p>
        </div>
    </main>

    <dialog id="contactHrModal" aria-labelledby="contactHrTitle">
        <h3 id="contactHrTitle">Hỗ trợ tài khoản</h3>
        <p>Tài khoản do phòng Nhân sự và Ban quản trị cấp, chỉ dành cho nhân viên nội bộ.</p>
        <dl>
            <dt>Email</dt><dd><a href="mailto:hr@toncapital.net">hr@toncapital.net</a></dd>
            <dt>Bộ phận</dt><dd>Phòng Nhân sự TON Capital</dd>
        </dl>
        <form method="dialog" style="margin:0"><button class="submit">Đã hiểu</button></form>
    </dialog>

    <script>sessionStorage.setItem('tonhrm_splash_shown', '1');</script>
    <script src="{{ LoginCatScene::asset('js/login-meo/form.js') }}" defer></script>
    <script type="module" src="{{ LoginCatScene::asset('js/login-meo/page.js') }}"></script>
</body>
</html>
