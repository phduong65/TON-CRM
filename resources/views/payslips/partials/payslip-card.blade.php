{{-- Biến: $line (PayrollLine đã nạp items), $period. Chỉ hiển thị khoản có show_on_payslip. --}}
@php
    $m = fn ($v) => number_format((float) $v, 0, ',', '.');
    $items = $line->payslipItems();
    $allowances = $items->where('group', 'allowance');
    $kpiBonus = $items->whereIn('group', ['kpi', 'bonus']);
    $deductions = $items->where('group', 'deduction');
@endphp
<article class="payslip-card rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100" data-payslip-card>
    <header class="mb-3 border-b border-slate-200 pb-3 dark:border-slate-700">
        <h2 class="text-base font-bold">Phiếu lương tháng {{ $period->periodLabel() }}</h2>
        <p>{{ $line->employee_name }} · {{ $line->employee_code }}</p>
        <p class="text-xs text-slate-500">{{ $line->position_title }}{{ $line->team_name ? ' · '.$line->team_name : '' }} · {{ $period->branch?->name }}</p>
    </header>
    <dl class="mb-3 grid grid-cols-2 gap-x-4 gap-y-1">
        <dt class="text-slate-500">Công chuẩn</dt><dd class="text-right tabular-nums">{{ $line->standard_days }}</dd>
        <dt class="text-slate-500">Ngày hưởng lương</dt><dd class="text-right tabular-nums">{{ $line->paid_days }}</dd>
        @if((float) $line->ot_hours_normal + (float) $line->ot_hours_rest + (float) $line->ot_hours_holiday > 0)
        <dt class="text-slate-500">Giờ tăng ca</dt><dd class="text-right tabular-nums">{{ number_format((float) $line->ot_hours_normal + (float) $line->ot_hours_rest + (float) $line->ot_hours_holiday, 2) }}</dd>
        @endif
    </dl>
    <h3 class="mb-1 font-semibold">Thu nhập</h3>
    <dl class="mb-3 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1">
        <dt>Lương theo ngày công</dt><dd class="text-right tabular-nums">{{ $m($line->base_pay) }}</dd>
        @if($line->money('ot_pay') > 0)<dt>Tăng ca</dt><dd class="text-right tabular-nums">{{ $m($line->ot_pay) }}</dd>@endif
        @if($line->money('night_pay') > 0)<dt>Phụ cấp làm đêm</dt><dd class="text-right tabular-nums">{{ $m($line->night_pay) }}</dd>@endif
        @foreach($allowances as $i)<dt>{{ $i->name }}</dt><dd class="text-right tabular-nums">{{ $m($i->amount) }}</dd>@endforeach
        @foreach($kpiBonus as $i)<dt>{{ $i->name }}</dt><dd class="text-right tabular-nums">{{ $m($i->amount) }}</dd>@endforeach
        <dt class="font-semibold">Tổng thu nhập</dt><dd class="text-right font-semibold tabular-nums">{{ $m($line->gross) }}</dd>
    </dl>
    <h3 class="mb-1 font-semibold">Khấu trừ</h3>
    <dl class="mb-3 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1">
        <dt>Bảo hiểm người lao động</dt><dd class="text-right tabular-nums">{{ $m($line->insurance_employee) }}</dd>
        <dt>Thuế thu nhập cá nhân</dt><dd class="text-right tabular-nums">{{ $m($line->pit) }}</dd>
        @foreach($deductions as $i)<dt>{{ $i->name }}</dt><dd class="text-right tabular-nums">{{ $m($i->amount) }}</dd>@endforeach
    </dl>
    <div class="flex items-center justify-between rounded-lg bg-emerald-50 px-3 py-2 text-base font-bold text-emerald-900 dark:bg-emerald-950 dark:text-emerald-100">
        <span>Thực lĩnh</span><span class="tabular-nums">{{ $m($line->net) }}</span>
    </div>
</article>
