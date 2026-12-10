@php
    $modalId = 'edit-staffing-line';
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa dòng cơ cấu'])
<form id="{{ $modalId }}-form" method="POST" action="{{ old('_line_id') ? route('payroll-staffing-lines.update', (int) old('_line_id')) : '#' }}" class="pcrm-modal-body space-y-4" data-modal-body>
    @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_line_id" id="{{ $modalId }}-id" value="{{ old('_line_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm">Nhân viên <strong id="{{ $modalId }}-employee"></strong></p>
    <p class="text-xs text-slate-500">Số liệu là ảnh chụp từ hợp đồng lúc lập. Sửa ở đây không làm đổi hợp đồng gốc; dòng đã sửa được giữ nguyên khi đồng bộ lại.</p>
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="form-label" for="{{ $modalId }}-pay_basis">Hình thức trả lương</label>
            <select class="form-input" id="{{ $modalId }}-pay_basis" name="pay_basis" required>@foreach(\App\Models\PayrollStaffingLine::PAY_BASES as $k => $label)<option value="{{ $k }}" @selected((string) $v('pay_basis', 'monthly') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div><label class="form-label" for="{{ $modalId }}-hourly_rate">Đơn giá lương giờ (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-hourly_rate" name="hourly_rate" value="{{ $v('hourly_rate') }}"><p class="mt-1 text-xs text-slate-500">Bắt buộc khi trả theo giờ.</p></div>
        <div><label class="form-label" for="{{ $modalId }}-base_salary">Lương cơ bản (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-base_salary" name="base_salary" required value="{{ $v('base_salary', 0) }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-performance_salary">Lương hiệu quả (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-performance_salary" name="performance_salary" required value="{{ $v('performance_salary', 0) }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-insured_salary">Lương đóng bảo hiểm (đồng)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-insured_salary" name="insured_salary" required value="{{ $v('insured_salary', 0) }}"></div>
        <div><label class="form-label" for="{{ $modalId }}-pit_method">Cách khấu trừ thuế</label>
            <select class="form-input" id="{{ $modalId }}-pit_method" name="pit_method" required>@foreach(\App\Models\PayrollStaffingLine::PIT_METHODS as $k => $label)<option value="{{ $k }}" @selected((string) $v('pit_method', 'progressive') === $k)>{{ $label }}</option>@endforeach</select></div>
        <div><label class="form-label" for="{{ $modalId }}-dependents_count">Số người phụ thuộc</label><input class="form-input" type="number" min="0" max="20" id="{{ $modalId }}-dependents_count" name="dependents_count" required value="{{ $v('dependents_count', 0) }}"></div>
        <div class="grid gap-2 self-end text-sm">
            <label class="inline-flex items-center gap-1.5"><input type="hidden" name="is_insured" value="0"><input type="checkbox" name="is_insured" value="1" id="{{ $modalId }}-is_insured" @checked($isOld ? (bool) old('is_insured') : true)>Có đóng bảo hiểm</label>
            <label class="inline-flex items-center gap-1.5"><input type="hidden" name="has_commitment_08" value="0"><input type="checkbox" name="has_commitment_08" value="1" id="{{ $modalId }}-has_commitment_08" @checked($isOld && (bool) old('has_commitment_08'))>Có cam kết thu nhập thấp</label>
        </div>
        <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><input class="form-input" maxlength="500" id="{{ $modalId }}-note" name="note" value="{{ $v('note') }}"></div>
    </div>
    @if($allowanceComponents->isNotEmpty())
    <fieldset class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
        <legend class="px-1 text-sm font-semibold">Phụ cấp (đồng, để trống hoặc 0 để bỏ)</legend>
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach($allowanceComponents as $c)
            <div><label class="form-label" for="{{ $modalId }}-a-{{ $c->code }}">{{ $c->name }}<span class="ml-1 text-xs text-slate-500">({{ \App\Models\PayrollComponent::CALC_TYPES[$c->calc_type] ?? $c->calc_type }})</span></label>
                <input class="form-input" inputmode="numeric" id="{{ $modalId }}-a-{{ $c->code }}" name="allowances[{{ $c->code }}]" data-allowance="{{ $c->code }}" value="{{ $isOld ? old('allowances.'.$c->code) : '' }}"></div>
            @endforeach
        </div>
    </fieldset>
    @endif
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu dòng</button></footer>
@include('hr.partials.modal-end')
