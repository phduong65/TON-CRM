@extends('layouts.admin')

@section('title', 'Vai trò & Quyền hạn')
@section('page-title', 'Vai trò & Quyền hạn')
@section('breadcrumb', 'Quản trị')
@section('page-subtitle', 'Quản lý nhóm vai trò, phạm vi quyền hạn và cấu hình bảo mật tài khoản')

@section('page-actions')
    <div class="flex items-center gap-2">
        <a href="{{ route('users.index') }}"
           class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-700 shadow-sm transition-all">
            <i class="bi bi-people text-slate-500"></i>
            <span class="hidden sm:inline">Quản lý người dùng</span>
        </a>
        <button type="button" onclick="openModal('createRoleModal')"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-[#2F55E7] hover:bg-[#2546c7] rounded-xl shadow-sm transition-all">
            <i class="bi bi-plus-lg"></i>
            <span>Thêm vai trò</span>
        </button>
    </div>
@endsection

@section('content')
@php
    $totalSystemPerms = collect($permissionGroups)->sum(fn($g) => count($g));
    $systemRoleNames = ['admin', 'director', 'manager', 'hr', 'team_leader', 'staff', 'employee'];
    $systemRolesCount = $roles->whereIn('name', $systemRoleNames)->count();
    $customRolesCount = $roles->whereNotIn('name', $systemRoleNames)->count();

    // Map permission keys to human-readable Vietnamese labels and module groups
    $permToLabel = [];
    $permToGroup = [];
    foreach ($permissionGroups as $gName => $perms) {
        foreach ($perms as $pKey => $pLabel) {
            $permToLabel[$pKey] = $pLabel;
            $permToGroup[$pKey] = $gName;
        }
    }

    $roleMetaMap = [
        'admin' => [
            'title'     => 'Quản trị viên',
            'desc'      => 'Toàn quyền quản trị hệ thống, dữ liệu, người dùng và cài đặt lõi.',
            'badge'     => 'Toàn quyền',
            'icon'      => 'bi-shield-fill',
            'color'     => 'text-[#C94758]',
            'bgLight'   => 'bg-rose-50 border-rose-100 text-[#C94758] dark:bg-rose-950/30 dark:border-rose-900/50 dark:text-rose-400',
            'iconBg'    => 'bg-rose-100 text-[#C94758] dark:bg-rose-950/50 dark:text-rose-400',
            'barColor'  => 'bg-[#C94758]',
        ],
        'manager' => [
            'title'     => 'Quản lý',
            'desc'      => 'Duyệt phiếu phạt/thưởng, quản lý nhân sự, ca làm và báo cáo vận hành.',
            'badge'     => 'Vận hành',
            'icon'      => 'bi-person-badge-fill',
            'color'     => 'text-[#2F55E7]',
            'bgLight'   => 'bg-blue-50 border-blue-100 text-[#2F55E7] dark:bg-blue-950/30 dark:border-blue-900/50 dark:text-blue-400',
            'iconBg'    => 'bg-blue-100 text-[#2F55E7] dark:bg-blue-950/50 dark:text-blue-400',
            'barColor'  => 'bg-[#2F55E7]',
        ],
        'director' => [
            'title'     => 'Giám đốc',
            'desc'      => 'Xem báo cáo tổng hợp, giám sát toàn diện chi nhánh và duyệt cấp cao.',
            'badge'     => 'Ban giám đốc',
            'icon'      => 'bi-briefcase-fill',
            'color'     => 'text-[#1686B8]',
            'bgLight'   => 'bg-cyan-50 border-cyan-100 text-[#1686B8] dark:bg-cyan-950/30 dark:border-cyan-900/50 dark:text-cyan-400',
            'iconBg'    => 'bg-cyan-100 text-[#1686B8] dark:bg-cyan-950/50 dark:text-cyan-400',
            'barColor'  => 'bg-[#1686B8]',
        ],
        'hr' => [
            'title'     => 'Nhân sự (HR)',
            'desc'      => 'Quản lý hồ sơ nhân viên, xếp ca, chấm công, nghỉ phép và phép năm.',
            'badge'     => 'Nhân sự',
            'icon'      => 'bi-people-fill',
            'color'     => 'text-[#168A63]',
            'bgLight'   => 'bg-emerald-50 border-emerald-100 text-[#168A63] dark:bg-emerald-950/30 dark:border-emerald-900/50 dark:text-emerald-400',
            'iconBg'    => 'bg-emerald-100 text-[#168A63] dark:bg-emerald-950/50 dark:text-emerald-400',
            'barColor'  => 'bg-[#168A63]',
        ],
        'team_leader' => [
            'title'     => 'Trưởng nhóm',
            'desc'      => 'Điều hành đội ngũ, quản lý ca làm việc, theo dõi chấm công và đề xuất xử lý.',
            'badge'     => 'Điều hành',
            'icon'      => 'bi-diagram-3-fill',
            'color'     => 'text-[#C98219]',
            'bgLight'   => 'bg-amber-50 border-amber-100 text-[#C98219] dark:bg-amber-950/30 dark:border-amber-900/50 dark:text-amber-400',
            'iconBg'    => 'bg-amber-100 text-[#C98219] dark:bg-amber-950/50 dark:text-amber-400',
            'barColor'  => 'bg-[#C98219]',
        ],
        'staff' => [
            'title'     => 'Nhân viên',
            'desc'      => 'Tự chấm công, xem lịch làm việc cá nhân, tạo đơn nghỉ phép và xem điểm số.',
            'badge'     => 'Nhân viên',
            'icon'      => 'bi-person-fill',
            'color'     => 'text-slate-600 dark:text-slate-400',
            'bgLight'   => 'bg-slate-100 border-slate-200 text-slate-700 dark:bg-slate-800 dark:border-slate-700 dark:text-slate-300',
            'iconBg'    => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
            'barColor'  => 'bg-slate-500',
        ],
    ];

    $moduleIcons = [
        'Nhân viên'           => 'bi-person',
        'Đội nhóm'            => 'bi-people',
        'Chi nhánh'           => 'bi-building',
        'Vi phạm'             => 'bi-exclamation-octagon',
        'Xử phạt'             => 'bi-slash-circle',
        'Khen thưởng'         => 'bi-award',
        'Báo cáo chéo'        => 'bi-file-earmark-text',
        'Quy chế'             => 'bi-journal-text',
        'Khiếu nại'           => 'bi-chat-square-dots',
        'Ca làm việc'         => 'bi-clock-history',
        'Xếp ca'              => 'bi-calendar3-week',
        'Điểm chấm công'      => 'bi-geo-alt',
        'Chấm công'           => 'bi-clock',
        'Xác nhận công'       => 'bi-calendar-check',
        'Nghỉ phép & Đổi ca'  => 'bi-calendar-range',
        'Yêu cầu khác'        => 'bi-send',
        'Phép năm'            => 'bi-calendar-heart',
        'Ngày nghỉ lễ'        => 'bi-calendar-event',
        'Xuất báo cáo Excel'  => 'bi-file-earmark-spreadsheet',
        'Hệ thống'            => 'bi-gear',
    ];

    $myPerms = auth()->user()->getAllPermissions()->pluck('name')->sort()->values();
    $myGroupedPerms = [];
    foreach ($myPerms as $pName) {
        $gName = $permToGroup[$pName] ?? 'Khác';
        $myGroupedPerms[$gName][] = [
            'name'  => $pName,
            'label' => $permToLabel[$pName] ?? $pName,
        ];
    }

    $myRoleNames = auth()->user()->roles->map(fn($r) => match($r->name) {
        'admin'       => 'Quản trị viên',
        'director'    => 'Giám đốc',
        'manager'     => 'Quản lý',
        'hr'          => 'Nhân sự (HR)',
        'team_leader' => 'Trưởng nhóm',
        'staff'       => 'Nhân viên',
        default       => $r->name,
    });
@endphp

<div class="space-y-6 font-sans">

    {{-- 1. Compact KPI Summary Bar (Chuẩn style TON-HR) --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white dark:bg-slate-800 rounded-2xl p-4 shadow-sm border border-slate-200/80 dark:border-slate-700/80">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Tổng vai trò</p>
                <span class="w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-900/30 text-[#2F55E7] dark:text-blue-400 flex items-center justify-center text-sm">
                    <i class="bi bi-shield-check"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ $roles->count() }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5">
                {{ $systemRolesCount }} hệ thống • {{ $customRolesCount }} tùy chỉnh
            </p>
        </div>

        <div class="bg-white dark:bg-slate-800 rounded-2xl p-4 shadow-sm border border-slate-200/80 dark:border-slate-700/80">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Đã gán người dùng</p>
                <span class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-900/30 text-[#168A63] dark:text-emerald-400 flex items-center justify-center text-sm">
                    <i class="bi bi-people-fill"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ $roles->sum('users_count') }}</div>
            <a href="{{ route('users.index') }}" class="text-[11px] text-[#2F55E7] dark:text-blue-400 hover:underline mt-0.5 inline-flex items-center gap-1 font-medium">
                <span>Xem danh sách tài khoản</span>
                <i class="bi bi-arrow-right text-[10px]"></i>
            </a>
        </div>

        <div class="bg-white dark:bg-slate-800 rounded-2xl p-4 shadow-sm border border-slate-200/80 dark:border-slate-700/80">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Quyền hạn hệ thống</p>
                <span class="w-8 h-8 rounded-xl bg-amber-50 dark:bg-amber-900/30 text-[#C98219] dark:text-amber-400 flex items-center justify-center text-sm">
                    <i class="bi bi-key-fill"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ $totalSystemPerms }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5">
                Phân bổ trên {{ count($permissionGroups) }} phân hệ
            </p>
        </div>

        <div class="bg-white dark:bg-slate-800 rounded-2xl p-4 shadow-sm border border-slate-200/80 dark:border-slate-700/80">
            <div class="flex items-center justify-between">
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">Quyền của bạn</p>
                <span class="w-8 h-8 rounded-xl bg-rose-50 dark:bg-rose-900/30 text-[#C94758] dark:text-rose-400 flex items-center justify-center text-sm">
                    <i class="bi bi-person-badge-fill"></i>
                </span>
            </div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1">{{ $myPerms->count() }}</div>
            <p class="text-[11px] text-slate-400 mt-0.5 truncate" title="{{ $myRoleNames->implode(', ') }}">
                {{ $myRoleNames->implode(', ') ?: 'Chưa gán vai trò' }}
            </p>
        </div>
    </div>

    {{-- 2. Navigation Tab Switcher & Filter Toolbar --}}
    <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-700/80 p-3 sm:p-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            {{-- Tabs --}}
            <nav class="flex items-center gap-1.5 p-1 bg-slate-100 dark:bg-slate-900/60 rounded-xl self-start sm:self-auto" role="tablist">
                <button type="button" onclick="switchRoleView('cards')" id="tabBtnCards"
                        class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center gap-2 bg-white dark:bg-slate-800 text-[#2F55E7] dark:text-blue-400 shadow-sm">
                    <i class="bi bi-grid-fill"></i>
                    <span>Danh sách vai trò</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-blue-50 dark:bg-blue-900/40 text-[#2F55E7] dark:text-blue-400 font-semibold">
                        {{ $roles->count() }}
                    </span>
                </button>
                <button type="button" onclick="switchRoleView('matrix')" id="tabBtnMatrix"
                        class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center gap-2 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white">
                    <i class="bi bi-table"></i>
                    <span>Ma trận phân quyền</span>
                </button>
                <button type="button" onclick="switchRoleView('my-perms')" id="tabBtnMyPerms"
                        class="tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center gap-2 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white">
                    <i class="bi bi-shield-check"></i>
                    <span>Quyền của tôi</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-semibold">
                        {{ $myPerms->count() }}
                    </span>
                </button>
            </nav>

            {{-- Filter & Search Input --}}
            <div class="flex items-center gap-2 self-stretch sm:self-auto sm:w-80">
                <div class="relative flex-1">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" id="roleLiveSearch" oninput="filterRoles()"
                           placeholder="Tìm kiếm vai trò..."
                           class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-700 text-slate-800 dark:text-white pl-8.5 pr-8 py-2 focus:ring-2 focus:ring-[#2F55E7]">
                    <button type="button" id="clearRoleSearch" aria-label="Xóa từ khóa tìm kiếm" onclick="clearSearch()" class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                        <i class="bi bi-x-circle-fill text-xs"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ======================================================== --}}
    {{-- TAB 1: DANH SÁCH VAI TRÒ (ROLE CARDS)                     --}}
    {{-- ======================================================== --}}
    <div id="viewRoleCards" class="view-panel transition-all">
        <div id="roleGrid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @forelse($roles as $role)
                @php
                    $isSystem = in_array($role->name, $systemRoleNames);
                    $meta = $roleMetaMap[$role->name] ?? [
                        'title'     => ucwords(str_replace(['_', '-'], ' ', $role->name)),
                        'desc'      => 'Nhóm quyền tùy chỉnh được thiết lập theo yêu cầu vận hành.',
                        'badge'     => 'Tùy chỉnh',
                        'icon'      => 'bi-shield',
                        'color'     => 'text-indigo-600 dark:text-indigo-400',
                        'bgLight'   => 'bg-indigo-50 border-indigo-100 text-indigo-700 dark:bg-indigo-950/30 dark:border-indigo-900/50 dark:text-indigo-300',
                        'iconBg'    => 'bg-indigo-100 text-indigo-600 dark:bg-indigo-950/50 dark:text-indigo-400',
                        'barColor'  => 'bg-indigo-600',
                    ];

                    $coveragePct = $totalSystemPerms > 0 ? round(($role->permissions_count / $totalSystemPerms) * 100) : 0;
                    $rolePermNames = $role->permissions->pluck('name')->all();

                    // Calculate module coverage
                    $moduleCoverages = [];
                    foreach ($permissionGroups as $gName => $gPerms) {
                        $matchCount = 0;
                        foreach (array_keys($gPerms) as $pKey) {
                            if (in_array($pKey, $rolePermNames, true)) {
                                $matchCount++;
                            }
                        }
                        if ($matchCount > 0) {
                            $moduleCoverages[$gName] = [
                                'count' => $matchCount,
                                'total' => count($gPerms),
                            ];
                        }
                    }

                    $searchCorpus = mb_strtolower($role->name . ' ' . $meta['title'] . ' ' . implode(' ', array_keys($moduleCoverages)));
                @endphp

                <div class="bg-white dark:bg-slate-800 rounded-2xl border border-slate-200/80 dark:border-slate-700/80 shadow-sm hover:shadow-md transition-all p-5 flex flex-col justify-between"
                     data-role-card
                     data-search-corpus="{{ $searchCorpus }}">

                    <div>
                        {{-- Card Header --}}
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="flex items-center gap-3">
                                <span class="w-11 h-11 rounded-2xl {{ $meta['iconBg'] }} flex items-center justify-center text-xl shrink-0">
                                    <i class="bi {{ $meta['icon'] }}"></i>
                                </span>
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                            {{ $meta['title'] }}
                                        </h3>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $meta['bgLight'] }}">
                                            {{ $meta['badge'] }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-400 mt-0.5">Mã: {{ $role->name }}</p>
                                </div>
                            </div>

                            {{-- Actions --}}
                            <div class="flex items-center gap-1">
                                @if($role->name !== 'admin')
                                    <button type="button"
                                            onclick='openEditRoleModal({{ json_encode(["id"=>$role->id,"name"=>$role->name,"permissions"=>$role->permissions->pluck("name")]) }})'
                                            class="w-8 h-8 flex items-center justify-center rounded-xl text-slate-500 hover:text-[#2F55E7] hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors"
                                            title="Sửa quyền">
                                        <i class="bi bi-pencil text-xs"></i>
                                    </button>
                                    <button type="button"
                                            onclick="confirmDeleteRole({{ $role->id }}, '{{ addslashes($meta['title']) }} ({{ $role->name }})', {{ $role->users_count }})"
                                            class="w-8 h-8 flex items-center justify-center rounded-xl text-slate-400 hover:text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30 transition-colors"
                                            title="Xóa vai trò">
                                        <i class="bi bi-trash text-xs"></i>
                                    </button>
                                @else
                                    <span class="px-2 py-0.5 rounded-lg bg-rose-50 text-[#C94758] dark:bg-rose-950/40 dark:text-rose-400 text-[10px] font-semibold border border-rose-100 dark:border-rose-900 flex items-center gap-1">
                                        <i class="bi bi-lock-fill text-[9px]"></i>
                                        <span>Bảo vệ</span>
                                    </span>
                                @endif
                            </div>
                        </div>

                        {{-- Role Description --}}
                        <p class="text-xs text-slate-500 dark:text-slate-400 line-clamp-2 leading-relaxed mb-4">
                            {{ $meta['desc'] }}
                        </p>

                        {{-- Stats Tile --}}
                        <div class="grid grid-cols-2 gap-2 p-3 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-100 dark:border-slate-700 text-xs mb-4">
                            <div>
                                <span class="text-slate-400 text-[11px] block">Phân quyền</span>
                                <span class="text-sm font-bold text-slate-900 dark:text-white">
                                    {{ $role->permissions_count }}
                                </span>
                                <span class="text-slate-400 text-[11px]">/ {{ $totalSystemPerms }} quyền</span>
                            </div>
                            <div class="border-l border-slate-200 dark:border-slate-700 pl-3">
                                <span class="text-slate-400 text-[11px] block">Người dùng</span>
                                @if($role->users_count > 0)
                                    <a href="{{ route('users.index', ['role' => $role->name]) }}"
                                       class="text-sm font-bold text-[#2F55E7] dark:text-blue-400 hover:underline inline-flex items-center gap-1">
                                        <span>{{ $role->users_count }} người</span>
                                        <i class="bi bi-arrow-up-right text-[10px]"></i>
                                    </a>
                                @else
                                    <span class="text-sm font-medium text-slate-400">0 người</span>
                                @endif
                            </div>
                        </div>

                        {{-- Permission Coverage Progress --}}
                        <div class="space-y-1.5 mb-4">
                            <div class="flex items-center justify-between text-[11px]">
                                <span class="text-slate-500 dark:text-slate-400 font-medium">Bao phủ quyền hạn</span>
                                <span class="font-bold text-slate-700 dark:text-slate-300">{{ $coveragePct }}%</span>
                            </div>
                            <div class="w-full bg-slate-100 dark:bg-slate-700 h-2 rounded-full overflow-hidden">
                                <div class="h-full rounded-full {{ $meta['barColor'] }} transition-all"
                                     style="width: {{ max(4, $coveragePct) }}%"></div>
                            </div>
                        </div>

                        {{-- Module Coverage Scope (Tiếng Việt) --}}
                        <div>
                            <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-2">
                                Phân hệ được cấp quyền ({{ count($moduleCoverages) }}/{{ count($permissionGroups) }})
                            </p>
                            <div class="flex flex-wrap gap-1.5">
                                @forelse(array_slice($moduleCoverages, 0, 4, true) as $modName => $modStat)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] font-medium bg-slate-100 dark:bg-slate-700/70 text-slate-700 dark:text-slate-300">
                                        <i class="bi {{ $moduleIcons[$modName] ?? 'bi-app' }} text-[10px] text-[#2F55E7]"></i>
                                        <span>{{ $modName }}</span>
                                        <span class="text-slate-400 text-[10px]">({{ $modStat['count'] }})</span>
                                    </span>
                                @empty
                                    <span class="text-xs text-slate-400 italic">Chưa cấp quyền nào</span>
                                @endforelse

                                @if(count($moduleCoverages) > 4)
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[10px] font-medium bg-slate-100 dark:bg-slate-700 text-slate-500 dark:text-slate-400">
                                        +{{ count($moduleCoverages) - 4 }} khác
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Footer Actions --}}
                    <div class="mt-5 pt-3 border-t border-slate-100 dark:border-slate-700/80 flex items-center justify-between gap-2">
                        @if($role->users_count > 0)
                            <a href="{{ route('users.index', ['role' => $role->name]) }}"
                               class="text-xs text-slate-500 hover:text-[#2F55E7] dark:hover:text-blue-400 flex items-center gap-1 transition-colors">
                                <i class="bi bi-people text-xs"></i>
                                <span>Xem người dùng</span>
                            </a>
                        @else
                            <span class="text-xs text-slate-400 italic">Chưa có người dùng</span>
                        @endif

                        @if($role->name !== 'admin')
                            <button type="button"
                                    onclick='openEditRoleModal({{ json_encode(["id"=>$role->id,"name"=>$role->name,"permissions"=>$role->permissions->pluck("name")]) }})'
                                    class="text-xs font-semibold text-[#2F55E7] dark:text-blue-400 hover:underline inline-flex items-center gap-1">
                                <span>Chỉnh sửa quyền</span>
                                <i class="bi bi-chevron-right text-[10px]"></i>
                            </button>
                        @else
                            <button type="button" onclick="switchRoleView('matrix')"
                                    class="text-xs font-semibold text-slate-500 hover:text-slate-700 dark:hover:text-slate-300 inline-flex items-center gap-1">
                                <span>Xem ma trận</span>
                                <i class="bi bi-chevron-right text-[10px]"></i>
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full bg-white dark:bg-slate-800 rounded-2xl p-12 text-center text-slate-400 border border-slate-200 dark:border-slate-700">
                    <i class="bi bi-shield-slash text-3xl block mb-2 opacity-50"></i>
                    <p class="font-semibold text-slate-700 dark:text-slate-300">Chưa có vai trò nào</p>
                </div>
            @endforelse
        </div>

        {{-- Empty Search Notice --}}
        <div id="roleSearchEmpty" class="hidden bg-white dark:bg-slate-800 rounded-2xl p-12 text-center text-slate-400 border border-slate-200 dark:border-slate-700 mt-4">
            <i class="bi bi-search text-3xl block mb-2 opacity-40"></i>
            <p class="font-semibold text-slate-700 dark:text-slate-300">Không tìm thấy vai trò phù hợp</p>
            <p class="text-xs text-slate-400 mt-1">Vui lòng thử lại với từ khóa khác.</p>
        </div>
    </div>

    {{-- ======================================================== --}}
    {{-- TAB 2: MA TRẬN PHÂN QUYỀN (RBAC MATRIX)                   --}}
    {{-- ======================================================== --}}
    <div id="viewRoleMatrix" class="view-panel hidden transition-all space-y-4">
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-700/80 overflow-hidden">
            <div class="p-4 bg-slate-50/60 dark:bg-slate-700/30 border-b border-slate-200 dark:border-slate-700 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i class="bi bi-table text-[#2F55E7]"></i>
                        <span>Ma trận phân quyền chi tiết</span>
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        So sánh quyền hạn được cấp giữa các vai trò trên từng phân hệ nghiệp vụ
                    </p>
                </div>
                <div class="relative sm:w-64">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-xs"></i>
                    <input type="text" id="matrixSearchInput" oninput="filterMatrix()"
                           placeholder="Lọc quyền hạn trong ma trận..."
                           class="w-full text-xs rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-700 text-slate-800 dark:text-white pl-8.5 pr-3 py-1.5 focus:ring-2 focus:ring-[#2F55E7]">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-100/80 dark:bg-slate-700/60 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 font-semibold">
                            <th class="py-3 px-4 min-w-[260px] sticky left-0 z-10 bg-slate-100 dark:bg-slate-700 shadow-[1px_0_0_0_rgba(0,0,0,0.06)]">
                                Phân hệ & Quyền hạn
                            </th>
                            @foreach($roles as $role)
                                @php
                                    $meta = $roleMetaMap[$role->name] ?? [
                                        'title' => ucwords(str_replace(['_', '-'], ' ', $role->name)),
                                    ];
                                @endphp
                                <th class="py-3 px-3 text-center min-w-[120px] border-l border-slate-200 dark:border-slate-700">
                                    <div class="font-bold text-slate-900 dark:text-white truncate max-w-[120px]" title="{{ $meta['title'] }}">
                                        {{ $meta['title'] }}
                                    </div>
                                    <div class="text-[11px] text-slate-400 font-normal mt-0.5">
                                        {{ $role->permissions_count }}/{{ $totalSystemPerms }}
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                        @foreach($permissionGroups as $groupName => $groupPerms)
                            {{-- Group Header --}}
                            <tr class="matrix-group-row bg-slate-50 dark:bg-slate-800/80 border-t-2 border-slate-200 dark:border-slate-700 font-semibold text-slate-800 dark:text-slate-200">
                                <td colspan="{{ count($roles) + 1 }}" class="py-2.5 px-4">
                                    <div class="flex items-center gap-2">
                                        <i class="bi {{ $moduleIcons[$groupName] ?? 'bi-app' }} text-[#2F55E7] text-sm"></i>
                                        <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">{{ $groupName }}</span>
                                        <span class="text-[11px] text-slate-400 font-normal">({{ count($groupPerms) }} quyền)</span>
                                    </div>
                                </td>
                            </tr>

                            {{-- Permission Rows (Mở sẵn rõ ràng) --}}
                            @foreach($groupPerms as $pKey => $pLabel)
                                <tr class="matrix-perm-row hover:bg-slate-50/70 dark:hover:bg-slate-700/30 transition-colors"
                                    data-perm-search="{{ mb_strtolower($pLabel . ' ' . $pKey . ' ' . $groupName) }}">
                                    <td class="py-2.5 px-4 sticky left-0 z-10 bg-white dark:bg-slate-800 shadow-[1px_0_0_0_rgba(0,0,0,0.06)]">
                                        <div class="pl-4">
                                            <span class="font-semibold text-slate-800 dark:text-slate-200 block">{{ $pLabel }}</span>
                                            <span class="text-[10px] text-slate-400">{{ $pKey }}</span>
                                        </div>
                                    </td>
                                    @foreach($roles as $role)
                                        @php
                                            $hasPerm = $role->permissions->contains('name', $pKey);
                                        @endphp
                                        <td class="py-2.5 px-3 text-center border-l border-slate-100 dark:border-slate-700">
                                            @if($hasPerm)
                                                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-emerald-50 dark:bg-emerald-950/40 text-[#168A63] dark:text-emerald-400"
                                                      title="{{ $role->name }} có quyền này">
                                                    <i class="bi bi-check2 text-base font-bold"></i>
                                                </span>
                                            @else
                                                <span class="inline-block w-2.5 h-0.5 bg-slate-200 dark:bg-slate-600 rounded"></span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- ======================================================== --}}
    {{-- TAB 3: QUYỀN CỦA TÔI (MY PRIVILEGES)                      --}}
    {{-- ======================================================== --}}
    <div id="viewRoleMyPerms" class="view-panel hidden transition-all space-y-5">
        {{-- Profile Summary Card (Nền chuẩn sáng đẹp, không xung đột CSS) --}}
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-700/80 p-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-2xl bg-[#2F55E7] text-white flex items-center justify-center text-lg font-bold shadow-sm">
                        {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                {{ auth()->user()->name }}
                            </h3>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 text-[#168A63] border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-400 dark:border-emerald-800">
                                Đang hoạt động
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ auth()->user()->email }}</p>
                        <div class="flex items-center gap-1.5 mt-2 flex-wrap">
                            @foreach($myRoleNames as $rn)
                                <span class="px-2 py-0.5 rounded-lg text-xs font-semibold bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600 inline-flex items-center gap-1">
                                    <i class="bi bi-shield-check text-[#2F55E7]"></i>
                                    {{ $rn }}
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-3 bg-slate-50 dark:bg-slate-700/40 border border-slate-200/80 dark:border-slate-600 rounded-xl p-3 px-4 self-start sm:self-auto">
                    <div>
                        <span class="text-xs text-slate-500 dark:text-slate-400 block font-medium">Quyền hạn sở hữu</span>
                        <div class="text-xl font-bold text-slate-900 dark:text-white">
                            {{ $myPerms->count() }} <span class="text-xs font-normal text-slate-400">/ {{ $totalSystemPerms }} quyền</span>
                        </div>
                    </div>
                    <span class="w-9 h-9 rounded-xl bg-blue-100 dark:bg-blue-900/40 text-[#2F55E7] dark:text-blue-400 flex items-center justify-center text-base">
                        <i class="bi bi-key-fill"></i>
                    </span>
                </div>
            </div>
        </div>

        {{-- Grouped Permissions (100% Tiếng Việt thân thiện) --}}
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-700/80 p-5">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-700 pb-3 mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <i class="bi bi-shield-check text-[#2F55E7]"></i>
                    <span>Danh sách quyền hạn đã được kích hoạt</span>
                </h3>
                <span class="text-xs text-slate-400">
                    {{ count($myGroupedPerms) }} phân hệ được cấp quyền
                </span>
            </div>

            @if(empty($myGroupedPerms))
                <div class="py-12 text-center text-slate-400">
                    <i class="bi bi-shield-slash text-3xl block mb-2 opacity-50"></i>
                    <p class="font-semibold text-slate-700 dark:text-slate-300">Tài khoản chưa có quyền hạn nào</p>
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                    @foreach($myGroupedPerms as $groupTitle => $groupItems)
                        <div class="p-4 rounded-xl border border-slate-200/80 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-700/20 space-y-2.5">
                            <div class="flex items-center justify-between border-b border-slate-200/80 dark:border-slate-700 pb-2">
                                <div class="flex items-center gap-1.5">
                                    <i class="bi {{ $moduleIcons[$groupTitle] ?? 'bi-app' }} text-[#2F55E7] text-xs"></i>
                                    <span class="text-sm font-semibold text-slate-800 dark:text-slate-200">
                                        {{ $groupTitle }}
                                    </span>
                                </div>
                                <span class="text-[11px] font-semibold px-2 py-0.2 rounded-full bg-white dark:bg-slate-700 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-600">
                                    {{ count($groupItems) }}
                                </span>
                            </div>

                            <div class="flex flex-wrap gap-1.5">
                                @foreach($groupItems as $item)
                                    @php
                                        $action = explode('-', $item['name'], 2)[0];
                                        $badgeStyle = match(true) {
                                            in_array($action, ['delete', 'manage'])
                                                => 'bg-rose-50 text-[#C94758] border-rose-200 dark:bg-rose-950/40 dark:text-rose-400 dark:border-rose-900',
                                            in_array($action, ['approve', 'review', 'revoke'])
                                                => 'bg-amber-50 text-[#C98219] border-amber-200 dark:bg-amber-950/40 dark:text-amber-400 dark:border-amber-900',
                                            in_array($action, ['create', 'edit', 'import'])
                                                => 'bg-blue-50 text-[#2F55E7] border-blue-200 dark:bg-blue-950/40 dark:text-blue-400 dark:border-blue-900',
                                            default
                                                => 'bg-white text-slate-700 border-slate-200 dark:bg-slate-700 dark:text-slate-300 dark:border-slate-600',
                                        };
                                    @endphp
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-medium border {{ $badgeStyle }}"
                                          title="{{ $item['name'] }}">
                                        <i class="bi bi-check2 text-xs"></i>
                                        <span>{{ $item['label'] }}</span>
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

</div>

@endsection

@push('modals')
    @include('roles.partials.create-modal')
    @include('roles.partials.edit-modal')

    {{-- Modal Xóa Vai Trò --}}
    <div id="deleteRoleModal" class="hidden fixed inset-0 bg-black/50 backdrop-blur-xs z-50 flex items-center justify-center p-4 transition-all"
         onclick="if(event.target===this)closeModal('deleteRoleModal')">
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-xl w-full max-w-md p-6 border border-slate-200 dark:border-slate-700">
            <div class="flex items-start gap-3.5 mb-4">
                <span class="w-10 h-10 rounded-xl bg-red-100 dark:bg-red-950/50 text-[#C94758] flex items-center justify-center shrink-0">
                    <i class="bi bi-exclamation-triangle-fill text-lg"></i>
                </span>
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Xác nhận xóa vai trò</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Hành động này sẽ gỡ bỏ vai trò vĩnh viễn khỏi hệ thống.
                    </p>
                </div>
            </div>

            <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-700/40 border border-slate-200 dark:border-slate-600 text-xs mb-5">
                <span class="text-slate-500 dark:text-slate-400 block mb-1">Vai trò được chọn:</span>
                <strong id="deleteRoleName" class="text-slate-900 dark:text-white text-sm font-semibold block"></strong>
            </div>

            <div class="flex items-center justify-end gap-2">
                <button type="button" onclick="closeModal('deleteRoleModal')"
                        class="px-3.5 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors">
                    Hủy bỏ
                </button>
                <form id="deleteRoleForm" method="POST" class="inline">
                    @csrf @method('DELETE')
                    <button type="submit"
                            class="px-4 py-2 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-xl transition-colors shadow-sm">
                        Xóa vai trò
                    </button>
                </form>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
<script>
function switchRoleView(view) {
    const panels = {
        'cards': document.getElementById('viewRoleCards'),
        'matrix': document.getElementById('viewRoleMatrix'),
        'my-perms': document.getElementById('viewRoleMyPerms')
    };
    const buttons = {
        'cards': document.getElementById('tabBtnCards'),
        'matrix': document.getElementById('tabBtnMatrix'),
        'my-perms': document.getElementById('tabBtnMyPerms')
    };

    const activeClasses = 'tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center gap-2 bg-white dark:bg-slate-800 text-[#2F55E7] dark:text-blue-400 shadow-sm';
    const inactiveClasses = 'tab-btn px-3.5 py-1.5 rounded-lg text-xs font-semibold transition-all flex items-center gap-2 text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white';

    Object.keys(panels).forEach(key => {
        if (!panels[key] || !buttons[key]) return;
        if (key === view) {
            panels[key].classList.remove('hidden');
            buttons[key].className = activeClasses;
        } else {
            panels[key].classList.add('hidden');
            buttons[key].className = inactiveClasses;
        }
    });

    if (view === 'cards') {
        filterRoles();
    }
}

function filterRoles() {
    const term = (document.getElementById('roleLiveSearch')?.value || '').trim().toLowerCase();
    const clearBtn = document.getElementById('clearRoleSearch');
    if (clearBtn) clearBtn.classList.toggle('hidden', term === '');

    const cards = document.querySelectorAll('[data-role-card]');
    let visibleCount = 0;

    cards.forEach(card => {
        const corpus = card.getAttribute('data-search-corpus') || '';
        const match = !term || corpus.includes(term);
        card.style.display = match ? '' : 'none';
        if (match) visibleCount++;
    });

    const emptyBox = document.getElementById('roleSearchEmpty');
    const grid = document.getElementById('roleGrid');
    if (emptyBox) emptyBox.classList.toggle('hidden', visibleCount > 0);
    if (grid) grid.classList.toggle('hidden', visibleCount === 0);
}

function clearSearch() {
    const input = document.getElementById('roleLiveSearch');
    if (input) input.value = '';
    filterRoles();
}

function filterMatrix() {
    const term = (document.getElementById('matrixSearchInput')?.value || '').trim().toLowerCase();
    const rows = document.querySelectorAll('.matrix-perm-row');
    rows.forEach(r => {
        const corpus = r.getAttribute('data-perm-search') || '';
        r.style.display = (!term || corpus.includes(term)) ? '' : 'none';
    });
}

function openEditRoleModal(data) {
    document.getElementById('editRoleId').value   = data.id;
    document.getElementById('editRoleName').value = data.name ?? '';
    document.getElementById('editRoleTitleName').textContent = data.name ?? '';
    document.getElementById('editRoleForm').action = '/roles/' + data.id;
    if (window.PermPicker && typeof PermPicker.set === 'function') {
        PermPicker.set(document.getElementById('editRolePerms'), data.permissions || []);
    }
    openModal('editRoleModal');
}

function confirmDeleteRole(roleId, roleName, userCount) {
    if (userCount > 0) {
        alert('Không thể xóa vai trò "' + roleName + '" vì đang có ' + userCount + ' người dùng được gán.');
        return;
    }
    document.getElementById('deleteRoleName').textContent = roleName;
    document.getElementById('deleteRoleForm').action = '/roles/' + roleId;
    openModal('deleteRoleModal');
}

@if($errors->any() && old('_modal'))
document.addEventListener('DOMContentLoaded', function() {
    @if(old('_modal') === 'editRoleModal')
    openEditRoleModal({
        id: {{ Illuminate\Support\Js::from(old('_edit_id')) }},
        name: {{ Illuminate\Support\Js::from(old('name')) }},
        permissions: {{ Illuminate\Support\Js::from(old('permissions', [])) }}
    });
    @else
    openModal('{{ old("_modal") }}');
    @endif
});
@endif
</script>
@endpush
