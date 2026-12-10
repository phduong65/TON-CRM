@php($modalId = 'edit-payroll-parameter')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa phiên bản tham số'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_parameter_id') ? route('payroll-parameters.update', (int) old('_parameter_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_parameter_id" id="{{ $modalId }}-id" value="{{ old('_parameter_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900 dark:bg-amber-950 dark:text-amber-100">Nếu phiên bản này đã được xác nhận, sửa nội dung sẽ <strong>xoá xác nhận</strong> và cần xác nhận lại.</p>
        @include('payroll-settings.partials.parameter-fields', ['modalId' => $modalId, 'mode' => 'edit'])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')
