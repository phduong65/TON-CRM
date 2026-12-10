@php($modalId = 'renew-asset')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Gia hạn phần mềm / tài khoản'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ old('_asset_id') && old('_modal') === $modalId ? route('assets.renew', (int) old('_asset_id')) : '#' }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="_asset_id" id="{{ $modalId }}-id" value="{{ old('_asset_id') }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        @if($errors->has('renewal') && old('_modal') === $modalId)<p class="text-sm text-red-700 dark:text-red-300">{{ $errors->first('renewal') }}</p>@endif
        <p class="text-sm">Gia hạn <strong id="{{ $modalId }}-name"></strong>: ngày gia hạn kế tiếp sẽ cộng thêm một chu kỳ (<span id="{{ $modalId }}-cycle"></span> tháng).</p>
        <div><label class="form-label" for="{{ $modalId }}-cost">Chi phí kỳ này (đồng, có thể bỏ trống)</label><input class="form-input" inputmode="numeric" id="{{ $modalId }}-cost" name="renewal_cost"></div>
        <div><label class="form-label" for="{{ $modalId }}-note">Ghi chú</label><input class="form-input" id="{{ $modalId }}-note" name="note" maxlength="500"></div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Xác nhận gia hạn</button></footer>
@include('hr.partials.modal-end')
