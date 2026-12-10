@php($modalId = 'delete-staffing-sheet')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá bản nháp cơ cấu'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-staffing.destroy', $sheet) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá bản nháp cơ cấu tháng <strong>{{ $sheet->periodLabel() }}</strong> của <strong>{{ $sheet->branch?->name }}</strong>? Toàn bộ dòng nhân viên trong bản nháp sẽ mất. Hợp đồng gốc không bị ảnh hưởng.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá bản nháp</button></footer>
@include('hr.partials.modal-end')
