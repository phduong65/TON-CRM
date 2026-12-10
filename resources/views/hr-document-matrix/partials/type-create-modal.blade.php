@php($modalId = 'createDocTypeModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thêm loại giấy tờ'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('hr-document-types.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('hr-document-matrix.partials.type-fields', ['modalId' => $modalId])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu loại giấy tờ</button></footer>
@include('hr.partials.modal-end')
