{{-- Menu (nhóm cha -> mục con) lấy từ MỘT nguồn: App\Support\Navigation\SidebarMenu,
     render bởi components/sidebar-menu.blade.php (dùng chung desktop + panel mobile + menu mobile + tìm kiếm topbar). --}}

<!-- Left sidebar (desktop) -->
@php
    // Desktop: thanh rail (module) + panel mục con của module đang chọn. Server render: chỉ panel của module hiện tại.
    $railModules = \App\Support\Navigation\SidebarMenu::modules(\App\Support\Navigation\SidebarMenu::forUser(auth()->user()));
    $railCurrent = \App\Support\Navigation\SidebarMenu::currentModule($railModules);
    $railModule = collect($railModules)->firstWhere('key', $railCurrent) ?? ($railModules[0] ?? null);
@endphp
<aside id="left-panel" data-current-module="{{ $railCurrent }}"
    class="hidden lg:flex relative shrink-0 bg-white dark:bg-slate-800 border-r border-slate-200 dark:border-slate-700 flex-row overflow-visible">

    <!-- Thu nhỏ / mở rộng sidebar (chỉ desktop): thu nhỏ = chỉ còn thanh rail -->
    <button type="button" onclick="toggleSidebar()" title="Thu nhỏ/mở rộng menu" aria-label="Thu nhỏ/mở rộng menu"
        class="sidebar-toggle-btn hidden lg:flex absolute -right-3 top-6 z-10 w-6 h-6 items-center justify-center rounded-full bg-white dark:bg-slate-700 border border-slate-200 dark:border-slate-600 text-slate-500 dark:text-slate-300 shadow-sm hover:bg-slate-50 dark:hover:bg-slate-600">
        <i class="bi bi-chevron-left text-xs"></i>
    </button>

    <!-- Rail: logo, module, tài khoản -->
    <div class="sidebar-rail flex w-[76px] shrink-0 flex-col">
        <a href="{{ route('dashboard') }}" aria-label="TonHRM — Trang chủ" class="sidebar-brand flex h-[70px] shrink-0 items-center justify-center border-b border-slate-100 dark:border-slate-700">
            <span class="sidebar-brand-full"><x-tonhrm-logo type="primary" class="h-10 w-auto" /></span><span class="sidebar-brand-mark"><x-tonhrm-logo type="submark" class="h-9 w-9" /></span>
        </a>
        <nav class="sidebar-rail-nav flex-1 min-h-0 space-y-1 overflow-y-auto px-2 py-3" aria-label="Khu vực chức năng">
            @foreach ($railModules as $module)
                {{-- Nhân sự có menu riêng trong trang; Tài sản chỉ có một trang: cả hai là link thẳng. --}}
                @if (in_array($module['key'], ['hr', 'assets'], true))
                    <a href="{{ $module['url'] }}" title="{{ $module['label'] }}" data-module="{{ $module['key'] }}"
                       @if ($module['key'] === $railCurrent) aria-current="page" data-active="true" @endif
                       class="sidebar-rail-btn focus:outline-none focus-visible:ring-2 focus-visible:ring-white/70">
                        <i class="bi {{ $module['icon'] }} sidebar-rail-icon" aria-hidden="true"></i>
                        <span class="sidebar-rail-label">{{ $module['label'] }}</span>
                        @if ($module['badge'] > 0)<span class="sidebar-rail-badge" aria-label="{{ $module['badge'] }} mục cần chú ý">{{ $module['badge'] > 99 ? '99+' : $module['badge'] }}</span>@endif
                    </a>
                @else
                    <details class="sidebar-module" data-module-key="{{ $module['key'] }}">
                        <summary class="sidebar-rail-btn sidebar-module-summary" @if ($module['key'] === $railCurrent) data-active="true" @endif title="{{ $module['label'] }}">
                            <i class="bi {{ $module['icon'] }} sidebar-rail-icon" aria-hidden="true"></i>
                            <span class="sidebar-rail-label">{{ $module['label'] }}</span>
                            @if ($module['badge'] > 0)<span class="sidebar-rail-badge" aria-label="{{ $module['badge'] }} mục cần chú ý">{{ $module['badge'] > 99 ? '99+' : $module['badge'] }}</span>@endif
                            <i class="bi bi-chevron-down sidebar-module-chevron" aria-hidden="true"></i>
                        </summary>
                        <div class="sidebar-inline-items" aria-label="{{ $module['label'] }}">
                            @foreach ($module['groups'] as $group)
                                @include('components.sidebar-links', ['items' => $group['items']])
                            @endforeach
                        </div>
                    </details>
                @endif
            @endforeach
            @if(session('impersonator_id'))
                <form action="{{ route('impersonate.leave') }}" method="POST">
                    @csrf @method('DELETE')
                    <button type="submit" title="Thoát đăng nhập hộ" class="sidebar-rail-btn w-full text-amber-300">
                        <i class="bi bi-box-arrow-left sidebar-rail-icon" aria-hidden="true"></i>
                        <span class="sidebar-rail-label">Thoát hộ</span>
                    </button>
                </form>
            @endif
        </nav>
        @include('components.sidebar-account', ['accountVariant' => 'desktop'])
    </div>

</aside>

<script>
    (function () {
        var prefix = 'tonhrm.sidebar.module.{{ auth()->id() }}.';
        document.querySelectorAll('#left-panel details.sidebar-module[data-module-key]').forEach(function (group) {
            var key = prefix + group.dataset.moduleKey;
            try {
                var saved = localStorage.getItem(key);
                if (saved !== null) group.open = saved === '1';
            } catch (e) {}
            group.addEventListener('toggle', function () {
                try { localStorage.setItem(key, group.open ? '1' : '0'); } catch (e) {}
            });
        });
    })();
</script>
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

    // Máy tính bảng để dọc: rail chỉ đủ chỗ cho icon, nên chạm module thì hiện mục con ở khung cạnh rail.
    // Nhân sự là khu riêng: đang ở ngoài thì đi theo link, đã ở trong khu thì mở menu trượt của khu.
    (function () {
        const rail = document.getElementById('left-panel');
        const isDesktop = window.matchMedia('(min-width: 1024px)');
        const flyout = document.createElement('div');
        flyout.className = 'rail-flyout';
        flyout.id = 'rail-flyout';
        flyout.hidden = true;
        rail.append(flyout);
        let owner = null;
        function close() {
            if (owner) owner.removeAttribute('aria-expanded');
            owner = null;
            flyout.hidden = true;
        }
        rail.addEventListener('click', function (event) {
            if (isDesktop.matches) return;
            const link = event.target.closest('a.sidebar-rail-btn');
            if (link && link.dataset.module === 'hr' && link.dataset.active === 'true') {
                event.preventDefault();
                close();
                toggleMobilePanel();
                return;
            }
            const summary = event.target.closest('.sidebar-module-summary');
            if (!summary) return;
            event.preventDefault();
            const again = owner === summary;
            close();
            if (again) return;
            owner = summary;
            summary.setAttribute('aria-expanded', 'true');
            summary.setAttribute('aria-controls', 'rail-flyout');
            const title = document.createElement('p');
            title.className = 'rail-flyout-title';
            title.textContent = summary.title;
            const items = summary.parentElement.querySelector('.sidebar-inline-items').children;
            flyout.replaceChildren(title, ...Array.from(items, (item) => item.cloneNode(true)));
            flyout.hidden = false;
            flyout.style.top = Math.max(8, Math.min(summary.getBoundingClientRect().top, window.innerHeight - flyout.offsetHeight - 8)) + 'px';
        });
        document.addEventListener('click', function (event) { if (owner && !rail.contains(event.target)) close(); });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape' && owner) { const o = owner; close(); o.focus(); } });
        isDesktop.addEventListener('change', close);
    })();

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
