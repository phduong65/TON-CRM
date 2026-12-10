@php($modalId = 'import-payroll')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Nhập KPI, thưởng, tạm ứng từ Excel'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll.import', $period) }}" enctype="multipart/form-data" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <div><label class="form-label" for="{{ $modalId }}-file">Tệp Excel (.xlsx, tối đa 5MB)</label><input class="form-input" type="file" id="{{ $modalId }}-file" name="file" accept=".xlsx" required></div>
    <p class="text-xs text-slate-500">Cột: employee_code, kpi_pct, bonus, advance, compensation. Dùng nút "Mẫu nhập" để tải tệp mẫu. Bạn sẽ xem trước kết quả rồi mới xác nhận ghi.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Xem trước</button></footer>
@include('hr.partials.modal-end')
