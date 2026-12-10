@php($modalId = 'edit-payroll-component')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa khoản lương'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_component_id') ? route('payroll-components.update', (int) old('_component_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_component_id" id="{{ $modalId }}-id" value="{{ old('_component_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('payroll-settings.partials.component-fields', ['modalId' => $modalId, 'mode' => 'edit'])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')
