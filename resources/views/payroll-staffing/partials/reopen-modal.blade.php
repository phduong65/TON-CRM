@php($modalId = 'reopen-staffing-sheet')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Mở lại cơ cấu về bản nháp'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-staffing.reopen', $sheet) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm">Mở lại cơ cấu tháng <strong>{{ $sheet->periodLabel() }}</strong> để chỉnh sửa. Việc này được ghi vào nhật ký.</p>
    <div><label class="form-label" for="{{ $modalId }}-reason">Lý do mở lại</label>
        <textarea class="form-input" id="{{ $modalId }}-reason" name="reason" rows="3" maxlength="500" required>{{ old('_modal') === $modalId ? old('reason') : '' }}</textarea></div>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Mở lại</button></footer>
@include('hr.partials.modal-end')
