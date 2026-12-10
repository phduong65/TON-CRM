@php($modalId = 'create-c12')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Nhập số liệu mẫu C12'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('insurance.c12.store') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('insurance.partials.c12-fields', ['modalId' => $modalId, 'mode' => 'create'])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu C12</button></footer>
@include('hr.partials.modal-end')
