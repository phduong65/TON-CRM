@php
    $money = fn ($v) => number_format((float) $v, 0, ',', '.');
    $groupBadge = ['allowance' => 'badge-info', 'kpi' => 'badge-success', 'bonus' => 'badge-success', 'deduction' => 'badge-danger'];
@endphp
<div class="card overflow-hidden">
    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-3 text-sm dark:border-slate-700">
        <p><strong>{{ $components->count() }}</strong> khoản lương</p>
        <p class="text-xs text-slate-500">Khoản của chi nhánh sẽ thay thế khoản toàn hệ thống cùng mã.</p>
    </div>
    <div class="max-h-[65dvh] overflow-auto">
        <table class="w-full min-w-[960px] text-sm">
            <thead class="sticky top-0 bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><th class="px-4 py-2">Khoản</th><th class="px-4 py-2">Nhóm</th><th class="px-4 py-2">Cách tính</th><th class="px-4 py-2 text-right">Mặc định</th><th class="px-4 py-2">Thuế / BH</th><th class="px-4 py-2">Phạm vi</th><th class="px-4 py-2">Trạng thái</th><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($components as $c)
                @php($canEdit = $manages($c->branch_id ? (int) $c->branch_id : null, 'edit-payroll-settings'))
                <tr>
                    <td class="px-4 py-2"><p class="font-medium">{{ $c->name }}</p><p class="text-xs text-slate-500">{{ $c->code }}@if($c->contract_aliases) · hợp đồng: {{ implode(', ', $c->contract_aliases) }}@endif</p></td>
                    <td class="px-4 py-2"><span class="badge {{ $groupBadge[$c->group] ?? 'badge-neutral' }}">{{ \App\Models\PayrollComponent::GROUPS[$c->group] ?? $c->group }}</span></td>
                    <td class="px-4 py-2">{{ \App\Models\PayrollComponent::CALC_TYPES[$c->calc_type] ?? $c->calc_type }}
                        @if($c->rate !== null)<span class="text-xs text-slate-500">· {{ rtrim(rtrim($c->rate, '0'), '.') }}%</span>@endif
                        @if($c->attendance_threshold_pct !== null)<span class="text-xs text-slate-500">· ngưỡng {{ rtrim(rtrim($c->attendance_threshold_pct, '0'), '.') }}%</span>@endif</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ $money($c->default_amount) }}</td>
                    <td class="px-4 py-2 text-xs">
                        <span class="{{ $c->is_taxable ? 'text-amber-700 dark:text-amber-300' : 'text-slate-500' }}">{{ $c->is_taxable ? 'Chịu thuế' : 'Không chịu thuế' }}</span>
                        @if($c->tax_exempt_cap !== null)<span class="text-slate-500"> · trần miễn {{ $money($c->tax_exempt_cap) }}</span>@endif
                        @if($c->counts_for_insurance)<br><span class="text-slate-500">Tính vào lương đóng BH</span>@endif
                    </td>
                    <td class="px-4 py-2 text-xs">{{ $c->branch_id ? ($c->branch?->name ?? 'Chi nhánh') : 'Toàn hệ thống' }}</td>
                    <td class="px-4 py-2"><span class="badge {{ $c->is_active ? 'badge-success' : 'badge-neutral' }}">{{ $c->is_active ? 'Đang dùng' : 'Tạm ngưng' }}</span></td>
                    <td class="whitespace-nowrap px-4 py-2 text-right">
                        @if($canEdit)
                        <button type="button" class="btn-ghost" data-component="{{ json_encode(['id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'group' => $c->group, 'calc_type' => $c->calc_type, 'day_basis' => $c->day_basis,
                            'default_amount' => (int) $c->default_amount, 'rate' => $c->rate !== null ? rtrim(rtrim($c->rate, '0'), '.') : '', 'attendance_threshold_pct' => $c->attendance_threshold_pct !== null ? rtrim(rtrim($c->attendance_threshold_pct, '0'), '.') : '',
                            'prorate_partial_month' => $c->prorate_partial_month, 'is_taxable' => $c->is_taxable, 'tax_exempt_cap' => $c->tax_exempt_cap !== null ? (int) $c->tax_exempt_cap : '',
                            'counts_for_insurance' => $c->counts_for_insurance, 'show_on_payslip' => $c->show_on_payslip, 'contract_aliases' => implode(', ', $c->contract_aliases ?? []),
                            'sort_order' => $c->sort_order, 'is_active' => $c->is_active, 'scope' => $c->branch_id ? ($c->branch?->name ?? 'Chi nhánh') : 'Toàn hệ thống'], JSON_UNESCAPED_UNICODE) }}"
                            data-action="{{ route('payroll-components.update', $c) }}" onclick="openEditPayrollComponent(this)" aria-label="Sửa {{ $c->name }}"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                        <button type="button" class="btn-ghost text-red-600" data-name="{{ $c->name }}" data-action="{{ route('payroll-components.destroy', $c) }}" onclick="openDeletePayrollComponent(this)" aria-label="Xoá {{ $c->name }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">Chưa có khoản lương nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
