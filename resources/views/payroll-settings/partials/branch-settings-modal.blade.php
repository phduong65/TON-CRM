@php
    $modalId = 'edit-branch-payroll-setting';
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
    $defaults = \App\Models\PayrollBranchSetting::defaults();
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Cài đặt tính lương của chi nhánh'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_branch_id') ? route('payroll-branch-settings.update', (int) old('_branch_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_branch_id" id="{{ $modalId }}-id" value="{{ old('_branch_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Chi nhánh <strong id="{{ $modalId }}-name"></strong></p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="form-label" for="{{ $modalId }}-region">Vùng lương</label>
                <select class="form-input" id="{{ $modalId }}-region" name="wage_region" required><option value="">— Chọn vùng —</option>@foreach(\App\Models\PayrollBranchSetting::REGIONS as $k => $label)<option value="{{ $k }}" @selected((string) $v('wage_region') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-mode">Cách xác định ngày công chuẩn</label>
                <select class="form-input" id="{{ $modalId }}-mode" name="standard_days_mode" required>@foreach(\App\Models\PayrollBranchSetting::DAYS_MODES as $k => $label)<option value="{{ $k }}" @selected((string) $v('standard_days_mode', 'builder') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-fixed">Số ngày công chuẩn cố định</label><input class="form-input" inputmode="decimal" id="{{ $modalId }}-fixed" name="standard_days_fixed" value="{{ $v('standard_days_fixed') }}"><p class="mt-1 text-xs text-slate-500">Chỉ dùng khi chọn "Số ngày cố định".</p></div>
            <div><label class="form-label" for="{{ $modalId }}-hours">Số giờ chuẩn mỗi ngày</label><input class="form-input" inputmode="decimal" id="{{ $modalId }}-hours" name="standard_hours_per_day" required value="{{ $v('standard_hours_per_day', $defaults['standard_hours_per_day']) }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-staffing">Ngày hạn chốt định biên (1-31)</label><input class="form-input" type="number" min="1" max="31" id="{{ $modalId }}-staffing" name="staffing_due_day" value="{{ $v('staffing_due_day') }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-payday">Ngày trả lương (1-31)</label><input class="form-input" type="number" min="1" max="31" id="{{ $modalId }}-payday" name="pay_day" value="{{ $v('pay_day') }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-qdays">Số ngày được hỏi về phiếu lương</label><input class="form-input" type="number" min="0" max="31" required id="{{ $modalId }}-qdays" name="payslip_question_days" value="{{ $v('payslip_question_days', $defaults['payslip_question_days']) }}"></div>
            <div><label class="form-label" for="{{ $modalId }}-mismatch">Ngưỡng lệch công cần cảnh báo (ngày)</label><input class="form-input" inputmode="decimal" required id="{{ $modalId }}-mismatch" name="attendance_mismatch_threshold_days" value="{{ $v('attendance_mismatch_threshold_days', $defaults['attendance_mismatch_threshold_days']) }}"></div>
            <div class="grid gap-2 text-sm sm:col-span-2 sm:grid-cols-2">
                @foreach([['require_timesheet_confirmation', 'Bắt buộc xác nhận bảng công trước khi tính lương'], ['require_separate_approver', 'Người duyệt lương phải khác người lập'], ['night_premium_enabled', 'Tính phụ cấp làm đêm'], ['payslip_email_include_amounts', 'Email phiếu lương kèm số tiền']] as [$name, $label])
                <label class="inline-flex items-center gap-1.5"><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" name="{{ $name }}" value="1" id="{{ $modalId }}-{{ $name }}" @checked($isOld ? (bool) old($name) : (bool) $defaults[$name])>{{ $label }}</label>
                @endforeach
            </div>
        </div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu cài đặt</button></footer>
@include('hr.partials.modal-end')
