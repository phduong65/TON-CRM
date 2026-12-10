@php($modalId = 'create-asset-category')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thêm nhóm tài sản'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('asset-categories.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('assets.partials.category-fields', ['modalId' => $modalId])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu nhóm</button></footer>
@include('hr.partials.modal-end')

@php($modalId = 'edit-asset-category')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa nhóm tài sản'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_category_id') ? route('asset-categories.update', (int) old('_category_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_category_id" id="{{ $modalId }}-id" value="{{ old('_category_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('assets.partials.category-fields', ['modalId' => $modalId])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')

@php($modalId = 'delete-asset-category')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá nhóm tài sản'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf @method('DELETE')
    <p class="text-sm">Xoá nhóm <strong id="{{ $modalId }}-name"></strong>? Chỉ xoá được nhóm không còn tài sản.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá</button></footer>
@include('hr.partials.modal-end')
