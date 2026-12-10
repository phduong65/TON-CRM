@php($modalId = 'approve-staffing-sheet')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Duyệt cơ cấu nhân sự'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-staffing.approve', $sheet) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf
    <p class="text-sm">Duyệt cơ cấu tháng <strong>{{ $sheet->periodLabel() }}</strong> của <strong>{{ $sheet->branch?->name }}</strong> ({{ $lines->count() }} nhân viên)?</p>
    <p class="text-sm text-slate-600 dark:text-slate-300">Sau khi duyệt, cơ cấu chỉ đọc. Muốn sửa phải mở lại và nêu lý do.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Duyệt cơ cấu</button></footer>
@include('hr.partials.modal-end')
