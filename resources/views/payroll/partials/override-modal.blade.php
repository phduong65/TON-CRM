@php($modalId = 'override-payroll')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Ghi đè giá trị đầu vào'])
<form id="override-payroll-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <div><label class="form-label" for="{{ $modalId }}-field">Trường</label>
        <select class="form-input" id="{{ $modalId }}-field" name="field" required>@foreach(\App\Models\PayrollLine::OVERRIDABLE as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach</select></div>
    <div><label class="form-label" for="{{ $modalId }}-value">Giá trị mới</label><input class="form-input" type="number" min="0" step="0.01" id="{{ $modalId }}-value" name="value" required></div>
    <div><label class="form-label" for="{{ $modalId }}-reason">Lý do (bắt buộc)</label><input class="form-input" type="text" maxlength="500" id="{{ $modalId }}-reason" name="reason" required></div>
    <p class="text-xs text-slate-500">Hệ thống tính lại dòng lương theo giá trị mới và lưu cả giá trị tự tính để đối chiếu.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="override-payroll-form">Ghi đè</button></footer>
@include('hr.partials.modal-end')
