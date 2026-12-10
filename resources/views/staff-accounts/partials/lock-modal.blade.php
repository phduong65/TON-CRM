@php($modalId = 'lock-account')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Khóa tài khoản'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="#" class="space-y-3">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Khóa tài khoản của <strong id="lock-account-name"></strong>? Mọi phiên đăng nhập đang mở (web, ứng dụng di động) bị đăng xuất ngay. Có thể mở khóa lại sau.</p>
        <div><label class="form-label" for="{{ $modalId }}-reason">Lý do (không bắt buộc)</label><textarea class="form-input" id="{{ $modalId }}-reason" name="reason" rows="3" maxlength="500">{{ old('_modal') === $modalId ? old('reason') : '' }}</textarea></div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Không khóa</button><button class="btn-danger" type="submit" form="{{ $modalId }}-form"><i class="bi bi-lock" aria-hidden="true"></i> Khóa tài khoản</button></footer>
@include('hr.partials.modal-end')
