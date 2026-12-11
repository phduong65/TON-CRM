{{--
    Menu điều hướng dạng nhóm cha → mục con, render từ MỘT nguồn cấu hình duy nhất
    (App\Support\Navigation\SidebarMenu). Tham số:
      $variant  : 'desktop' (sidebar #left-panel) | 'panel' (panel trượt #mobile-panel) | 'directory' (menu mobile dạng thư mục)
      $sections : (chỉ 'directory') các section cần hiện, mặc định ['hr']
      $excludeGroups / $excludeItems : (chỉ 'directory') khoá nhóm / khoá mục (tên route) bỏ qua vì trang đã có sẵn
    Trạng thái mở ban đầu do server quyết định (nhóm chứa trang hiện tại luôn mở); phần thu/mở của các
    nhóm còn lại do public/js/sidebar-menu.js lưu ở localStorage.
--}}
@php
    $variant = $variant ?? 'desktop';
    $menuGroups = \App\Support\Navigation\SidebarMenu::forUser(auth()->user());
    // Khu vực (main | hr): desktop + panel chỉ hiện nhóm của khu vực hiện tại; 'directory' (menu mobile) hiện đủ.
    $navArea = null;
    $navAreas = [];
    if ($variant !== 'directory') {
        $navAreas = \App\Support\Navigation\SidebarMenu::areasOf($menuGroups);
        $navArea = \App\Support\Navigation\SidebarMenu::currentArea();
        if (! in_array($navArea, $navAreas, true) && $navAreas !== []) {
            $navArea = $navAreas[0];
        }
        $menuGroups = \App\Support\Navigation\SidebarMenu::filterByArea($menuGroups, $navArea);
    }
    if ($variant === 'directory') {
        $directorySections = $sections ?? ['hr'];
        $skipGroups = $excludeGroups ?? [];
        $skipItems = $excludeItems ?? [];
        $menuGroups = collect($menuGroups)
            ->filter(fn ($g) => in_array($g['section'], $directorySections, true) && ! in_array($g['key'], $skipGroups, true))
            ->map(function ($g) use ($skipItems) {
                $g['items'] = array_values(array_filter($g['items'], fn ($i) => ! in_array($i['key'], $skipItems, true)));

                return $g;
            })
            ->filter(fn ($g) => $g['items'] !== [])
            ->values()
            ->all();
    }
    $anyGroupActive = collect($menuGroups)->contains('active', true);
    $previousSection = null;
@endphp

@if ($navArea !== null && count($navAreas) > 1)
    <div class="sidebar-area-switch mb-2 flex gap-1 rounded-xl bg-slate-100 p-1 dark:bg-slate-900/60" role="group" aria-label="Chuyển khu vực">
        @foreach ([
            'main' => ['label' => 'Thưởng phạt', 'title' => 'Thưởng phạt & Hệ thống', 'icon' => 'bi-trophy', 'url' => route('dashboard')],
            'hr' => ['label' => 'Nhân sự', 'title' => 'Nhân sự & Lương', 'icon' => 'bi-people', 'url' => route('hr.home')],
        ] as $areaKey => $areaTab)
            <a href="{{ $areaTab['url'] }}" title="{{ $areaTab['title'] }}" aria-label="{{ $areaTab['title'] }}" data-area="{{ $areaKey }}"
                @if ($navArea === $areaKey) aria-current="true" @endif
                class="flex flex-1 min-w-0 items-center justify-center gap-1.5 rounded-lg px-2 py-1.5 text-[12px] font-semibold leading-tight transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 {{ $navArea === $areaKey ? 'bg-white text-pcrm-700 shadow-sm dark:bg-slate-700 dark:text-pcrm-300' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200' }}">
                <i class="bi {{ $areaTab['icon'] }} shrink-0" aria-hidden="true"></i>
                <span class="sidebar-area-label truncate">{{ $areaTab['label'] }}</span>
            </a>
        @endforeach
    </div>
@endif

@foreach ($menuGroups as $group)
    @php $panelId = 'sbg-'.$variant.'-'.$group['key']; @endphp

    @if ($variant === 'directory')
        <div data-menu-group="{{ $group['key'] }}" class="menu-group menu-group-collapsed">
            <button type="button" class="menu-category-head menu-group-toggle w-full text-left" aria-expanded="false" aria-controls="{{ $panelId }}">
                <span class="menu-category-icon"><i class="bi {{ $group['icon'] }}" aria-hidden="true"></i></span>
                <span class="menu-category-name">{{ $group['label'] }}</span>
                <span class="menu-category-count" aria-hidden="true"></span>
                <i class="bi bi-chevron-right menu-category-chevron" aria-hidden="true"></i>
            </button>
            <div id="{{ $panelId }}" class="grid grid-cols-2 gap-2.5">
                @foreach ($group['items'] as $item)
                    <a href="{{ $item['url'] }}" @if($item['newtab']) target="_blank" rel="noopener" @endif class="flex items-center justify-between gap-2 px-3 py-3 min-h-[60px] bg-white dark:bg-slate-900 rounded-2xl border border-pcrm-100/70 dark:border-slate-800 shadow-[0_2px_12px_rgba(37,99,235,0.06)] active:scale-[0.98] transition">
                        <div class="flex items-center gap-2 min-w-0"><div class="w-8 h-8 shrink-0 text-pcrm-600 dark:text-pcrm-400 flex items-center justify-center"><i class="bi {{ $item['icon'] }} text-[24px]" aria-hidden="true"></i></div><span class="text-[13px] font-semibold text-pcrm-900 dark:text-slate-200 leading-tight">{{ $item['label'] }}</span></div>
                        <div class="flex items-center gap-2">
                            @if (($item['badge'] ?? 0) > 0)
                                <span class="inline-flex items-center justify-center px-1.5 py-0.5 text-[9px] font-bold rounded-full bg-red-500 text-white leading-none">{{ $item['badge'] > 99 ? '99+' : $item['badge'] }}</span>
                            @endif
                            <i class="bi bi-chevron-right text-xs text-slate-400 dark:text-slate-500" aria-hidden="true"></i>
                        </div>
                    </a>
                @endforeach
            </div>
        </div>
    @else
        @if ($navArea === null && $group['section'] === 'hr' && $previousSection !== 'hr')
            <p class="sidebar-section-label px-3 pb-1 pt-4 text-[10px] font-semibold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Nhân sự (HR)</p>
        @elseif ($navArea === null && $group['section'] !== 'hr' && $previousSection === 'hr')
            <p class="sidebar-section-label px-3 pb-1 pt-4 text-[10px] font-semibold text-slate-400 dark:text-slate-500 uppercase tracking-wider">Vận hành &amp; hệ thống</p>
        @endif
        @php
            $previousSection = $group['section'];
            $groupOpen = $group['active'] || (! $anyGroupActive && $loop->first);
        @endphp
        <div class="sidebar-group {{ $group['active'] ? 'sidebar-group-active' : '' }}" data-group="{{ $group['key'] }}" data-section="{{ $group['section'] }}" @if($group['active']) data-has-active="1" @endif>
            <button type="button" data-sidebar-group-toggle aria-expanded="{{ $groupOpen ? 'true' : 'false' }}" aria-controls="{{ $panelId }}" title="{{ $group['label'] }}"
                class="sidebar-group-toggle flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-left text-[13px] font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50 focus:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500 transition-colors">
                <i class="bi {{ $group['icon'] }} sidebar-group-icon text-base shrink-0" aria-hidden="true"></i>
                <span class="sidebar-group-label flex-1 min-w-0 truncate">{{ $group['label'] }}</span>
                <i class="bi bi-chevron-down sidebar-group-chevron text-[11px] shrink-0 transition-transform" aria-hidden="true"></i>
            </button>
            <div id="{{ $panelId }}" role="group" aria-label="{{ $group['label'] }}" class="sidebar-group-items ml-4 mt-0.5 space-y-0.5 border-l border-slate-200 pl-2 dark:border-slate-700 {{ $groupOpen ? '' : 'hidden' }}">
                @include('components.sidebar-links', ['items' => $group['items']])
            </div>
        </div>
    @endif
@endforeach
