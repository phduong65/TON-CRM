{{-- Menu (nhóm cha -> mục con) lấy từ MỘT nguồn: App\Support\Navigation\SidebarMenu,
     render bởi components/sidebar-menu.blade.php (dùng chung desktop + panel mobile + menu mobile + tìm kiếm topbar). --}}

<!-- Left sidebar (desktop) -->
<aside id="left-panel"
    class="hidden lg:flex relative w-[260px] shrink-0 bg-white dark:bg-slate-800 border-r border-slate-200 dark:border-slate-700 flex-col overflow-visible">

    <!-- Thu nhỏ / mở rộng sidebar (chỉ desktop) -->
    <button type="button" onclick="toggleSidebar()" title="Thu nhỏ/mở rộng menu"
        class="sidebar-toggle-btn hidden lg:flex absolute -right-3 top-6 z-10 w-6 h-6 items-center justify-center rounded-full bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-500 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-600">
        <i class="bi bi-chevron-left text-xs"></i>
    </button>

    <a href="{{ route('dashboard') }}" aria-label="TonHRM — Trang chủ" class="sidebar-brand flex h-[70px] shrink-0 items-center border-b border-slate-100 px-4 dark:border-slate-700">
        <span class="sidebar-brand-full"><x-tonhrm-logo type="primary" class="h-8 w-auto" /></span>
        <span class="sidebar-brand-mark hidden"><x-tonhrm-logo type="submark" class="h-8 w-8" /></span>
    </a>

    <!-- User Profile -->
    {{-- <div class="px-4 pt-5 pb-4 border-b border-slate-100 dark:border-slate-700 shrink-0">
        <div class="flex flex-col items-center text-center gap-1.5">
            <div
                class="w-14 h-14 rounded-xl bg-pcrm-100 dark:bg-pcrm-900/50 flex items-center justify-center text-pcrm-700 dark:text-pcrm-400 font-bold text-xl">
                {{ strtoupper(substr(auth()->user()->name, 0, 2)) }}
            </div>
            <p class="font-semibold text-slate-900 dark:text-white text-sm leading-snug">{{ auth()->user()->name }}</p>
            <p class="text-xs text-slate-400 dark:text-slate-500">
                @if (auth()->user()->hasRole('admin'))
                    Quản trị viên
                @elseif(auth()->user()->hasRole('director'))
                    Giám đốc
                @elseif(auth()->user()->hasRole('manager'))
                    Quản lý
                @elseif(auth()->user()->hasRole('team-leader'))
                    Trưởng nhóm
                @else
                    Nhân viên
                @endif
            </p>
        </div>
    </div> --}}

    <!-- Full navigation: nhóm cha thu gọn/mở, có mục con -->
    <nav class="flex-1 min-h-0 px-2 py-2 space-y-0.5 overflow-y-auto" aria-label="Menu chính" data-sidebar-menu="desktop">
        @include('components.sidebar-menu', ['variant' => 'desktop'])

        @if(session('impersonator_id'))
            <form action="{{ route('impersonate.leave') }}" method="POST" class="mt-2">
                @csrf @method('DELETE')
                <button type="submit"
                    class="sidebar-link sidebar-link-inactive w-full text-amber-600 dark:text-amber-400">
                    <i class="bi bi-box-arrow-left text-base"></i>
                    <span>Thoát đăng nhập hộ</span>
                </button>
            </form>
        @endif

    </nav>
    @include('components.sidebar-account', ['accountVariant' => 'desktop'])
</aside>

<!-- Mobile overlay -->
<div id="mobile-panel-overlay" class="hidden fixed inset-0 bg-black/40 z-40 lg:hidden" onclick="closeMobilePanel()">
</div>

<!-- Mobile slide-over panel -->
<aside id="mobile-panel"
    class="hidden fixed inset-y-0 left-0 w-64 bg-white dark:bg-slate-800 border-r border-slate-200 dark:border-slate-700 flex-col overflow-y-auto z-50 lg:hidden">

    <div class="px-4 pt-4 pb-3 border-b border-slate-100 dark:border-slate-700 shrink-0">
        <div class="flex items-center gap-3">
            <a href="{{ route('profile.show') }}" class="flex items-center gap-3 min-w-0 flex-1 group hover:opacity-80 transition-all" onclick="closeMobilePanel()">
                @if(auth()->user()->avatar)
                    <img src="{{ asset(auth()->user()->avatar) }}" alt="{{ auth()->user()->name }}"
                        class="w-9 h-9 rounded-xl object-cover shrink-0">
                @else
                    <div
                        class="w-9 h-9 rounded-xl bg-pcrm-100 dark:bg-pcrm-900/50 flex items-center justify-center text-pcrm-700 dark:text-pcrm-400 font-bold text-sm shrink-0">
                        {{ strtoupper(substr(auth()->user()->name, 0, 2)) }}
                    </div>
                @endif
                <div class="min-w-0">
                    <p class="font-semibold text-slate-900 dark:text-white text-sm truncate group-hover:text-pcrm-600 transition-colors">{{ auth()->user()->name }}</p>
                    <p class="text-xs text-slate-400 truncate">{{ auth()->user()->email }}</p>
                </div>
            </a>
            <button aria-label="Đóng" onclick="closeMobilePanel()"
                class="shrink-0 w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700">
                <i class="bi bi-x text-base"></i>
            </button>
        </div>
    </div>

    <nav class="flex-1 min-h-0 px-3 py-3 space-y-0.5 overflow-y-auto" aria-label="Menu chính (di động)" data-sidebar-menu="panel">
        @include('components.sidebar-menu', ['variant' => 'panel'])

        @if(session('impersonator_id'))
            <form action="{{ route('impersonate.leave') }}" method="POST" class="mt-2">
                @csrf @method('DELETE')
                <button type="submit"
                    class="sidebar-link sidebar-link-inactive w-full text-amber-600 dark:text-amber-400">
                    <i class="bi bi-box-arrow-left text-base"></i><span>Thoát đăng nhập hộ</span>
                </button>
            </form>
        @endif

    </nav>
    @include('components.sidebar-account', ['accountVariant' => 'mobile'])
</aside>

<script>
    function toggleMobilePanel(e) {
        const panel = document.getElementById('mobile-panel');
        const overlay = document.getElementById('mobile-panel-overlay');
        const isHidden = panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !isHidden);
        panel.classList.toggle('flex', isHidden);
        overlay.classList.toggle('hidden', !isHidden);
        const trigger = e && e.currentTarget;
        if (trigger) trigger.setAttribute('aria-expanded', isHidden ? 'true' : 'false');
        document.body.classList.toggle('overflow-hidden', isHidden);
    }

    function closeMobilePanel() {
        const panel = document.getElementById('mobile-panel');
        const overlay = document.getElementById('mobile-panel-overlay');
        panel.classList.add('hidden');
        panel.classList.remove('flex');
        overlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    // ── Thu nhỏ sidebar (desktop only — state lưu ở localStorage) ──────────
    // Khi thu nhỏ, mỗi nhóm chỉ còn icon; rê chuột/click/focus icon nhóm để mở flyout mục con
    // (xử lý trong public/js/sidebar-menu.js).
    function toggleSidebar() {
        const collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
        try { localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0'); } catch (e) {}
        if (window.SidebarMenu) window.SidebarMenu.onCollapseChange(collapsed);
    }
</script>
<script src="{{ asset('js/sidebar-menu.js') }}?v={{ @filemtime(public_path('js/sidebar-menu.js')) }}"></script>
