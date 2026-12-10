@php($modalId = 'create-payroll-component')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thêm khoản lương'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-components.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('payroll-settings.partials.component-fields', ['modalId' => $modalId, 'mode' => 'create'])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu khoản lương</button></footer>
@include('hr.partials.modal-end')
