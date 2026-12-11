@php
    $hrModules = \App\Support\Navigation\SidebarMenu::modules(\App\Support\Navigation\SidebarMenu::forUser(auth()->user()));
    $hrCurrent = \App\Support\Navigation\SidebarMenu::currentModule($hrModules);
    $railModule = collect($hrModules)->firstWhere('key', 'hr');
@endphp
@if ($hrCurrent === 'hr' && $railModule)
    <div class="hr-page-sidebar flex flex-col">
        <nav class="flex-1 min-h-0 space-y-0.5 overflow-y-auto px-2 py-3" aria-label="{{ $railModule['label'] ?? 'Menu' }}" data-sidebar-menu="desktop">
            @if ($railModule)
                @php
                    $shortGroups = ['hr-overview' => 'Tổng quan', 'hr-profile' => 'Hồ sơ & Tổ chức', 'attendance' => 'Chấm công & Phép', 'insurance' => 'Bảo hiểm', 'accounts' => 'Tài khoản & Quyền'];
                    $shortItems = ['Bảng điều hành nhân sự' => 'Bảng điều hành'];
                    $panelGroups = array_map(function ($group) use ($shortGroups, $shortItems) {
                        $group['label'] = $shortGroups[$group['key']] ?? $group['label'];
                        $group['items'] = array_map(function ($item) use ($shortItems) {
                            $item['label'] = $shortItems[$item['label']] ?? $item['label'];
                            return $item;
                        }, $group['items']);
                        return $group;
                    }, $railModule['groups']);
                    $flatPanel = count($panelGroups) <= 3;
                    $panelAnyActive = collect($panelGroups)->contains('active', true);
                @endphp
                @foreach ($panelGroups as $group)
                    @if ($flatPanel)
                        <div class="sidebar-group sidebar-section {{ $group['active'] ? 'sidebar-group-active' : '' }}" data-group="{{ $group['key'] }}" data-section="{{ $group['section'] }}" @if($group['active']) data-has-active="1" @endif>
                            @if (count($panelGroups) > 1)
                                <p class="sidebar-section-label px-3 pb-1 {{ $loop->first ? 'pt-1' : 'pt-4' }} text-[10px] font-semibold uppercase tracking-wider">{{ $group['label'] }}</p>
                            @endif
                            <div class="space-y-0.5">
                                @include('components.sidebar-links', ['items' => $group['items']])
                            </div>
                        </div>
                    @else
                        @php
                            $panelId = 'sbg-desktop-'.$group['key'];
                            $groupOpen = $group['active'] || (! $panelAnyActive && $loop->first);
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
            @endif
        </nav>
    </div>
@endif
