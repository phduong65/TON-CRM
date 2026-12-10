@php($modalId = 'edit-asset')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Sửa tài sản'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_asset_id') ? route('assets.update', (int) old('_asset_id')) : '#' }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_asset_id" id="{{ $modalId }}-id" value="{{ old('_asset_id') }}">@include('hr.partials.errors', ['modalId' => $modalId])
        @include('assets.partials.asset-fields', ['modalId' => $modalId, 'statusOptions' => \App\Models\Asset::STATUSES])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu thay đổi</button></footer>
@include('hr.partials.modal-end')
