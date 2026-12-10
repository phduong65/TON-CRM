@php($modalId = 'add-staffing-employee')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thêm nhân viên vào cơ cấu'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-staffing-lines.store', $sheet) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <x-employee-combobox name="employee_id" :employees="$addable" :selected="old('_modal') === $modalId ? old('employee_id') : null" label="Nhân viên (cùng chi nhánh, chưa có trong cơ cấu)" />
    <p class="text-xs text-slate-500">Dòng mới được dựng từ hợp đồng hiện hành của nhân viên và được giữ nguyên khi đồng bộ lại.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Thêm vào cơ cấu</button></footer>
@include('hr.partials.modal-end')
