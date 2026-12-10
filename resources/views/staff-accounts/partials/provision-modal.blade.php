@php($modalId = 'provision-accounts')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Cấp tài khoản đăng nhập'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('staff-accounts.provision') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">
        <div id="provision-ids"></div>
        @include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Sẽ tạo tài khoản cho <strong id="provision-total">0</strong> nhân viên. Mỗi người nhận một email mời để <strong>tự đặt mật khẩu</strong> (link có hiệu lực 3 ngày). Hệ thống không gửi và không hiển thị mật khẩu.</p>
        <div><label class="form-label" for="{{ $modalId }}-role">Vai trò</label>
            <select class="form-input" id="{{ $modalId }}-role" name="role" required>
                @foreach($roleLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <p class="mt-1 text-xs text-slate-500">Vai trò cao hơn (quản lý, giám đốc...) gán trong Quản lý người dùng.</p></div>
        <div><p class="form-label">Danh sách nhân viên</p>
            <ul id="provision-list" class="max-h-48 list-disc space-y-0.5 overflow-auto rounded-lg border border-slate-200 p-3 pl-7 text-sm dark:border-slate-700"></ul></div>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form"><i class="bi bi-person-plus" aria-hidden="true"></i> Cấp tài khoản và gửi email mời</button></footer>
@include('hr.partials.modal-end')
