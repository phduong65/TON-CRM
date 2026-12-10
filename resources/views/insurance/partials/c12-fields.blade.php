{{-- Trường nhập C12 dùng chung cho modal tạo và sửa. Biến: $modalId, $mode (create|edit). --}}
@php
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
@endphp
<div class="grid gap-4 sm:grid-cols-2">
    @if($mode === 'create')
    <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh</label>
        <select class="form-input" id="{{ $modalId }}-branch" name="branch_id" required><option value="">— Chọn chi nhánh —</option>@foreach($uploadBranches as $b)<option value="{{ $b->id }}" data-unit="{{ $defaultUnitCodes[$b->id] ?? '' }}" @selected((string) $v('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-month">Tháng</label><input class="form-input" type="month" id="{{ $modalId }}-month" name="month" required value="{{ $v('month') }}"></div>
    @else
    <p class="text-sm sm:col-span-2"><strong id="{{ $modalId }}-label"></strong></p>
    @endif
    <div><label class="form-label" for="{{ $modalId }}-unit">Mã đơn vị</label><input class="form-input" id="{{ $modalId }}-unit" name="unit_code" maxlength="50" value="{{ $v('unit_code') }}" autocomplete="off"><p class="mt-1 text-xs text-slate-500">Để trống sẽ lấy theo thiết lập đơn vị của chi nhánh.</p></div>
    <div><label class="form-label" for="{{ $modalId }}-headcount">Số lao động tham gia</label><input class="form-input" type="number" min="0" id="{{ $modalId }}-headcount" name="headcount" required value="{{ $v('headcount') }}"></div>
    <div><label class="form-label" for="{{ $modalId }}-fund">Quỹ lương đóng bảo hiểm (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-fund" name="insured_salary_fund" required value="{{ $v('insured_salary_fund') }}" autocomplete="off"></div>
    <div><label class="form-label" for="{{ $modalId }}-due">Số tiền phải đóng (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-due" name="amount_due" required value="{{ $v('amount_due') }}" autocomplete="off"></div>
    <div><label class="form-label" for="{{ $modalId }}-paid">Số đã nộp (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-paid" name="amount_paid" value="{{ $v('amount_paid') }}" autocomplete="off"></div>
    <div><label class="form-label" for="{{ $modalId }}-prior">Số dư kỳ trước (đồng, âm là nợ)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-prior" name="prior_balance" required value="{{ $v('prior_balance', '0') }}" autocomplete="off"></div>
    <div><label class="form-label" for="{{ $modalId }}-late">Tiền chậm đóng (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-late" name="late_interest" required value="{{ $v('late_interest', '0') }}" autocomplete="off"></div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-file">File C12 (PDF, JPG, PNG, tối đa 10MB){{ $mode === 'edit' ? ' — để trống nếu giữ file cũ' : '' }}</label>
        <input class="form-input" type="file" id="{{ $modalId }}-file" name="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" {{ $mode === 'create' ? 'required' : '' }}>
        @if($mode === 'edit')<p class="mt-1 text-xs text-slate-500">File hiện tại: <span id="{{ $modalId }}-file-name">—</span></p>@endif</div>
    <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><textarea class="form-input" id="{{ $modalId }}-note" name="note" rows="2" maxlength="2000">{{ $v('note') }}</textarea></div>
</div>
