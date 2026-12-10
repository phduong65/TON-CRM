@php($modalId = 'create-payroll-parameter')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Tạo phiên bản tham số'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-parameters.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-100">Phiên bản mới ở trạng thái <strong>chưa xác nhận</strong>. Người có quyền xác nhận (khác người nhập) cần đối chiếu căn cứ trước khi dùng cho kỳ lương thật.</p>
        @include('payroll-settings.partials.parameter-fields', ['modalId' => $modalId, 'mode' => 'create'])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu phiên bản</button></footer>
@include('hr.partials.modal-end')
