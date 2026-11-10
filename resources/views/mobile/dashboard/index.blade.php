@extends('layouts.admin')

@section('title', 'Tổng quan')

@section('content')
    @php
        // Phòng vệ: view mobile dùng chung 'dashboard.index' — $employee được tham chiếu ở khối
        // thông tin nhân viên và script GPS/thời tiết. Nếu controller render mà chưa truyền
        // $employee/$isAdmin (VD nhánh admin dashboard), lấy fallback tại chỗ để tránh
        // "Undefined variable $employee".
        $isAdmin  = $isAdmin ?? auth()->user()->hasRole(['admin', 'manager', 'director']);
        $employee = $employee ?? auth()->user()->employee;
        $theme = $activeTheme ?? null;
        $hasSeasonalTheme = $theme && !empty($theme['id']) && ($theme['slug'] ?? 'default') !== 'default';
        $slug = $theme['slug'] ?? '';
        $isTet = str_contains($slug, 'tet');
        $isQuocKhanh = str_contains($slug, 'quoc-khanh') || str_contains($slug, '2-9');
        $holidayBanners = $theme['visual']['banners'] ?? [];
        $mobileHeroBanner = $holidayBanners['login_banner_mobile'] ?? $holidayBanners['dashboard_horizontal'] ?? null;
        $holidayAccent = $theme['colors']['accent'] ?? '#DC2626';
        $holidayTag = $theme['content']['badgeTag'] ?? ($isTet ? 'Xuân Bính Ngọ · TON Capital' : ($isQuocKhanh ? 'Kỷ Niệm 2/9 · Tự Hào Non Sông' : ($theme['name'] ?? 'Lễ Hội')));
        $holidayIcon = $theme['content']['icon'] ?? null;
        $holidayBannerBg = $theme['colors']['bannerBg'] ?? '#6B0612';
        $holidayBadgeBg = $theme['colors']['badgeBg'] ?? '#FBBF24';
        $holidayBadgeText = $theme['colors']['badgeText'] ?? '#450A0A';
        $holidayHighlight = $theme['colors']['highlight'] ?? '#FDE68A';
        $holidayGreeting = $theme['content']['loginGreeting'] ?? $theme['content']['dashboardGreeting'] ?? 'Chào mừng ngày lễ';
        $holidaySubtitle = $theme['content']['dashboardSubtitle'] ?? $theme['content']['loginSubtitle'] ?? '';
    @endphp
    <div class="relative min-h-screen pb-12">

        <div class="relative space-y-4 z-10">
            @if ($isAdmin)
                {{-- ══════════════════════════════════════════════════════════════════════ --}}
                {{-- ADMIN/MANAGER MOBILE DASHBOARD                                       --}}
                {{-- ══════════════════════════════════════════════════════════════════════ --}}
                @if ($hasSeasonalTheme)
                    <!-- Festive Admin Header Greeting with Holiday Banner & Badges -->
                    <div class="rounded-[1.6rem] p-5 pt-5 pb-14 text-white shadow-lg relative overflow-hidden" style="background-color: {{ $holidayBannerBg }};">
                        @if($mobileHeroBanner && file_exists(public_path($mobileHeroBanner)))
                            <img src="{{ asset($mobileHeroBanner) }}"
                                 alt="{{ $theme['name'] }}"
                                 class="absolute inset-0 w-full h-full object-cover object-center select-none pointer-events-none">
                            <div class="absolute inset-0 bg-gradient-to-t from-black/90 via-black/55 to-black/60 pointer-events-none"></div>
                        @else
                            <div class="absolute inset-0 bg-gradient-to-tr from-red-900 to-amber-900 pointer-events-none"></div>
                        @endif

                        <div class="relative z-10 min-w-0 space-y-1">
                            <div class="flex items-center gap-1.5 flex-wrap mb-1">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-bold shadow-xs font-sans" style="background-color: {{ $holidayBadgeBg }}; color: {{ $holidayBadgeText }};">
                                    @if ($holidayIcon)
                                        <span class="select-none">{{ $holidayIcon }}</span>
                                    @else
                                        <span class="w-1.5 h-1.5 rounded-full bg-red-600 animate-ping"></span>
                                    @endif
                                    {{ $theme['name'] }}
                                </span>
                                <span class="text-[11px] font-semibold font-sans" style="color: {{ $holidayHighlight }};">{{ $holidayTag }}</span>
                            </div>
                            <p class="text-xs font-bold flex items-center gap-1 font-sans" style="color: {{ $holidayHighlight }};">
                                {{ $holidayGreeting }}
                            </p>
                            <h2 class="text-lg font-bold font-heading truncate text-white">Quản trị viên TON-HR</h2>
                            <p class="text-[11px] text-white/75 flex items-center gap-1 pt-0.5 font-sans">
                                <i class="bi bi-calendar3"></i> Hôm nay: {{ now()->format('d/m/Y') }} · {{ $holidaySubtitle ?: 'Hệ thống vận hành thông suốt' }}
                            </p>
                        </div>
                    </div>
                @else
                    <!-- Standard Header greeting (TON-HR Cobalt/Navy elegant banner) -->
                    <div class="rounded-[1.6rem] bg-gradient-to-tr from-[#0B1F5C] via-[#1E3A8A] to-[#2F55E7] px-5 pt-5 pb-14 text-white shadow-sm relative overflow-hidden font-sans">
                        <div class="absolute -right-12 -top-14 w-44 h-44 rounded-full bg-white/[0.08] blur-2xl pointer-events-none"></div>
                        <div class="absolute right-5 top-5 w-28 h-28 rounded-full border border-white/10 pointer-events-none"></div>
                        <div class="relative z-10 min-w-0 max-w-[72%]">
                            <p class="text-[11px] text-white/80 font-medium font-sans">Hệ thống điều hành</p>
                            <h2 class="text-lg font-bold font-heading mt-1 text-white truncate tracking-tight">Quản trị viên TON-HR</h2>
                            <p class="mt-2 text-[11px] text-white/70 flex items-center gap-1 font-sans">
                                <i class="bi bi-calendar3"></i> Hôm nay: {{ now()->format('d/m/Y') }}
                            </p>
                        </div>
                    </div>
                @endif

                @php
                    $attendanceTotal = max(0, (int) ($scheduledTodayCount ?? 0));
                    $attendanceCheckedIn = max(0, (int) ($checkedInTodayCount ?? 0));
                    $attendancePercent = $attendanceTotal > 0
                        ? min(100, (int) round($attendanceCheckedIn / $attendanceTotal * 100))
                        : 0;
                    $pendingPenaltyCount = (int) ($pendingPenaltiesTotal ?? $pendingPenalties ?? 0);
                @endphp

                {{-- Việc cần duyệt --}}
                @php
                    $todoItems = collect([
                        ['label' => 'Phiếu phạt', 'count' => $pendingPenaltyCount, 'icon' => 'bi-hammer', 'tone' => 'bg-rose-100 text-rose-600 dark:bg-rose-900/30', 'url' => route('penalties.index', ['status' => 'pending'])],
                        ['label' => 'Thưởng', 'count' => (int) ($pendingRewards ?? 0), 'icon' => 'bi-gift', 'tone' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30', 'url' => route('rewards.index')],
                        ['label' => 'Đơn từ', 'count' => (int) ($pendingStaffRequestsCount ?? 0), 'icon' => 'bi-file-earmark-text', 'tone' => 'bg-sky-100 text-sky-700 dark:bg-sky-900/30', 'url' => route('staff-requests.index')],
                        ['label' => 'Tài khoản mới', 'count' => (int) ($pendingUsersCount ?? 0), 'icon' => 'bi-person-plus', 'tone' => 'bg-violet-100 text-violet-700 dark:bg-violet-900/30', 'url' => route('users.index')],
                    ])->filter(fn ($i) => $i['count'] > 0)->values();
                    $todoTotal = $todoItems->sum('count');
                @endphp
                <section class="relative z-10 -mt-10 mx-1 overflow-hidden rounded-[1.45rem] bg-white dark:bg-slate-900 shadow-[0_10px_30px_rgba(15,23,42,0.12)] ring-1 ring-slate-900/5 dark:ring-white/10 font-sans" aria-label="Việc cần duyệt">
                    <div class="flex items-center justify-between bg-gradient-to-r from-slate-50 to-white dark:from-slate-800/60 dark:to-slate-900 px-4 py-3">
                        <h3 class="text-sm font-bold text-slate-700 dark:text-slate-200">Việc cần duyệt</h3>
                        @if ($todoTotal > 0)
                            <span class="rounded-full bg-rose-500 px-2.5 py-0.5 text-[11px] font-bold tabular-nums text-white">{{ $todoTotal }}</span>
                        @endif
                    </div>
                    @if ($todoItems->isNotEmpty())
                        <div class="grid grid-cols-2 gap-2 p-3 pt-1">
                            @foreach ($todoItems as $item)
                                <a href="{{ $item['url'] }}" class="flex min-h-[3.5rem] items-center gap-2.5 rounded-2xl bg-slate-50 px-2.5 transition active:scale-[0.98] dark:bg-slate-800/60">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $item['tone'] }}" aria-hidden="true"><i class="bi {{ $item['icon'] }}"></i></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-xl font-bold leading-none tabular-nums text-slate-900 dark:text-white">{{ $item['count'] }}</span>
                                        <span class="mt-1 block truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">{{ $item['label'] }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <p class="flex items-center gap-2 px-4 pb-4 pt-1 text-[13px] font-medium text-emerald-600"><i class="bi bi-check-circle-fill"></i> Không có việc nào chờ duyệt.</p>
                    @endif
                </section>

                {{-- Compact 2×2 KPI grid from the selected design --}}
                <div class="theme-mobile-kpis grid grid-cols-2 gap-3 mx-1 font-sans">
                    <a href="{{ route('employees.index') }}" class="min-h-[7.75rem] rounded-[1.35rem] border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-[0_6px_18px_rgba(47,85,231,0.08)] transition-transform active:scale-[0.99]">
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-50 text-[#2F55E7] dark:bg-blue-900/20 dark:text-blue-400" aria-hidden="true"><i class="bi bi-people text-lg"></i></span>
                        <span class="mt-2 block text-[1.65rem] leading-none font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ $totalEmployees ?? 0 }}</span>
                        <span class="mt-1.5 block text-[12px] leading-snug font-medium text-slate-500 dark:text-slate-400">Tổng nhân viên</span>
                    </a>
                    <div class="min-h-[7.75rem] rounded-[1.35rem] border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-[0_6px_18px_rgba(47,85,231,0.08)] font-sans">
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-emerald-50 text-[#168A63] dark:bg-emerald-900/20 dark:text-emerald-400" aria-hidden="true"><i class="bi bi-calendar-check text-lg"></i></span>
                        <span class="mt-2 block text-[1.65rem] leading-none font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ $onShiftTotalCount ?? 0 }}</span>
                        <span class="mt-1.5 block text-[12px] leading-snug font-medium text-slate-500 dark:text-slate-400">Đang làm việc</span>
                    </div>
                    <a href="{{ route('attendance-logs.index') }}" class="min-h-[7.75rem] rounded-[1.35rem] border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-[0_6px_18px_rgba(47,85,231,0.08)] transition-transform active:scale-[0.99]">
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-violet-50 text-violet-600 dark:bg-violet-900/20 dark:text-violet-400" aria-hidden="true"><i class="bi bi-clock-history text-lg"></i></span>
                        <span class="mt-2 block text-[1.65rem] leading-none font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ $checkedInTodayCount ?? 0 }}</span>
                        <span class="mt-1.5 block text-[12px] leading-snug font-medium text-slate-500 dark:text-slate-400">Đi ca hôm nay</span>
                    </a>
                    <a href="{{ route('penalties.index', ['status' => 'pending']) }}" class="relative min-h-[7.75rem] rounded-[1.35rem] border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-[0_6px_18px_rgba(47,85,231,0.08)] transition-transform active:scale-[0.99]">
                        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-rose-50 text-[#C94758] dark:bg-rose-900/20 dark:text-rose-400" aria-hidden="true"><i class="bi bi-hammer text-lg"></i></span>
                        @if($pendingPenaltyCount > 0)
                            <span class="absolute right-3.5 top-3.5 h-2 w-2 rounded-full bg-rose-500" aria-label="Có phiếu chờ duyệt"></span>
                        @endif
                        <span class="mt-2 block text-[1.65rem] leading-none font-bold tracking-tight tabular-nums text-slate-900 dark:text-white">{{ $pendingPenaltyCount }}</span>
                        <span class="mt-1.5 block text-[12px] leading-snug font-medium text-slate-500 dark:text-slate-400">Phiếu phạt chờ duyệt</span>
                    </a>
                </div>

                {{-- Quick actions --}}
                <div class="space-y-2.5 px-1 font-sans">
                    <h3 class="text-sm font-semibold tracking-tight text-slate-600 dark:text-slate-300">Truy cập nhanh</h3>
                    <div class="theme-mobile-quick grid grid-cols-2 gap-2.5">
                        <a href="{{ route('penalties.index') }}" class="flex min-h-[4.25rem] items-center gap-3 rounded-2xl border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 shadow-[0_4px_14px_rgba(47,85,231,0.06)] transition-colors active:bg-blue-50 dark:active:bg-slate-800">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-rose-50 text-[#C94758] dark:bg-rose-900/20 dark:text-rose-400" aria-hidden="true"><i class="bi bi-hammer text-lg"></i></span>
                            <span class="text-[13px] font-semibold text-slate-700 dark:text-slate-200">Xử phạt</span>
                            <i class="bi bi-chevron-right ml-auto text-xs text-blue-500" aria-hidden="true"></i>
                        </a>
                        <a href="{{ route('rewards.index') }}" class="flex min-h-[4.25rem] items-center gap-3 rounded-2xl border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 shadow-[0_4px_14px_rgba(47,85,231,0.06)] transition-colors active:bg-blue-50 dark:active:bg-slate-800">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-[#168A63] dark:bg-emerald-900/20 dark:text-emerald-400" aria-hidden="true"><i class="bi bi-gift text-lg"></i></span>
                            <span class="text-[13px] font-semibold text-slate-700 dark:text-slate-200">Thưởng</span>
                            <i class="bi bi-chevron-right ml-auto text-xs text-blue-500" aria-hidden="true"></i>
                        </a>
                        <a href="{{ route('attendance-locations.index') }}" class="flex min-h-[4.25rem] items-center gap-3 rounded-2xl border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 shadow-[0_4px_14px_rgba(47,85,231,0.06)] transition-colors active:bg-blue-50 dark:active:bg-slate-800">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#2F55E7] dark:bg-blue-900/20 dark:text-blue-400" aria-hidden="true"><i class="bi bi-geo-alt text-lg"></i></span>
                            <span class="text-[13px] font-semibold text-slate-700 dark:text-slate-200">Điểm CC</span>
                            <i class="bi bi-chevron-right ml-auto text-xs text-blue-500" aria-hidden="true"></i>
                        </a>
                        <a href="{{ route('settings.index') }}" class="flex min-h-[4.25rem] items-center gap-3 rounded-2xl border border-white/80 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 shadow-[0_4px_14px_rgba(47,85,231,0.06)] transition-colors active:bg-blue-50 dark:active:bg-slate-800">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true"><i class="bi bi-gear text-lg"></i></span>
                            <span class="text-[13px] font-semibold text-slate-700 dark:text-slate-200">Cài đặt</span>
                            <i class="bi bi-chevron-right ml-auto text-xs text-blue-500" aria-hidden="true"></i>
                        </a>
                    </div>
                </div>

                <!-- Employees currently in shift -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/60 dark:border-slate-800 shadow-sm font-sans">
                    <div class="flex items-center justify-between mb-3 border-b border-slate-100 dark:border-slate-800 pb-2">
                        <h3 class="text-xs font-semibold font-heading text-slate-600 dark:text-slate-400">Nhân viên đang trong ca</h3>
                        <span class="text-xs font-medium font-sans text-violet-600 dark:text-violet-400 bg-violet-50 dark:bg-violet-900/20 px-2 py-0.5 rounded-full">
                            {{ $onShiftTotalCount }} người
                        </span>
                    </div>

                    @forelse($onShiftByBranch as $branchName => $logs)
                        <div class="mb-4 last:mb-0">
                            <h4 class="text-xs font-bold text-slate-700 dark:text-slate-300 mb-2 flex items-center gap-1.5">
                                <i class="bi bi-building text-slate-400"></i> {{ $branchName }}
                            </h4>
                            <div class="space-y-2">
                                @foreach($logs as $log)
                                    <div class="flex items-center justify-between p-2.5 bg-slate-50/50 dark:bg-slate-950/20 rounded-xl border border-slate-100 dark:border-slate-800/30">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <x-employee-avatar :employee="$log->employee" size="w-8 h-8" :initials="2"
                                                fallback="bg-pcrm-100 dark:bg-pcrm-900/50 text-pcrm-700 dark:text-pcrm-400" />
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-slate-800 dark:text-slate-200 truncate">{{ $log->employee->name }}</p>
                                                <p class="text-[10px] text-slate-400 dark:text-slate-500 mt-0.5 truncate">{{ $log->employee->employee_code }} • {{ $log->employee->team->name ?? 'N/A' }}</p>
                                            </div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <p class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">Vào: {{ substr($log->check_in_at, 11, 5) }}</p>
                                            <p class="text-[9px] text-slate-400 dark:text-slate-500 mt-0.5">{{ $log->shiftSchedule->shift->name ?? 'Mẫu ca' }}</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="py-6 text-center text-slate-400 dark:text-slate-500">
                            <i class="bi bi-clock text-2xl opacity-60"></i>
                            <p class="text-xs mt-2 font-medium">Hiện không có ai đang trong ca làm việc</p>
                        </div>
                    @endforelse
                </div>

                <!-- Recent Penalties list -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/60 dark:border-slate-800 shadow-sm font-sans">
                    <div class="flex items-center justify-between mb-3 border-b border-slate-100 dark:border-slate-800 pb-2">
                        <h3 class="text-xs font-semibold font-heading text-slate-600 dark:text-slate-400">Vi phạm gần đây</h3>
                        <a href="{{ route('penalties.index') }}" class="text-xs text-[#2F55E7] dark:text-blue-400 font-semibold hover:underline">Xem tất cả</a>
                    </div>
                    <div class="space-y-2">
                        @forelse($recentPenalties as $p)
                            <div class="flex items-start justify-between p-2.5 bg-slate-50/50 dark:bg-slate-950/20 rounded-xl border border-slate-100 dark:border-slate-800/30">
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 truncate">{{ $p->employee->name }}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 line-clamp-1">{{ $p->violation->name }}</p>
                                    <p class="text-[9px] text-slate-400 dark:text-slate-500 mt-1">{{ $p->created_at->format('d/m/Y H:i') }}</p>
                                </div>
                                <div class="text-right shrink-0 ml-3">
                                    <span class="inline-flex px-1.5 py-0.5 text-[10px] font-bold rounded bg-red-100 dark:bg-red-950/40 text-red-700 dark:text-red-400">
                                        -{{ $p->total_points_deducted }}đ
                                    </span>
                                    @if($p->total_money_deducted > 0)
                                        <p class="text-[10px] font-bold text-slate-500 dark:text-slate-400 mt-1">-{{ number_format($p->total_money_deducted) }}đ</p>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="py-4 text-center text-slate-400 dark:text-slate-500 text-xs">
                                Không có dữ liệu vi phạm gần đây
                            </div>
                        @endforelse
                    </div>
                </div>
            @else
                {{-- ══════════════════════════════════════════════════════════════════════ --}}
                {{-- EMPLOYEE PERSONAL MOBILE DASHBOARD                                    --}}
                {{-- ══════════════════════════════════════════════════════════════════════ --}}
                @php
                    $score = $myTotalScore ?? 100;
                    $gradient = match (true) {
                        $score >= 90 => 'from-emerald-500 to-emerald-700 dark:from-emerald-600 dark:to-emerald-800',
                        $score >= 80 => 'from-amber-500 to-amber-700 dark:from-amber-600 dark:to-amber-800',
                        $score >= 70 => 'from-orange-500 to-orange-700 dark:from-orange-600 dark:to-orange-800',
                        default => 'from-rose-500 to-rose-700 dark:from-rose-600 dark:to-rose-800',
                    };
                    $now = \Carbon\Carbon::now('Asia/Ho_Chi_Minh');
                    $hour = $now->hour;
                    $greeting = match (true) {
                        $hour >= 5 && $hour < 11 => 'Chào buổi sáng',
                        $hour >= 11 && $hour < 13 => 'Chào buổi trưa',
                        $hour >= 13 && $hour < 18 => 'Chào buổi chiều',
                        default => 'Chào buổi tối',
                    };
                    $greetIcon = match (true) {
                        $hour >= 5 && $hour < 11 => 'bi-sun-fill text-amber-300',
                        $hour >= 11 && $hour < 13 => 'bi-brightness-high-fill text-yellow-200',
                        $hour >= 13 && $hour < 18 => 'bi-cloud-sun-fill text-sky-200',
                        default => 'bi-moon-stars-fill text-indigo-200',
                    };
                    $dateLabel = $now->isoFormat('dddd, DD/MM/YYYY');
                    $roleName = auth()->user()->getRoleNames()->first() ?? 'Nhân viên';

                @endphp

                @if ($hasSeasonalTheme)
                    {{-- Banner lễ hội gọn (giữ tính năng theme theo mùa) --}}
                    <div class="rounded-2xl p-4 text-white relative overflow-hidden bg-[#6B0612]">
                        @if($mobileHeroBanner && file_exists(public_path($mobileHeroBanner)))
                            <img src="{{ asset($mobileHeroBanner) }}" alt="{{ $theme['name'] }}" class="absolute inset-0 w-full h-full object-cover object-center select-none pointer-events-none">
                            <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/40 to-black/40 pointer-events-none"></div>
                        @endif
                        <div class="relative z-10">
                            <span class="inline-flex px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-400 text-red-950">{{ $theme['name'] }}</span>
                            <p class="text-xs text-amber-200 font-semibold mt-1">{{ $holidayTag }}</p>
                            <p class="text-sm font-bold mt-0.5">{{ $holidayGreeting }}</p>
                        </div>
                    </div>
                @endif

                @include('components.mobile-greeting')

                {{-- Thẻ chấm công hôm nay --}}
                @php
                    $mobileRankKey = $attendanceTree['rank_key'] ?? 'rookie';
                    $mobileRankIcon = match ($mobileRankKey) {
                        'regular' => 'bi-flower1',
                        'pro' => 'bi-lightning-charge-fill',
                        'master' => 'bi-shield-fill-check',
                        'legend' => 'bi-gem',
                        default => 'bi-stars',
                    };
                @endphp
                <section aria-labelledby="todayAttTitle" data-attendance-card data-attendance-rank="{{ $mobileRankKey }}" class="mobile-attendance-card theme-mobile-panel bg-white dark:bg-slate-900 rounded-2xl p-3 border border-blue-100 dark:border-slate-800 shadow-[0_4px_20px_rgba(37,99,235,0.08)]">
                    <div class="mobile-attendance-decor" aria-hidden="true"><span></span><span></span><span></span></div>
                    <img class="mobile-attendance-crest" data-mobile-attendance-crest src="{{ asset($attendanceTree['rank_image'] ?? 'assets/images/attendance-ranks/rookie.png') }}" alt="" aria-hidden="true" loading="lazy">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <i class="bi bi-calendar-week text-blue-600 text-lg"></i>
                            <h3 id="todayAttTitle" class="text-[13px] font-semibold font-heading text-[#0B1F5C] dark:text-slate-200">Chấm công hôm nay</h3>
                        </div>
                    </div>

                    <p class="mobile-attendance-rankline"><i data-mobile-attendance-rank-icon class="bi {{ $mobileRankIcon }}" aria-hidden="true"></i> <span data-mobile-attendance-rank-name>{{ $attendanceTree['rank_name'] ?? 'Tân binh đúng giờ' }}</span></p>

                    <div class="mobile-attendance-time text-center pt-1 pb-1">
                        <span id="quickAttClock" class="font-sans text-[32px] leading-none font-bold tracking-tight tabular-nums text-[#0B1F5C] dark:text-white inline-block">{{ now()->setTimezone('Asia/Ho_Chi_Minh')->format('H:i:s') }}</span>
                    </div>
                    <p class="mobile-attendance-feedback" data-mobile-attendance-feedback role="status" aria-live="polite"><i class="bi bi-stars" aria-hidden="true"></i><span>Huy hiệu sẵn sàng cho ca hôm nay</span></p>

                    @php
                        $primarySched = $todayShiftSchedules->first(fn ($x) => !$x->isMissed() && !($x->attendanceLog?->check_in_at && $x->attendanceLog?->check_out_at))
                            ?? $todayShiftSchedules->last();
                    @endphp
                    <div class="space-y-2">
                        @forelse ($todayShiftSchedules->sortBy(fn ($x) => $x->id === $primarySched?->id ? 0 : 1) as $sched)
                            @if ($sched->id !== $primarySched->id)
                                @continue
                            @endif
                            @php
                                $sid = $sched->id;
                                $attLog = $sched->attendanceLog;
                                $isMissed = $sched->isMissed();
                                $effShift = $sched->effectiveShift();
                                $schedOvernight = (bool) $effShift?->is_overnight;
                                $isWfh = ($effShift->work_mode ?? 'onsite') === 'wfh';
                                $checkBoundaries = [];
                                if ($effShift && !$schedOvernight) {
                                    $checkBoundaries = [
                                        'startTime' => substr($effShift->start_time, 0, 5),
                                        'endTime' => substr($effShift->end_time, 0, 5),
                                        'earlyCheckoutBoundary' => \Carbon\Carbon::parse($effShift->end_time)->subMinutes($effShift->grace_early_minutes ?? 0)->format('H:i'),
                                    ];
                                }
                                $isDone = $attLog?->check_in_at && $attLog?->check_out_at;
                            @endphp
                            <div>
                                <div class="flex justify-center mb-2">
                                    @if ($isMissed)
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-red-50 text-red-700 dark:bg-red-950/40 dark:text-red-400"><i class="bi bi-x-circle-fill"></i> Vắng mặt</span>
                                    @elseif ($isDone)
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300"><i class="bi bi-check-circle-fill"></i> Hoàn thành</span>
                                    @elseif ($attLog?->check_in_at)
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400"><i class="bi bi-check-circle-fill"></i> Đã vào ca</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><i class="bi bi-hourglass-split"></i> Chưa vào ca</span>
                                    @endif
                                </div>

                                <a href="{{ route('my-schedule.index') }}" class="flex items-center gap-2.5 min-h-[48px] py-2 border-t border-slate-100 dark:border-slate-800">
                                    <i class="bi bi-briefcase-fill text-xl text-blue-600 w-8 text-center shrink-0"></i>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold text-[#0B1F5C] dark:text-white truncate">{{ $effShift->name ?? ($sched->isFlexible() ? 'Ca linh hoạt' : 'Ca làm việc') }}</span>
                                        <span class="block text-xs text-slate-500 dark:text-slate-400 truncate">
                                            {{ substr($effShift->start_time ?? '00:00', 0, 5) }} – {{ substr($effShift->end_time ?? '00:00', 0, 5) }}
                                            • {{ $isWfh ? 'WFH' : 'Tại chỗ' }}
                                        </span>
                                    </span>
                                    <i class="bi bi-chevron-right text-xs text-slate-400"></i>
                                </a>

                                @foreach ($todayShiftSchedules->where('id', '!=', $primarySched->id) as $otherSchedule)
                                    @php
                                        $otherShift = $otherSchedule->effectiveShift();
                                        $otherLog = $otherSchedule->attendanceLog;
                                        $otherLabel = $otherSchedule->isMissed() ? 'Vắng mặt' : (($otherLog?->check_in_at && $otherLog?->check_out_at) ? 'Hoàn thành' : ($otherLog?->check_in_at ? 'Đã vào ca' : 'Chưa vào ca'));
                                    @endphp
                                    <a href="{{ route('my-schedule.index') }}" class="flex items-center gap-2.5 min-h-[40px] rounded-xl bg-slate-50 dark:bg-slate-800/50 px-2.5 py-1.5">
                                        <i class="bi bi-briefcase text-sm text-blue-600" aria-hidden="true"></i>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-[13px] leading-tight font-semibold text-[#0B1F5C] dark:text-white truncate">{{ $otherShift->name ?? ($otherSchedule->isFlexible() ? 'Ca linh hoạt' : 'Ca làm việc') }}</span>
                                            <span class="block text-[11px] leading-tight text-slate-500 tabular-nums">{{ substr($otherShift->start_time ?? '00:00', 0, 5) }} – {{ substr($otherShift->end_time ?? '00:00', 0, 5) }}{{ ($otherShift->work_mode ?? 'onsite') === 'wfh' ? ' • WFH' : '' }}</span>
                                        </span>
                                        <span class="text-[10px] font-semibold {{ $otherLabel === 'Vắng mặt' ? 'text-red-600' : 'text-blue-700' }}">{{ $otherLabel }}</span>
                                    </a>
                                @endforeach

                                <div class="grid grid-cols-2 py-2 border-t border-slate-100 dark:border-slate-800">
                                    <div class="flex items-center justify-center gap-2 border-r border-slate-100 dark:border-slate-800">
                                        <i class="bi bi-box-arrow-in-right text-xl text-blue-500"></i>
                                        <div>
                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">Vào ca:</p>
                                            <p class="text-base font-semibold text-[#0B1F5C] dark:text-white tabular-nums leading-tight">{{ $attLog?->check_in_at ? $attLog->check_in_at->format('H:i') : substr($effShift->start_time ?? '00:00', 0, 5) }}</p>
                                            @if(($attLog->late_minutes ?? 0) > 0)<p class="text-xs font-bold text-rose-600">Trễ {{ $attLog->late_minutes }} phút</p>@endif
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-center gap-2.5">
                                        <i class="bi bi-box-arrow-right text-xl text-blue-500"></i>
                                        <div>
                                            <p class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">Ra ca:</p>
                                            <p class="text-base font-semibold text-[#0B1F5C] dark:text-white tabular-nums leading-tight">{{ $attLog?->check_out_at ? $attLog->check_out_at->format('H:i') : substr($effShift->end_time ?? '00:00', 0, 5) }}</p>
                                            @if(($attLog->early_minutes ?? 0) > 0)<p class="text-xs font-bold text-amber-600">Sớm {{ $attLog->early_minutes }} phút</p>@endif
                                        </div>
                                    </div>
                                </div>

                                <div id="attendanceMessage-{{ $sid }}" role="alert" class="hidden p-2.5 rounded-lg text-xs font-semibold mt-3"></div>

                                @if ($canCheckinAttendance && !$isMissed && !$isDone)
                                    <div class="mt-2 grid grid-cols-2 gap-2">
                                        @if ($attLog?->check_in_at)
                                            <button type="button" disabled class="min-h-[42px] rounded-xl border border-slate-200 dark:border-slate-700 text-slate-400 font-semibold text-xs flex items-center justify-center gap-1.5 cursor-not-allowed"><i class="bi bi-check-circle-fill"></i> Đã vào ca</button>
                                        @else
                                            <button type="button" id="btnCheckIn-{{ $sid }}"
                                                onclick="quickDoAttendance('check-in', {{ $sid }}, {{ json_encode($checkBoundaries) }})"
                                                class="mobile-attendance-action min-h-[42px] rounded-xl border-2 border-[#2F55E7] bg-[#2F55E7] text-white hover:bg-[#2446CC] hover:border-[#2446CC] font-semibold text-xs flex items-center justify-center gap-1.5 active:scale-95 active:bg-[#1E3A8A] transition-colors">
                                                <i class="bi bi-box-arrow-in-right text-base"></i> Vào ca
                                            </button>
                                        @endif

                                        @if ($attLog?->check_in_at)
                                            <button type="button" id="btnCheckOut-{{ $sid }}"
                                                onclick="quickDoAttendance('check-out', {{ $sid }}, {{ json_encode($checkBoundaries) }})"
                                                class="mobile-attendance-action min-h-[42px] rounded-xl border-2 border-[#2F55E7] bg-[#2F55E7] text-white hover:bg-[#2446CC] hover:border-[#2446CC] font-semibold text-xs flex items-center justify-center gap-1.5 active:scale-95 active:bg-[#1E3A8A] transition-colors">
                                                <i class="bi bi-box-arrow-right text-base"></i> Ra ca
                                            </button>
                                        @else
                                            <button type="button" disabled class="min-h-[42px] rounded-xl border-2 border-blue-200 dark:border-slate-700 text-blue-300 dark:text-slate-600 font-semibold text-xs flex items-center justify-center gap-1.5 cursor-not-allowed"><i class="bi bi-box-arrow-right text-base"></i> Ra ca</button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @empty
                            @if ($unscheduledLog)
                                <div class="border-t border-slate-100 dark:border-slate-800 pt-3">
                                    <div class="flex items-center gap-3">
                                        <span class="w-11 h-11 rounded-xl bg-blue-600 text-white flex items-center justify-center shrink-0"><i class="bi bi-briefcase-fill text-lg"></i></span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block text-base font-bold text-[#0B1F5C] dark:text-white">Ca làm tự do</span>
                                            <span class="block text-sm text-slate-500 dark:text-slate-400">Không theo lịch xếp ca</span>
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-2 mt-3 py-3 border-y border-slate-100 dark:border-slate-800 text-center">
                                        <div class="border-r border-slate-100 dark:border-slate-800">
                                            <p class="text-xs text-slate-500 font-medium">Vào ca</p>
                                            <p class="text-xl font-extrabold text-[#0B1F5C] dark:text-white tabular-nums">{{ $unscheduledLog->check_in_at ? \Carbon\Carbon::parse($unscheduledLog->check_in_at)->format('H:i') : '--:--' }}</p>
                                        </div>
                                        <div>
                                            <p class="text-xs text-slate-500 font-medium">Ra ca</p>
                                            <p class="text-xl font-extrabold text-[#0B1F5C] dark:text-white tabular-nums">{{ $unscheduledLog->check_out_at ? \Carbon\Carbon::parse($unscheduledLog->check_out_at)->format('H:i') : '--:--' }}</p>
                                        </div>
                                    </div>
                                    @if ($canCheckinAttendance)
                                        <div id="attendanceMessage-0" role="alert" class="hidden p-2.5 rounded-lg text-xs font-semibold mt-3"></div>
                                        @if ($unscheduledLog->check_out_at)
                                            <p class="mt-3 text-center text-sm font-bold text-blue-700 dark:text-blue-300"><i class="bi bi-check-circle-fill"></i> Hoàn thành</p>
                                        @else
                                            <div class="mt-3">
                                                <button type="button" id="btnCheckOut-0" onclick="quickDoAttendance('check-out', null, {})"
                                                    class="w-full min-h-[48px] rounded-xl bg-white dark:bg-slate-900 border-2 border-blue-500 text-blue-600 hover:bg-blue-50 font-bold text-sm flex items-center justify-center gap-1.5 active:scale-95 transition">
                                                    <i class="bi bi-box-arrow-right text-lg"></i> Ra ca tự do
                                                </button>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            @else
                                <div class="border-t border-slate-100 dark:border-slate-800 pt-4 pb-1 text-center">
                                    <p class="text-sm font-semibold text-slate-600 dark:text-slate-300">Hôm nay bạn chưa được xếp ca.</p>
                                    @can('view-own-schedule')
                                        <a href="{{ route('my-schedule.index') }}" class="inline-flex items-center gap-1 mt-2 min-h-[44px] text-sm font-bold text-blue-600">Xem lịch làm <i class="bi bi-chevron-right"></i></a>
                                    @endcan
                                </div>
                            @endif
                        @endforelse
                    </div>
                </section>

                @if ($employee)
                    @include('dashboard.partials.attendance-tree')
                @endif

                {{-- Truy cập nhanh --}}
                <div class="space-y-3 font-sans">
                    <div class="flex items-center justify-between px-1">
                        <h3 class="text-xs font-semibold font-heading text-slate-600 dark:text-slate-400">Truy cập nhanh</h3>
                        <a href="{{ route('menu.index') }}" class="text-xs font-sans text-[#2F55E7] dark:text-blue-400 font-semibold hover:underline min-h-[44px] inline-flex items-center">Xem thêm</a>
                    </div>
                    <div class="theme-mobile-quick grid grid-cols-4 gap-2.5 -mt-2">
                        @php
                            $quick = [
                                ['route' => 'my-schedule.index', 'icon' => 'bi-calendar3', 'label' => 'Lịch làm'],
                                ['route' => 'staff-requests.index', 'icon' => 'bi-file-earmark-text', 'label' => 'Đơn từ'],
                                auth()->user()->can('view-employees')
                                    ? ['route' => 'employees.index', 'icon' => 'bi-people', 'label' => 'Nhân sự']
                                    : ['route' => 'my-attendance-logs.index', 'icon' => 'bi-list-check', 'label' => 'Lịch sử công'],
                                ['route' => 'menu.index', 'icon' => 'bi-grid', 'label' => 'Tất cả'],
                            ];
                        @endphp
                        @foreach ($quick as $q)
                            <a href="{{ route($q['route']) }}" class="bg-white dark:bg-slate-900 border border-blue-50 dark:border-slate-800 rounded-2xl min-h-[80px] py-3 px-1 flex flex-col items-center justify-center text-center shadow-[0_2px_10px_rgba(37,99,235,0.06)] active:scale-95 transition">
                                <i class="bi {{ $q['icon'] }} text-[26px] text-blue-600"></i>
                                <span class="font-sans text-xs font-medium text-slate-700 dark:text-slate-300 mt-1.5 leading-tight">{{ $q['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <!-- Monthly Attendance Tracker -->
                @php
                    $monthSchedules = $myMonthlySchedules ?? collect();
                    $monthLogs = $myMonthlyLogs ?? collect();
                    $trackerCells = [];
                    $trackerCounts = ['ontime' => 0, 'late' => 0, 'absent' => 0, 'free' => 0];
                    for ($d = 1; $d <= $now->daysInMonth; $d++) {
                        $dSchedule = $monthSchedules->get($d);
                        $dLog = $monthLogs->get($d);
                        $cls = 'bg-stone-100 text-stone-400 dark:bg-slate-800 dark:text-slate-500';
                        $tip = 'Ngày nghỉ';
                        if ($d > $now->day) {
                            $cls = 'text-stone-300 dark:text-slate-600';
                            $tip = 'Chưa diễn ra';
                        } elseif ($dSchedule) {
                            $log = $dSchedule->attendanceLog;
                            if ($log && $log->late_minutes > 0) {
                                $cls = 'bg-amber-400 text-amber-950'; $tip = 'Đi trễ ' . $log->late_minutes . ' phút'; $trackerCounts['late']++;
                            } elseif ($log) {
                                $cls = 'bg-emerald-800 text-white'; $tip = 'Đúng giờ (vào lúc ' . substr($log->check_in_at, 11, 5) . ')'; $trackerCounts['ontime']++;
                            } elseif ($d === $now->day) {
                                $cls = 'bg-white text-stone-800 dark:bg-slate-900 dark:text-slate-100'; $tip = 'Có ca hôm nay (chưa chấm công)';
                            } else {
                                $cls = 'bg-red-800 text-white'; $tip = 'Vắng mặt / không đi ca'; $trackerCounts['absent']++;
                            }
                        } elseif ($dLog) {
                            $cls = 'bg-emerald-200 text-emerald-900'; $tip = 'Tăng ca / đi làm tự do'; $trackerCounts['free']++;
                        }
                        $trackerCells[$d] = [$cls, $tip];
                    }
                    $trackerOffset = $now->copy()->startOfMonth()->dayOfWeekIso - 1;
                @endphp
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 border border-slate-200/50 dark:border-slate-800/60 shadow-sm font-sans">
                    <div class="flex items-center justify-between mb-2.5">
                        <h3 class="text-xs font-semibold font-heading text-slate-600 dark:text-slate-400">Tần suất đi ca</h3>
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800/60 px-2 py-0.5 rounded-full">Tháng {{ $now->month }}/{{ $now->year }}</span>
                    </div>

                    <div class="mx-auto grid max-w-[17rem] grid-cols-7 gap-1.5 mb-1.5 text-center text-[10px] font-semibold text-slate-400 dark:text-slate-500">
                        @foreach (['T2','T3','T4','T5','T6','T7','CN'] as $wd)<span>{{ $wd }}</span>@endforeach
                    </div>
                    <div class="mx-auto grid max-w-[17rem] grid-cols-7 gap-1.5">
                        @for ($i = 0; $i < $trackerOffset; $i++)<span aria-hidden="true"></span>@endfor
                        @foreach ($trackerCells as $d => [$cls, $tip])
                            <button type="button" title="Ngày {{ $d }}: {{ $tip }}" aria-label="Ngày {{ $d }}: {{ $tip }}"
                                    onclick="pcrmAlert('info', 'Chi tiết ngày {{ $d }}/{{ $now->month }}', '{{ $tip }}')"
                                    class="aspect-square rounded-md text-[11px] font-semibold tabular-nums transition active:scale-95 {{ $cls }} {{ $d === $now->day ? 'ring-2' : '' }}" @if($d === $now->day) style="--tw-ring-color: var(--theme-accent-secondary, var(--noel-green, #166534));" aria-current="date" @endif>{{ $d }}</button>
                        @endforeach
                    </div>

                    <div class="mt-3 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                        <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] bg-emerald-800"></i>Đúng giờ <b class="tabular-nums text-slate-700 dark:text-slate-200">{{ $trackerCounts['ontime'] }}</b></span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] bg-amber-400"></i>Trễ <b class="tabular-nums text-slate-700 dark:text-slate-200">{{ $trackerCounts['late'] }}</b></span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] bg-red-800"></i>Vắng <b class="tabular-nums text-slate-700 dark:text-slate-200">{{ $trackerCounts['absent'] }}</b></span>
                        <span class="inline-flex items-center gap-1.5"><i class="h-2.5 w-2.5 rounded-[3px] bg-emerald-200"></i>Tự do <b class="tabular-nums text-slate-700 dark:text-slate-200">{{ $trackerCounts['free'] }}</b></span>
                    </div>
                </div>

                <!-- Recent Personal Penalties history -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/50 dark:border-slate-800/60 shadow-sm font-sans">
                    <div class="flex items-center justify-between mb-3 border-b border-slate-100 dark:border-slate-800 pb-2">
                        <h3 class="text-xs font-semibold font-heading text-slate-600 dark:text-slate-400">Lịch sử vi phạm</h3>
                        <span class="text-[11px] font-bold font-sans text-rose-500 bg-rose-50 dark:bg-rose-950/20 px-2 py-0.5 rounded-full">
                            {{ $myRecentPenalties->count() }} vi phạm
                        </span>
                    </div>
                    <div class="space-y-2.5">
                        @forelse($myRecentPenalties as $p)
                            <div class="flex items-start justify-between p-2.5 bg-slate-50/50 dark:bg-slate-950/20 rounded-xl border border-slate-100 dark:border-slate-800/30">
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-bold text-slate-800 dark:text-slate-200 line-clamp-1">{{ $p->violation->name }}</p>
                                    <p class="text-[9px] text-slate-400 dark:text-slate-500 mt-1">{{ $p->created_at->format('d/m/Y H:i') }}</p>
                                </div>
                                <div class="text-right shrink-0 ml-3">
                                    <span class="inline-flex px-1.5 py-0.5 text-[9px] font-bold rounded bg-red-100 dark:bg-red-950/40 text-red-700 dark:text-red-400">
                                        -{{ $p->total_points_deducted }}đ
                                    </span>
                                    @if($p->total_money_deducted > 0)
                                        <p class="text-[9px] font-bold text-slate-500 dark:text-slate-400 mt-1">-{{ number_format($p->total_money_deducted) }}đ</p>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="py-6 text-center text-slate-400 dark:text-slate-500 text-xs">
                                <i class="bi bi-emoji-smile text-2xl opacity-60"></i>
                                <p class="text-xs mt-2 font-medium">Tuyệt vời! Bạn không có vi phạm nào gần đây.</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection

@if (!$isAdmin)
    @can('checkin-attendance')
        @push('modals')
            @include('dashboard.partials.attendance-success-modal')
            <div id="quickEarlyConfirmModal"
                class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
                onclick="if(event.target===this)closeModal('quickEarlyConfirmModal')">
                <div class="bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-sm p-4 sm:p-6">
                    <div class="flex items-center gap-3 mb-4">
                        <div
                            class="w-10 h-10 rounded-full bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center shrink-0">
                            <i class="bi bi-clock-history text-amber-600 dark:text-amber-400 text-xl"></i>
                        </div>
                        <h3 class="font-semibold text-slate-900 dark:text-white" id="quickEarlyConfirmTitle">Xác nhận</h3>
                    </div>
                    <p class="text-sm text-slate-700 dark:text-slate-300 mb-5" id="quickEarlyConfirmMessage"></p>
                    <div class="flex gap-3">
                        <button type="button" onclick="closeModal('quickEarlyConfirmModal')"
                            class="btn-secondary flex-1 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 font-bold py-2 rounded-lg text-xs">Hủy</button>
                        <button type="button" id="quickEarlyConfirmProceedBtn" class="btn-primary flex-1 bg-pcrm-600 hover:bg-pcrm-700 text-white font-bold py-2 rounded-lg text-xs">Xác nhận</button>
                    </div>
                </div>
            </div>
        @endpush

        @push('scripts')
            @include('dashboard.partials.attendance-success-script')
            <script>
                setInterval(function() {
                    var el = document.getElementById('quickAttClock');
                    if (el) el.textContent = new Date().toLocaleTimeString('vi-VN');
                }, 1000);

                function quickShowAttendanceMessage(shiftScheduleId, message, isError) {
                    if (isError) {
                        pcrmAlert('error', 'Không thể chấm công', message || 'Vui lòng thử lại.');
                        return;
                    }
                    const el = document.getElementById('attendanceMessage-' + (shiftScheduleId ?? 0));
                    if (!el) return;
                    el.textContent = message;
                    el.classList.remove('hidden', 'bg-red-50', 'text-red-700', 'bg-emerald-50', 'text-emerald-700', 'dark:bg-red-950/20', 'dark:text-red-400', 'dark:bg-emerald-950/20', 'dark:text-emerald-400');
                    if (isError) {
                        el.classList.add('bg-red-50', 'text-red-700', 'dark:bg-red-950/20', 'dark:text-red-400');
                    } else {
                        el.classList.add('bg-emerald-50', 'text-emerald-700', 'dark:bg-emerald-950/20', 'dark:text-emerald-400');
                    }
                    el.classList.remove('hidden');
                }

                function quickOpenEarlyConfirmModal(message, onConfirm) {
                    document.getElementById('quickEarlyConfirmMessage').textContent = message;
                    const btn = document.getElementById('quickEarlyConfirmProceedBtn');
                    const freshBtn = btn.cloneNode(true);
                    btn.parentNode.replaceChild(freshBtn, btn);
                    freshBtn.addEventListener('click', function() {
                        closeModal('quickEarlyConfirmModal');
                        onConfirm();
                    });
                    openModal('quickEarlyConfirmModal');
                }

                function quickDoAttendance(type, shiftScheduleId, boundaries) {
                    const suffix = shiftScheduleId ?? 0;
                    const btn = document.getElementById(
                        (type === 'check-in' ? 'btnCheckIn-' : 'btnCheckOut-') + suffix
                    );
                    if (btn?.disabled) return;

                    function proceed() {
                        quickAttendanceSetLoading(btn, true, type);

                        // Use actual user coordinates if fetched
                        function submit(lat, lng) {
                            fetch('{{ url('/attendance') }}/' + type, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Accept': 'application/json',
                                    },
                                    body: JSON.stringify({
                                        lat: lat,
                                        lng: lng,
                                        shift_schedule_id: shiftScheduleId
                                    }),
                                })
                                .then(res => res.json().then(data => ({
                                    status: res.status,
                                    body: data
                                })))
                                .then(({
                                    status,
                                    body
                                }) => {
                                    if (status === 200) {
                                        quickAttendanceCelebrate(type, body);
                                    } else {
                                        quickShowAttendanceMessage(shiftScheduleId, body.message || 'Không thể chấm công.', true);
                                        quickAttendanceSetLoading(btn, false, type);
                                    }
                                })
                                .catch(() => {
                                    quickShowAttendanceMessage(shiftScheduleId, 'Có lỗi xảy ra, vui lòng thử lại.', true);
                                    quickAttendanceSetLoading(btn, false, type);
                                });
                        }

                        if (!navigator.geolocation) {
                            submit(null, null);
                            return;
                        }

                        navigator.geolocation.getCurrentPosition(
                            pos => submit(pos.coords.latitude, pos.coords.longitude),
                            () => {
                                quickShowAttendanceMessage(shiftScheduleId,
                                    'Không thể lấy vị trí GPS. Vui lòng cấp quyền định vị cho trình duyệt.', true);
                                quickAttendanceSetLoading(btn, false, type);
                            }, {
                                enableHighAccuracy: true,
                                timeout: 10000
                            }
                        );
                    }

                    const nowHM = new Date().toTimeString().slice(0, 5);

                    if (type === 'check-out' && boundaries.earlyCheckoutBoundary && nowHM < boundaries.earlyCheckoutBoundary) {
                        quickOpenEarlyConfirmModal(
                            `Hiện tại là ${nowHM}, ca kết thúc lúc ${boundaries.endTime}. Bạn có chắc muốn ra ca sớm không?`,
                            proceed
                        );
                        return;
                    }

                    proceed();
                }
            </script>
        @endpush
    @endcan
@endif
