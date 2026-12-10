@php
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
    $flag = fn (string $key, bool $default) => $isOld ? (bool) old($key) : $default;
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    @if($mode === 'create')
    <div><label class="form-label" for="{{ $modalId }}-code">Mã khoản</label><input class="form-input" id="{{ $modalId }}-code" name="code" required maxlength="50" pattern="[a-z0-9_]+" placeholder="vd: meal_allowance" value="{{ $v('code') }}"><p class="mt-1 text-xs text-slate-500">Chữ thường, số, gạch dưới. Không đổi được sau khi tạo.</p></div>
    <div><label class="form-label" for="{{ $modalId }}-branch">Phạm vi</label>
        <select class="form-input" id="{{ $modalId }}-branch" name="branch_id">
            @if($manages(null, 'edit-payroll-settings'))<option value="">Toàn hệ thống</option>@endif
            @foreach($branches as $b)@if($manages($b->id, 'edit-payroll-settings'))<option value="{{ $b->id }}" @selected((string) $v('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endif @endforeach
        </select></div>
    @else
    <p class="text-sm sm:col-span-2">Mã <strong id="{{ $modalId }}-code-label"></strong> · phạm vi <strong id="{{ $modalId }}-scope-label"></strong></p>
    @endif
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-name">Tên khoản</label><input class="form-input" id="{{ $modalId }}-name" name="name" required maxlength="150" value="{{ $v('name') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-group">Nhóm</label>
        <select class="form-input" id="{{ $modalId }}-group" name="group" required>@foreach(\App\Models\PayrollComponent::GROUPS as $key => $label)<option value="{{ $key }}" @selected((string) $v('group', 'allowance') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-calc">Cách tính</label>
        <select class="form-input" id="{{ $modalId }}-calc" name="calc_type" required>@foreach(\App\Models\PayrollComponent::CALC_TYPES as $key => $label)<option value="{{ $key }}" @selected((string) $v('calc_type', 'fixed_monthly') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-basis">Căn cứ ngày</label>
        <select class="form-input" id="{{ $modalId }}-basis" name="day_basis" required>@foreach(\App\Models\PayrollComponent::DAY_BASES as $key => $label)<option value="{{ $key }}" @selected((string) $v('day_basis', 'worked') === $key)>{{ $label }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-amount">Số tiền mặc định (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-amount" name="default_amount" value="{{ $v('default_amount', 0) }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-rate">Tỷ lệ % lương đóng bảo hiểm</label><input class="form-input" inputmode="decimal" id="{{ $modalId }}-rate" name="rate" value="{{ $v('rate') }}"><p class="mt-1 text-xs text-slate-500">Chỉ cho cách tính theo % lương đóng bảo hiểm.</p></div>
    <div><label class="form-label" for="{{ $modalId }}-threshold">Ngưỡng chuyên cần (%)</label><input class="form-input" inputmode="decimal" id="{{ $modalId }}-threshold" name="attendance_threshold_pct" value="{{ $v('attendance_threshold_pct') }}"><p class="mt-1 text-xs text-slate-500">Chỉ cho cách tính "Đủ nếu đạt ngưỡng".</p></div>
    <div><label class="form-label" for="{{ $modalId }}-cap">Trần miễn thuế (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-cap" name="tax_exempt_cap" value="{{ $v('tax_exempt_cap') }}"><p class="mt-1 text-xs text-slate-500">Chỉ cho khoản không chịu thuế. Để trống nếu chưa có căn cứ.</p></div>
    <div><label class="form-label" for="{{ $modalId }}-sort">Thứ tự hiển thị</label><input class="form-input" type="number" min="0" id="{{ $modalId }}-sort" name="sort_order" value="{{ $v('sort_order', 0) }}"></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-aliases">Tên gọi trong hợp đồng (cách nhau dấu phẩy)</label><input class="form-input" id="{{ $modalId }}-aliases" name="contract_aliases" maxlength="500" value="{{ $v('contract_aliases') }}"></div>
    <div class="grid gap-2 text-sm sm:col-span-2 sm:grid-cols-2">
        @foreach([['prorate_partial_month', 'Tính theo tỷ lệ khi làm không đủ tháng', true], ['is_taxable', 'Chịu thuế thu nhập cá nhân', false], ['counts_for_insurance', 'Tính vào lương đóng bảo hiểm', false], ['show_on_payslip', 'Hiện trên phiếu lương', true], ['is_active', 'Đang sử dụng', true]] as [$name, $label, $default])
        <label class="inline-flex items-center gap-1.5"><input type="hidden" name="{{ $name }}" value="0"><input type="checkbox" name="{{ $name }}" value="1" id="{{ $modalId }}-{{ $name }}" @checked($flag($name, $default))>{{ $label }}</label>
        @endforeach
    </div>
</div>
