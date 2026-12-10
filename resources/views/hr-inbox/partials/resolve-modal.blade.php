@php($modalId = 'resolveTaskModal')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Đánh dấu đã xử lý'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('hr-inbox.resolve') }}" class="space-y-3">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
        <input type="hidden" name="task_key" id="{{ $modalId }}-key" value="{{ old('task_key') }}">
        <p class="text-sm">Việc: <strong id="{{ $modalId }}-title"></strong></p>
        <div><label for="{{ $modalId }}-note" class="block text-sm font-medium mb-1">Ghi chú (không bắt buộc)</label>
            <textarea id="{{ $modalId }}-note" name="note" rows="3" maxlength="1000" class="form-input w-full">{{ old('note') }}</textarea></div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Xác nhận đã xử lý</button></footer>
@include('hr.partials.modal-end')
@push('scripts')
<script>
function openResolveModal(btn) {
    document.getElementById('resolveTaskModal-key').value = btn.dataset.taskKey;
    document.getElementById('resolveTaskModal-title').textContent = btn.dataset.taskTitle;
    openModal('resolveTaskModal');
}
</script>
@endpush
