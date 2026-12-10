@php($modalId = 'cancel-onboarding')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Huỷ hành trình hội nhập'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('onboarding.cancel', $onboarding) }}" class="space-y-3">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Huỷ hành trình của <strong>{{ $onboarding->employee?->name }}</strong>? Các việc đã làm vẫn được lưu. Sau khi huỷ có thể bắt đầu lại bằng một hành trình mới.</p>
        <div><label class="form-label" for="{{ $modalId }}-reason">Lý do huỷ</label><textarea class="form-input" id="{{ $modalId }}-reason" name="reason" rows="3" maxlength="500" required>{{ old('_modal') === $modalId ? old('reason') : '' }}</textarea></div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Không huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Huỷ hành trình</button></footer>
@include('hr.partials.modal-end')
