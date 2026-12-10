@extends('layouts.auth')

@section('title', 'Đăng nhập')

@section('content')
    @php
        $banners = $activeTheme['visual']['banners'] ?? [];
        $mobileBanner = $banners['login_banner_mobile'] ?? null;
        $slug = $activeTheme['slug'] ?? '';
        $isTet = $slug === 'tet-nguyen-dan';
        $isQuocKhanh = str_contains($slug, 'quoc-khanh') || str_contains($slug, '2-9');
        $mobileTag = $activeTheme['content']['mobileTag'] ?? ($isTet ? 'Xuân Bính Ngọ' : ($isQuocKhanh ? 'Kỷ Niệm 2/9' : 'TON-HR'));
        $mobileHighlight = $activeTheme['colors']['highlight'] ?? '#FCD34D';
    @endphp

    @if($mobileBanner && file_exists(public_path($mobileBanner)))
        {{-- High-Def Responsive Mobile Banner with Fixed Aspect Ratio --}}
        {{-- Banner: ảnh tăng tương phản nhẹ, lớp phủ tối chỉ ở đáy để đọc nhãn --}}
        <div class="mb-5 rounded-2xl overflow-hidden relative aspect-[16/6] sm:aspect-[16/5]">
            <img src="{{ asset($mobileBanner) }}"
                 alt="{{ $activeTheme['name'] ?? 'Theme' }}"
                 class="w-full h-full object-cover object-center select-none pointer-events-none saturate-125 contrast-110">
            <div class="absolute inset-0 bg-gradient-to-t from-black/65 via-transparent to-transparent flex items-end p-3 pointer-events-none">
                <div class="flex items-center justify-between w-full text-white">
                    <span class="text-xs font-bold uppercase tracking-wider drop-shadow-md flex items-center gap-1.5" style="color: {{ $mobileHighlight }};">
                        <span class="w-2 h-2 rounded-full animate-pulse" style="background-color: {{ $activeTheme['colors']['accent'] ?? '#12296A' }};"></span>
                        {{ $activeTheme['name'] ?? 'Lễ Hội' }}
                    </span>
                    <span class="text-[11px] font-semibold drop-shadow-md" style="color: {{ $mobileHighlight }};">{{ $mobileTag }}</span>
                </div>
            </div>
        </div>
    @endif

    <div class="flex items-center gap-4">
    <div class="min-w-0 flex-1">
    <h1 class="text-[28px] sm:text-[30px] leading-tight font-bold text-[#111827] tracking-tight">
        {{ $activeTheme['content']['loginGreeting'] ?? 'Chào mừng trở lại' }}
    </h1>
    <p class="mt-2 text-[13px] leading-[18px] text-[#6B7280]">
        {{ $activeTheme['content']['loginSubtitle'] ?? 'Quản lý nhân sự, điểm thưởng và kỷ luật — tất cả tại một nơi.' }}
    </p>
    </div>
    <x-mascot pose="welcome" class="h-20 w-20 sm:h-24 sm:w-24" />
    </div>

    @if (session('status'))
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            {{ session('status') }}
        </div>
    @endif

    <form id="loginForm" method="POST" action="{{ route('login') }}" class="mt-6 space-y-4" novalidate>
        @csrf
        <input type="hidden" name="lat" id="loginLat">
        <input type="hidden" name="lng" id="loginLng">

        {{-- Email --}}
        <div>
            <label for="email" class="block text-sm font-medium text-[#111827] mb-2.5">Email</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-[#9CA3AF]">
                    <i class="bi bi-envelope text-base"></i>
                </span>
                <input id="email" type="email" name="email" value="{{ old('email') }}"
                    class="auth-input w-full pl-11 pr-4 text-sm @error('email') has-error @enderror"
                    placeholder="Nhập email công ty" required autofocus autocomplete="username">
            </div>
            @error('email')
                <p class="mt-1.5 text-xs text-[#DC2626]">{{ $message }}</p>
            @enderror
        </div>

        {{-- Password --}}
        <div>
            <label for="password" class="block text-sm font-medium text-[#111827] mb-2.5">Mật khẩu</label>
            <div class="relative">
                <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-[#9CA3AF]">
                    <i class="bi bi-lock text-base"></i>
                </span>
                <input id="password" type="password" name="password"
                    class="auth-input w-full pl-11 pr-11 text-sm @error('password') has-error @enderror"
                    placeholder="••••••••" required autocomplete="current-password">
                <button type="button" onclick="togglePasswordVisibility('password', 'passwordToggleIcon')"
                    class="absolute inset-y-0 right-0 flex items-center pr-4 text-[#9CA3AF] hover:text-[#6B7280] transition-colors"
                    aria-label="Hiện/ẩn mật khẩu">
                    <i id="passwordToggleIcon" class="bi bi-eye text-base"></i>
                </button>
            </div>
            @error('password')
                <p class="mt-1.5 text-xs text-[#DC2626]">{{ $message }}</p>
            @enderror
        </div>

        {{-- Forgot password --}}
        @if (Route::has('password.request'))
            <div class="flex items-center justify-end text-sm pt-0.5">
                <a href="{{ route('password.request') }}" class="inline-flex items-center py-2 px-1 text-[13px] font-medium text-[#12296A] hover:text-[#0E2158] transition-colors focus:outline-none focus:underline" style="min-height: 44px;">
                    Quên mật khẩu?
                </a>
            </div>
        @endif

        <div class="pt-1.5">
            <button type="submit" id="loginSubmitBtn" class="auth-btn-primary w-full flex items-center justify-center gap-2 text-sm shadow-xs hover:shadow-md transition-all">
                <span>Đăng nhập</span>
                <i class="bi bi-arrow-right text-xs"></i>
            </button>
        </div>

        {{-- Divider --}}
        <div class="flex items-center gap-3 pt-1">
            <span class="flex-1 h-px bg-[#E5E7EB]"></span>
            <span class="text-[12px] font-medium text-[#6B7280] whitespace-nowrap">Hoặc tiếp tục với</span>
            <span class="flex-1 h-px bg-[#E5E7EB]"></span>
        </div>

        {{-- Social buttons (Official brand SVGs) --}}
        <div class="grid grid-cols-3 gap-3">
            <button type="button" class="auth-btn-social" title="Tiếp tục với Google" aria-label="Tiếp tục với Google">
                <i class="bi bi-google text-lg" aria-hidden="true"></i>
            </button>
            <button type="button" class="auth-btn-social" title="Tiếp tục với Microsoft 365" aria-label="Tiếp tục với Microsoft 365">
                <i class="bi bi-microsoft text-lg" aria-hidden="true"></i>
            </button>
            <button type="button" class="auth-btn-social" title="Tiếp tục với Apple" aria-label="Tiếp tục với Apple">
                <i class="bi bi-apple text-lg" aria-hidden="true"></i>
            </button>
        </div>

        {{-- Enterprise Account Note --}}
        <div class="text-center pt-2">
            <p class="text-xs sm:text-sm text-[#6B7280]">
                Tài khoản chưa được kích hoạt?
                <button type="button" onclick="openContactHrModal()" class="font-semibold text-[#12296A] hover:text-[#0E2158] underline-offset-2 hover:underline ml-1">
                    Liên hệ HR
                </button>
            </p>
        </div>

        {{-- Trust & Security Notice --}}
        <div class="pt-3.5 border-t border-slate-100/90 flex items-center justify-center gap-1.5 text-[11px] font-medium text-[#64748B]">
            <i class="bi bi-shield-check text-emerald-600 text-xs"></i>
            <span>{{ $activeTheme['content']['trustLine'] ?? 'Hệ thống nội bộ TON Capital · Bảo mật thông tin' }}</span>
        </div>
    </form>

    {{-- Modal liên hệ HR --}}
    <div id="contactHrModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs" onclick="if(event.target === this) closeContactHrModal()">
        <div class="bg-white rounded-2xl p-6 w-full max-w-sm shadow-xl border border-slate-100 text-center relative animate-in fade-in zoom-in-95 duration-150">
            <button type="button" onclick="closeContactHrModal()" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600" aria-label="Đóng">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
            <div class="w-12 h-12 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center mx-auto mb-3">
                <i class="bi bi-headset text-xl"></i>
            </div>
            <h3 class="text-base font-bold text-[#111827]">Hỗ trợ tài khoản TON-HR</h3>
            <p class="text-xs text-[#6B7280] mt-1 leading-relaxed">
                Tài khoản hệ thống TON-HR được quản lý và cấp phát nội bộ bởi phòng Nhân sự &amp; Ban quản trị.
            </p>
            <div class="mt-4 p-3.5 bg-slate-50 rounded-xl text-left space-y-2.5 text-xs text-[#374151]">
                <div class="flex items-center gap-2.5">
                    <i class="bi bi-envelope-fill text-[#12296A]"></i>
                    <span>Email: <a href="mailto:hr@toncapital.net" class="font-semibold text-[#12296A] hover:underline">hr@toncapital.net</a></span>
                </div>
                <div class="flex items-center gap-2.5">
                    <i class="bi bi-building-fill text-[#12296A]"></i>
                    <span>Bộ phận: <span class="font-semibold">Phòng Nhân sự TON Capital</span></span>
                </div>
                <div class="flex items-center gap-2.5">
                    <i class="bi bi-shield-lock-fill text-emerald-600"></i>
                    <span class="text-[#6B7280]">Chỉ áp dụng cho cán bộ nhân viên nội bộ</span>
                </div>
            </div>
            <button type="button" onclick="closeContactHrModal()" class="mt-4 w-full py-2.5 rounded-xl bg-[#12296A] hover:bg-[#0E2158] text-xs font-semibold text-white transition-colors">
                Đã hiểu
            </button>
        </div>
    </div>

    <script>
        function openContactHrModal() {
            var modal = document.getElementById('contactHrModal');
            if (modal) modal.classList.remove('hidden');
        }
        function closeContactHrModal() {
            var modal = document.getElementById('contactHrModal');
            if (modal) modal.classList.add('hidden');
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeContactHrModal();
            }
        });

        (function () {
            var form = document.getElementById('loginForm');
            var submitBtn = document.getElementById('loginSubmitBtn');
            var latInput = document.getElementById('loginLat');
            var lngInput = document.getElementById('loginLng');
            var locationResolved = false;

            if (!form) return;

            form.addEventListener('submit', function (e) {
                if (locationResolved || !navigator.geolocation) {
                    return;
                }
                e.preventDefault();
                if (submitBtn) submitBtn.disabled = true;

                navigator.geolocation.getCurrentPosition(
                    function (pos) {
                        latInput.value = pos.coords.latitude;
                        lngInput.value = pos.coords.longitude;
                        locationResolved = true;
                        if (submitBtn) submitBtn.disabled = false;
                        form.submit();
                    },
                    function () {
                        locationResolved = true;
                        if (submitBtn) submitBtn.disabled = false;
                        form.submit();
                    },
                    { enableHighAccuracy: true, timeout: 5000 }
                );
            });
        })();
    </script>
@endsection
