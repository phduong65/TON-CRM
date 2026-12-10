@php($modalId = 'delete-template-'.$template->id)
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xoá mẫu hành trình'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('onboarding-templates.destroy', $template) }}">
        @csrf @method('DELETE')
        <p class="text-sm">Xoá mẫu <strong>{{ $template->name }}</strong>? Người đang hội nhập vẫn giữ nguyên checklist đã chụp. Mã mẫu không dùng lại được.</p>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form">Xoá mẫu</button></footer>
@include('hr.partials.modal-end')
