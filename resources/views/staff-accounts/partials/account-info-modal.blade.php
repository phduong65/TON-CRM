@php($modalId = 'account-info')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Thông tin tài khoản'])
<div class="pcrm-modal-body space-y-3 text-sm" data-modal-body>
    <dl class="grid grid-cols-1 gap-2 sm:grid-cols-2">
        <div><dt class="text-xs text-slate-500">Nhân viên</dt><dd class="font-semibold" id="account-info-name"></dd></div>
        <div><dt class="text-xs text-slate-500">Email đăng nhập</dt><dd class="font-mono" id="account-info-email"></dd></div>
        <div><dt class="text-xs text-slate-500">Trạng thái</dt><dd id="account-info-state"></dd></div>
        <div><dt class="text-xs text-slate-500">Đăng nhập gần nhất</dt><dd id="account-info-last-login"></dd></div>
        <div><dt class="text-xs text-slate-500">Gửi email mời lần cuối</dt><dd id="account-info-invited"></dd></div>
    </dl>
    <div>
        <label class="form-label" for="account-info-link">Link đăng nhập</label>
        <div class="flex gap-2">
            <input class="form-input flex-1 font-mono text-xs" id="account-info-link" type="text" readonly value="{{ route('login') }}">
            <button type="button" class="btn-secondary whitespace-nowrap" onclick="copyLoginLink(this)"><i class="bi bi-clipboard" aria-hidden="true"></i> Sao chép</button>
        </div>
        <p class="mt-1 text-xs text-slate-500">Mật khẩu do nhân viên tự đặt qua email mời — hệ thống không lưu hay hiển thị mật khẩu. Nếu quên, nhân viên dùng "Quên mật khẩu" ở trang đăng nhập.</p>
    </div>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Đóng</button></footer>
@include('hr.partials.modal-end')
