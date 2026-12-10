@php
    $modalId = 'owners-onboarding';
    $isOld = old('_modal') === $modalId;
    $values = $isOld ? old() : ['hr_owner_user_id' => $onboarding->hr_owner_user_id, 'manager_user_id' => $onboarding->manager_user_id, 'it_owner_user_id' => $onboarding->it_owner_user_id, 'buddy_employee_id' => $onboarding->buddy_employee_id];
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Đổi người phụ trách'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('onboarding.update', $onboarding) }}" class="space-y-4">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-xs text-slate-500">Các việc chưa xong của vai trò được đổi sẽ chuyển sang người mới; việc đã xong giữ nguyên.</p>
        @include('onboarding.partials.owner-fields', ['modalId' => $modalId, 'values' => $values])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu</button></footer>
@include('hr.partials.modal-end')
