@php($modalId = 'create-asset')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thêm tài sản', 'modalWidth' => 'max-w-5xl'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('assets.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('assets.partials.create-fields', ['modalId' => $modalId])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form"><i class="bi bi-check2-circle" aria-hidden="true"></i> Lưu tài sản</button></footer>
@include('hr.partials.modal-end')
