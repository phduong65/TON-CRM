@php($yes = fn ($v) => $v ? 'Có' : 'Không')
<div class="card overflow-hidden">
    <div class="border-b border-slate-200 px-5 py-3 text-sm dark:border-slate-700"><p><strong>{{ $branches->count() }}</strong> chi nhánh trong phạm vi của bạn</p></div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><th class="px-4 py-2">Chi nhánh</th><th class="px-4 py-2">Vùng lương</th><th class="px-4 py-2">Ngày công chuẩn</th><th class="px-4 py-2">Giờ/ngày</th><th class="px-4 py-2">Hạn định biên · ngày trả lương</th><th class="px-4 py-2">Kiểm soát</th><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @forelse($branches as $b)
                @php($s = $settings->get($b->id))
                <tr>
                    <td class="px-4 py-2 font-medium">{{ $b->name }}</td>
                    @if($s)
                    <td class="px-4 py-2">{{ \App\Models\PayrollBranchSetting::REGIONS[$s->wage_region] ?? $s->wage_region }}</td>
                    <td class="px-4 py-2">{{ \App\Models\PayrollBranchSetting::DAYS_MODES[$s->standard_days_mode] ?? $s->standard_days_mode }}@if($s->standard_days_mode === 'fixed') · {{ rtrim(rtrim($s->standard_days_fixed, '0'), '.') }} ngày @endif</td>
                    <td class="px-4 py-2 tabular-nums">{{ rtrim(rtrim($s->standard_hours_per_day, '0'), '.') }}</td>
                    <td class="px-4 py-2 text-xs">Ngày {{ $s->staffing_due_day ?? '—' }} · Ngày {{ $s->pay_day ?? '—' }}</td>
                    <td class="px-4 py-2 text-xs">Xác nhận bảng công: {{ $yes($s->require_timesheet_confirmation) }}<br>Người duyệt riêng: {{ $yes($s->require_separate_approver) }}<br>Phụ cấp đêm: {{ $yes($s->night_premium_enabled) }}</td>
                    @else
                    <td class="px-4 py-2 text-amber-700 dark:text-amber-300" colspan="5"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Chưa thiết lập. Chọn vùng lương để bắt đầu.</td>
                    @endif
                    <td class="whitespace-nowrap px-4 py-2 text-right">
                        @if($manages((int) $b->id, 'edit-payroll-settings'))
                        @php($model = $s ?? \App\Models\PayrollBranchSetting::forBranch($b->id))
                        <button type="button" class="btn-secondary" data-branch="{{ $b->name }}" data-action="{{ route('payroll-branch-settings.update', $b) }}"
                            data-setting="{{ json_encode(['id' => $b->id, 'wage_region' => $model->wage_region, 'standard_days_mode' => $model->standard_days_mode,
                                'standard_days_fixed' => $model->standard_days_fixed !== null ? rtrim(rtrim($model->standard_days_fixed, '0'), '.') : '', 'standard_hours_per_day' => rtrim(rtrim((string) $model->standard_hours_per_day, '0'), '.'),
                                'staffing_due_day' => $model->staffing_due_day, 'pay_day' => $model->pay_day, 'require_timesheet_confirmation' => (bool) $model->require_timesheet_confirmation,
                                'require_separate_approver' => (bool) $model->require_separate_approver, 'night_premium_enabled' => (bool) $model->night_premium_enabled,
                                'payslip_question_days' => $model->payslip_question_days, 'attendance_mismatch_threshold_days' => rtrim(rtrim((string) $model->attendance_mismatch_threshold_days, '0'), '.') ?: '0',
                                'payslip_email_include_amounts' => (bool) $model->payslip_email_include_amounts], JSON_UNESCAPED_UNICODE) }}"
                            onclick="openBranchPayrollSetting(this)"><i class="bi bi-pencil" aria-hidden="true"></i> {{ $s ? 'Sửa' : 'Thiết lập' }}</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="px-4 py-8 text-center text-slate-500">Bạn chưa được gán chi nhánh nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
