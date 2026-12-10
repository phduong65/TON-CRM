@php
    $amount = fn ($v) => number_format((float) $v, 0, ',', '.');
    $items = $line->payslipItems();
@endphp
<article class="min-h-[640px] rounded-sm bg-white px-6 py-7 text-xs text-slate-800 shadow-lg sm:px-10 sm:py-10">
    <header class="flex items-start justify-between gap-4 border-b-2 border-slate-800 pb-4">
        <div><p class="font-bold uppercase" data-payslip-company>{{ $period->branch?->name }}</p><p class="mt-1 text-slate-500">Kỳ lương {{ $period->periodLabel() }}</p></div>
        <div class="text-right"><h3 class="text-base font-bold">PHIẾU LƯƠNG</h3><p class="mt-1 text-slate-500">Tháng {{ $period->periodLabel() }}</p></div>
    </header>
    <dl class="mt-4 divide-y divide-slate-100">
        @foreach(['Họ tên' => $line->employee_name, 'Mã nhân viên' => $line->employee_code, 'Chức danh' => $line->position_title ?: '—', 'Bộ phận' => $line->team_name ?: '—', 'Công chuẩn' => $line->standard_days, 'Ngày hưởng lương' => $line->paid_days] as $label => $value)
        <div class="flex justify-between gap-4 py-2"><dt class="text-slate-500">{{ $label }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>
        @endforeach
    </dl>
    <h4 class="mt-5 border-b border-slate-200 pb-2 font-bold uppercase tracking-wide">Thu nhập</h4>
    <dl class="divide-y divide-slate-100">
        <div class="flex justify-between gap-4 py-2"><dt>Lương theo ngày công</dt><dd class="tabular-nums">{{ $amount($line->base_pay) }}</dd></div>
        @if($line->money('ot_pay') > 0)<div class="flex justify-between gap-4 py-2"><dt>Tăng ca</dt><dd class="tabular-nums">{{ $amount($line->ot_pay) }}</dd></div>@endif
        @if($line->money('night_pay') > 0)<div class="flex justify-between gap-4 py-2"><dt>Phụ cấp làm đêm</dt><dd class="tabular-nums">{{ $amount($line->night_pay) }}</dd></div>@endif
        @foreach($items->whereIn('group', ['allowance', 'kpi', 'bonus']) as $item)<div class="flex justify-between gap-4 py-2"><dt>{{ $item->name }}</dt><dd class="tabular-nums">{{ $amount($item->amount) }}</dd></div>@endforeach
        <div class="flex justify-between gap-4 py-2 font-bold"><dt>Tổng thu nhập</dt><dd class="tabular-nums">{{ $amount($line->gross) }}</dd></div>
    </dl>
    <h4 class="mt-5 border-b border-slate-200 pb-2 font-bold uppercase tracking-wide">Khấu trừ</h4>
    <dl class="divide-y divide-slate-100">
        <div class="flex justify-between gap-4 py-2"><dt>Bảo hiểm người lao động</dt><dd class="tabular-nums text-rose-700">{{ $amount($line->insurance_employee) }}</dd></div>
        <div class="flex justify-between gap-4 py-2"><dt>Thuế thu nhập cá nhân</dt><dd class="tabular-nums text-rose-700">{{ $amount($line->pit) }}</dd></div>
        @foreach($items->where('group', 'deduction') as $item)<div class="flex justify-between gap-4 py-2"><dt>{{ $item->name }}</dt><dd class="tabular-nums text-rose-700">{{ $amount($item->amount) }}</dd></div>@endforeach
    </dl>
    <div class="mt-5 flex justify-between gap-4 border-y border-pcrm-200 bg-pcrm-50 px-3 py-3 text-sm font-bold text-pcrm-800"><span>Thực lĩnh</span><span class="tabular-nums">{{ $amount($line->net) }} đ</span></div>
    <p class="mt-6 text-center text-xs text-slate-400">Bản xem trước từ dữ liệu bảng lương</p>
</article>
