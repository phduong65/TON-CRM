@php
    $pm = fn ($v) => number_format((float) $v, 0, ',', '.');
    $months = $payroll['months'];
    $maxCost = max(1, collect($months)->max('total_cost') ?? 1);
    $structureLabels = ['salary' => ['Lương theo công', 'bg-pcrm-600 dark:bg-pcrm-400'], 'allowance' => ['Phụ cấp', 'bg-emerald-700 dark:bg-emerald-400'], 'kpi_bonus' => ['KPI, thưởng', 'bg-amber-700 dark:bg-amber-400'], 'employer' => ['BH công ty, KPCĐ', 'bg-slate-600 dark:bg-slate-300']];
    $latest = count($months) ? $months[array_key_last($months)] : null;
    $hasGross = $latest !== null && (int) ($latest['gross'] ?? 0) > 0;
@endphp
<section class="card flex h-full min-h-0 flex-col" id="hrd-payroll" aria-labelledby="hrd-payroll-title">
    <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-4 dark:border-slate-800 sm:px-5">
        <div>
            <h2 id="hrd-payroll-title" class="font-heading text-base font-semibold text-slate-900 dark:text-white"><i class="bi bi-cash-stack me-2 text-pcrm-700 dark:text-pcrm-300" aria-hidden="true"></i>Quỹ lương</h2>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">@if($payrollDemo ?? false) Dữ liệu mẫu · cơ sở thử nghiệm riêng @else Các kỳ lương đã chốt gần đây @endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($payrollDemoAvailable ?? false)<a href="{{ route('hr-dashboard.index', array_merge(request()->except('demo_payroll'), ($payrollDemo ?? false) ? [] : ['demo_payroll' => 1])).'#hrd-payroll' }}" class="btn-secondary btn-sm">{{ ($payrollDemo ?? false) ? 'Xem số liệu thực' : 'Xem dữ liệu mẫu' }}</a>@endif
            @can('view-payroll')<a href="{{ route('payroll.index') }}" class="btn-secondary btn-sm">Bảng lương <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endcan
        </div>
    </div>
    @if($latest === null)
        <div class="flex flex-1 flex-col items-center justify-center gap-2 px-4 py-12 text-center"><span class="flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><i class="bi bi-cash-stack text-2xl" aria-hidden="true"></i></span><p class="font-medium text-slate-800 dark:text-slate-100">Chưa có bảng lương đã chốt</p><p class="max-w-sm text-sm text-slate-600 dark:text-slate-300">Quỹ lương sẽ hiển thị khi có kỳ lương được chốt.</p></div>
    @else
        <div class="flex-1 space-y-5 p-4 sm:p-5">
            @if($payroll['has_unverified'])<p class="text-sm text-amber-800 dark:text-amber-300"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Có kỳ dùng tham số chưa xác nhận.</p>@endif
            <div class="rounded-xl bg-pcrm-800 p-4 text-white dark:ring-1 dark:ring-white/10">
                <p class="text-sm text-white/85">Tổng chi phí · Tháng {{ $latest['label'] }}</p>
                <div class="mt-2 flex flex-wrap items-baseline gap-x-2 gap-y-1"><p class="whitespace-nowrap font-heading text-3xl font-bold tabular-nums">{{ $pm($latest['total_cost']) }}</p><span class="text-sm text-white/85">VNĐ · {{ $latest['headcount'] }} nhân viên</span></div>
            </div>
            <div>
                <h3 class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">Chi phí theo kỳ</h3>
                <ul class="space-y-3">
                    @foreach($months as $m)
                        <li>
                            <div class="mb-1 flex flex-wrap items-center justify-between gap-x-2 text-sm"><span class="truncate font-medium text-slate-600 dark:text-slate-300">{{ $m['label'] }}</span><span class="whitespace-nowrap font-semibold tabular-nums text-slate-800 dark:text-slate-100">{{ $pm($m['total_cost']) }} đ</span></div>
                            <div class="h-2.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="img" aria-label="Tháng {{ $m['label'] }}: {{ $pm($m['total_cost']) }} đồng"><div class="h-full w-[var(--w)] rounded-full bg-pcrm-600 dark:bg-pcrm-400" style="--w: {{ (int) floor($m['total_cost'] * 100 / $maxCost) }}%"></div></div>
                        </li>
                    @endforeach
                </ul>
                @if($hasGross)
                    <dl class="mt-4 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <div class="rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><dt class="text-xs text-slate-600 dark:text-slate-300">Tổng thu nhập</dt><dd class="mt-1 whitespace-nowrap text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ $pm($latest['gross']) }} đ</dd></div>
                        <div class="rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><dt class="text-xs text-slate-600 dark:text-slate-300">Thực nhận</dt><dd class="mt-1 whitespace-nowrap text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ ($latest['net'] ?? null) !== null ? $pm($latest['net']).' đ' : '—' }}</dd></div>
                        <div class="rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><dt class="text-xs text-slate-600 dark:text-slate-300">Tổng khấu trừ</dt><dd class="mt-1 whitespace-nowrap text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ ($latest['deductions'] ?? null) !== null ? $pm($latest['deductions']).' đ' : '—' }}</dd></div>
                    </dl>
                @else
                    <dl class="mt-4 grid grid-cols-2 gap-2">
                        <div class="rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><dt class="text-xs text-slate-600 dark:text-slate-300">Số nhân viên</dt><dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ $latest['headcount'] }}</dd></div>
                        <div class="rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><dt class="text-xs text-slate-600 dark:text-slate-300">So kỳ trước</dt><dd class="mt-1 text-sm font-semibold tabular-nums text-slate-900 dark:text-white">{{ ($latest['change_pct'] ?? null) === null ? '—' : (($latest['change_pct'] > 0 ? '+' : '').$latest['change_pct'].'%') }}</dd></div>
                    </dl>
                @endif
            </div>
            <div class="border-t border-slate-100 pt-4 dark:border-slate-800">
                <h3 class="mb-3 text-sm font-semibold text-slate-800 dark:text-slate-100">Cơ cấu kỳ {{ $latest['label'] }}</h3>
                <ul class="grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2">
                    @foreach($structureLabels as $key => [$label, $color])<li class="flex flex-wrap items-center justify-between gap-x-2 text-sm"><span class="inline-flex min-w-0 items-center gap-2 text-slate-600 dark:text-slate-300"><span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $color }}" aria-hidden="true"></span><span class="truncate">{{ $label }}</span></span><span class="whitespace-nowrap font-medium tabular-nums text-slate-800 dark:text-slate-100">{{ $pm($latest['structure'][$key] ?? 0) }} đ</span></li>@endforeach
                </ul>
            </div>
        </div>
    @endif
</section>
