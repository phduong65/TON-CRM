@php($modalId = 'delete-payroll-period')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá bảng lương đang mở'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll.destroy', $period) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá bảng lương tháng <strong>{{ $period->periodLabel() }}</strong> của <strong>{{ $period->branch?->name }}</strong>? Mọi dòng đã tính và số nhập tay sẽ mất. Cơ cấu nhân sự không bị ảnh hưởng.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá bảng lương</button></footer>
@include('hr.partials.modal-end')
