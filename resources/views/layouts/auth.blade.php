<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', config('app.name', 'TON-HR')) — {{ config('app.name', 'TON-HR') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:ital,wght@0,300..800;1,400&family=Bricolage+Grotesque:opsz,wght@12..96,400..800&display=swap" rel="stylesheet" />

    <script>
        if (sessionStorage.getItem('tonhrm_splash_shown') === '1' && window.location.search.indexOf('splash=1') === -1) {
            document.documentElement.classList.add('splash-dismissed');
        }
    </script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        .auth-page {
            font-family: var(--font-sans, 'Inter Tight'), ui-sans-serif, system-ui, sans-serif;
            background-color: #F8FAFC;
        }
        @if(!empty($activeTheme['colors']['bgTint']) && $activeTheme['colors']['bgTint'] !== 'transparent')
        .auth-page {
            background-color: color-mix(in srgb, {{ $activeTheme['colors']['bgTint'] }} 4%, #F8FAFC);
        }
        @endif
        .auth-input {
            height: 48px;
            border: 1px solid #E5E7EB;
            border-radius: 10px;
            background-color: #FFFFFF;
            color: #111827;
            transition: border-color 200ms ease, box-shadow 200ms ease;
        }
        .auth-input::placeholder { color: #9CA3AF; }
        .auth-input:focus {
            outline: none;
            border-color: var(--theme-accent, var(--hx-12296A, #12296A));
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-accent, var(--hx-12296A, #12296A)) 12%, transparent);
        }
        .auth-input.has-error { border-color: #DC2626; }
        .auth-btn-primary {
            height: 48px;
            border-radius: 10px;
            background-color: var(--theme-accent, var(--hx-12296A, #12296A));
            color: #FFFFFF;
            font-weight: 600;
            transition: background-color 180ms ease, transform 120ms ease, box-shadow 180ms ease;
        }
        .auth-btn-primary:hover { filter: brightness(0.92); }
        .auth-btn-primary:active { transform: scale(0.99); }
        .auth-btn-social {
            height: 46px;
            border-radius: 10px;
            border: 1px solid #E5E7EB;
            background-color: #FFFFFF;
            color: #111827;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background-color 180ms ease, border-color 180ms ease, transform 120ms ease, box-shadow 180ms ease;
        }
        .auth-btn-social:hover { background-color: #F8FAFC; border-color: #CBD5E1; }
        .auth-btn-social:active { transform: scale(0.98); }
        .auth-card-illustration {
            background: radial-gradient(circle at 50% 25%, #eff5ff, #dfe9fc 76%);
            border-radius: 14px;
            border: 1px solid #dce4f2;
        }
    </style>
    @hasSection('mobile-hero')
        @include('auth.partials.login-styles')
    @endif
    @include('themes.slots.palette')
</head>
<body class="auth-page h-screen overflow-hidden relative">
    @include('components.splash-loader')
    <div class="h-screen grid xl:grid-cols-12 relative">

        {{-- ============ FORM COLUMN — right side ============ --}}
        <div class="auth-form-col xl:col-span-4 xl:order-2 flex flex-col h-screen overflow-y-auto px-4 sm:px-6 xl:px-8 py-4 sm:py-6 relative">

            {{-- Seasonal decoration slot (only in form column, non-intrusive) --}}
            <div class="auth-decoration">@include('themes.slots.login-decoration')</div>

            @yield('mobile-hero')

            <div class="auth-form-body flex-1 flex items-start pt-8 sm:pt-12 xl:items-center xl:pt-0 relative z-10">
                <div class="w-full max-w-md mx-auto py-2 sm:py-6">
                    <a href="{{ url('/') }}" class="auth-form-logo inline-flex items-center gap-3 mb-7 sm:mb-8 group" aria-label="TonHRM Trang chủ">
                        <x-tonhrm-logo type="primary" class="h-10 w-auto transition-transform group-hover:scale-105" />
                    </a>

                    <div class="pcrm-auth-content">
                        @yield('content')
                    </div>
                </div>
            </div>
        </div>

        {{-- ============ ILLUSTRATION COLUMN — left side (wider dashboard preview) ============ --}}
        <div class="hidden xl:flex xl:col-span-8 xl:order-1 p-6 flex-col">
            @php
                $banners = $activeTheme['visual']['banners'] ?? [];
                $heroDesktop = $banners['login_hero_desktop'] ?? null;
                $newYearHero = \App\Support\NewYearSaigonScene::replaces($activeTheme ?? null, 'login_hero_desktop');
                $heroScene = \App\Support\HolidayScene::for($activeTheme ?? null, 'login_hero_desktop');
            @endphp

            @if($heroScene || $newYearHero)
                @include('themes.slots.login-scene', ['holiday' => $heroScene, 'sceneClass' => 'relative w-full flex-1 min-h-[520px] rounded-[32px]'])
            @elseif($heroDesktop && file_exists(public_path($heroDesktop)))
                @php
                    $slug = $activeTheme['slug'] ?? '';
                    $isTet = $slug === 'tet-nguyen-dan';
                    $isQuocKhanh = str_contains($slug, 'quoc-khanh') || str_contains($slug, '2-9');
                    $c = $activeTheme['content'] ?? [];
                    $badgeTag = $c['badgeTag'] ?? ($isTet ? 'Xuân Bính Ngọ · TON Capital' : ($isQuocKhanh ? 'Kỷ Niệm 2/9 · Tự Hào Non Sông' : 'TON-HR Enterprise'));
                    $pill1Icon = $c['icon'] ?? ($isTet ? '🧧' : ($isQuocKhanh ? '🇻🇳' : '✨'));
                    $pill1Title = $c['pill1Title'] ?? ($isTet ? 'Chúc Mừng Năm Mới' : ($isQuocKhanh ? 'Kỷ Niệm Quốc Khánh' : 'Hệ Thống Nhân Sự'));
                    $pill1Sub = $c['pill1Sub'] ?? ($isTet ? 'An Khang Thịnh Vượng' : ($isQuocKhanh ? 'Tự Hào Non Sông Việt Nam' : 'TON-HR Enterprise'));
                    $pill2Title = $c['pill2Title'] ?? ($isTet ? 'Chấm Công & Ca Tết' : ($isQuocKhanh ? 'Ca Làm & Trực Lễ' : 'Xếp Ca & Chấm Công'));
                    $pill3Title = $c['pill3Title'] ?? ($isTet ? 'Thưởng Tết & Điểm' : ($isQuocKhanh ? 'Thi Đua & Thành Tích' : 'Điểm Thưởng & Vinh Danh'));
                    $heroHighlight = $activeTheme['colors']['highlight'] ?? '#FCD34D';
                @endphp
                {{-- Festive Hero Artwork Container with Perfect Responsive Fit --}}
                <div class="group relative w-full flex-1 min-h-[520px] overflow-hidden rounded-[32px] shadow-2xl flex flex-col justify-between p-8">
                    {{-- High-Resolution Artwork Image with Proper Object Fit --}}
                    <img src="{{ asset($heroDesktop) }}"
                         alt="{{ $activeTheme['name'] ?? 'Theme Hero' }}"
                         class="absolute inset-0 w-full h-full object-cover object-center select-none pointer-events-none transition-transform duration-1000 group-hover:scale-105">

                    {{-- Elegant Vignette Overlays for Maximum Text Contrast --}}
                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent pointer-events-none"></div>

                    {{-- Top Header Pill --}}
                    <div class="relative z-10 flex items-center justify-between">
                        <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-black/45 backdrop-blur-md border border-white/20 text-white shadow-lg">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse"></span>
                            <span class="text-xs font-bold uppercase tracking-wider" style="color: {{ $heroHighlight }};">{{ $activeTheme['name'] ?? 'Lễ Hội' }}</span>
                            <span class="text-xs text-slate-200">· {{ $badgeTag }}</span>
                        </div>

                        <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-black/45 backdrop-blur-md border border-white/20 text-xs text-white shadow-lg">
                            <i class="bi bi-shield-check text-emerald-400"></i>
                            <span>TON-HR Enterprise</span>
                        </div>
                    </div>

                    {{-- Floating Feature Badges --}}
                    <div class="relative z-10 grid grid-cols-3 gap-3">
                        <div class="bg-black/55 backdrop-blur-md border border-white/15 p-4 rounded-2xl text-white shadow-xl flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-red-600/40 border border-red-500/50 flex items-center justify-center text-xl shrink-0">
                                {{ $pill1Icon }}
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold truncate" style="color: {{ $heroHighlight }};">{{ $pill1Title }}</p>
                                <p class="text-[11px] text-slate-300 truncate">{{ $pill1Sub }}</p>
                            </div>
                        </div>

                        <div class="bg-black/55 backdrop-blur-md border border-white/15 p-4 rounded-2xl text-white shadow-xl flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-amber-600/40 border border-amber-500/50 flex items-center justify-center text-xl shrink-0 text-amber-300">
                                <i class="bi bi-calendar-check"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-white truncate">{{ $pill2Title }}</p>
                                <p class="text-[11px] text-slate-300 truncate">Tự động chuẩn xác</p>
                            </div>
                        </div>

                        <div class="bg-black/55 backdrop-blur-md border border-white/15 p-4 rounded-2xl text-white shadow-xl flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-emerald-600/40 border border-emerald-500/50 flex items-center justify-center text-xl shrink-0 text-emerald-300">
                                <i class="bi bi-trophy"></i>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-white truncate">{{ $pill3Title }}</p>
                                <p class="text-[11px] text-slate-300 truncate">Ghi nhận xứng đáng</p>
                            </div>
                        </div>
                    </div>
                </div>
            @else
                <div class="auth-card-illustration relative w-full flex-1 overflow-hidden flex items-center justify-center">
                    <div class="relative z-10 flex flex-col items-center justify-center px-10 text-center">
                        <div class="mt-1 max-w-md">
                            <p class="font-sans text-xl font-bold tracking-tight text-pcrm-900">Nhân sự rõ ràng, vận hành vững vàng</p>
                            <p class="mt-2 text-sm leading-relaxed text-slate-600">Hồ sơ, ca làm, chấm công và quy trình kỷ luật trong một hệ thống thống nhất.</p>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    <script>
        function togglePasswordVisibility(inputId, iconId) {
            const input = document.getElementById(inputId);
            const icon = document.getElementById(iconId);
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            icon.classList.toggle('bi-eye', !isHidden);
            icon.classList.toggle('bi-eye-slash', isHidden);
        }
    </script>
    @stack('login-scene-scripts')
</body>
</html>
