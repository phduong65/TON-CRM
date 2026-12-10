@php
    $modalId = 'edit-insurance-unit';
    $isOld = old('_modal') === $modalId;
    $v = fn (string $key, $default = '') => $isOld ? old($key, $default) : $default;
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thông tin đơn vị tham gia BHXH'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_branch_id') ? route('insurance.settings.update', (int) old('_branch_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_branch_id" id="{{ $modalId }}-id" value="{{ old('_branch_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Chi nhánh <strong id="{{ $modalId }}-name"></strong></p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="form-label" for="{{ $modalId }}-code">Mã đơn vị</label><input class="form-input" id="{{ $modalId }}-code" name="unit_code" maxlength="50" value="{{ $v('unit_code') }}" autocomplete="off"></div>
            <div><label class="form-label" for="{{ $modalId }}-agency">Cơ quan BHXH quản lý</label><input class="form-input" id="{{ $modalId }}-agency" name="agency_name" maxlength="200" value="{{ $v('agency_name') }}" autocomplete="off"></div>
            <div><label class="form-label" for="{{ $modalId }}-mode">Chi trả thay BHXH</label>
                <select class="form-input" id="{{ $modalId }}-mode" name="pay_in_lieu_mode" required>@foreach(\App\Models\InsuranceUnitSetting::PAY_IN_LIEU_MODES as $k => $label)<option value="{{ $k }}" @selected((string) $v('pay_in_lieu_mode', 'none') === $k)>{{ $label }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-due">Ngày hạn nộp hằng tháng (1-31)</label><input class="form-input" type="number" min="1" max="31" id="{{ $modalId }}-due" name="payment_due_day" value="{{ $v('payment_due_day') }}"><p class="mt-1 text-xs text-slate-500">Dùng để nhắc việc biến động chưa báo (tính theo ngày này của tháng kế tiếp).</p></div>
            <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><textarea class="form-input" id="{{ $modalId }}-note" name="note" rows="2" maxlength="1000">{{ $v('note') }}</textarea></div>
        </div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
window.openEditInsuranceUnit = function (button) {
    const p = JSON.parse(button.dataset.unit);
    const id = 'edit-insurance-unit';
    document.getElementById(id + '-form').action = button.dataset.action;
    document.getElementById(id + '-id').value = p.id;
    document.getElementById(id + '-name').textContent = p.name;
    const set = function (suffix, value) { document.getElementById(id + '-' + suffix).value = value == null ? '' : value; };
    set('code', p.unit_code); set('agency', p.agency_name); set('mode', p.pay_in_lieu_mode); set('due', p.payment_due_day); set('note', p.note);
    openModal(id);
};
</script>
@endpush
