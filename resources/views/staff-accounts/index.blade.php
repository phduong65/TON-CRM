@extends('layouts.admin')

@section('title', 'Tài khoản nhân viên')
@section('page-title', 'Tài khoản nhân viên')
@section('page-subtitle', 'Cấp tài khoản đăng nhập hàng loạt, theo dõi kích hoạt, khóa và mở khóa')
@section('breadcrumb', 'Nhân sự / Tài khoản nhân viên')

@section('page-actions')
<button type="button" class="btn-primary" onclick="openProvisionModal()"><i class="bi bi-person-plus" aria-hidden="true"></i> Cấp tài khoản đã chọn <span id="provision-count-badge" class="ml-1 rounded-full bg-white/25 px-2 text-xs tabular-nums">0</span></button>
@endsection

@section('content')
@php
    $stateMeta = \App\Services\Hr\Accounts\StaffAccountService::STATES;
    $tones = ['locked' => 'text-red-600 dark:text-red-400', 'resigned_open' => 'text-red-600 dark:text-red-400', 'invited' => 'text-amber-600 dark:text-amber-400'];
@endphp

<div class="mb-5 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7" aria-label="Số liệu tài khoản theo trạng thái">
    @foreach($stateMeta as $key => [$label, $badge])
    @php($value = (int) ($counts[$key] ?? 0))
    <a href="{{ route('staff-accounts.index', ['status' => $key]) }}" class="card p-4 transition hover:shadow-md {{ $status === $key ? 'ring-2 ring-pcrm-600' : '' }}">
        <p class="text-xs text-slate-500">{{ $label }}</p>
        <p class="mt-1 text-xl font-bold tabular-nums {{ $value ? ($tones[$key] ?? '') : '' }}">{{ number_format($value) }}</p>
    </a>
    @endforeach
</div>

<form method="GET" action="{{ route('staff-accounts.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 p-4">
    <div class="min-w-48"><label class="form-label" for="sa-status">Trạng thái</label>
        <select class="form-input" id="sa-status" name="status"><option value="">Tất cả</option>@foreach($stateMeta as $key => [$label])<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select></div>
    <div class="min-w-48"><label class="form-label" for="sa-team">Đội nhóm</label>
        <select class="form-input" id="sa-team" name="team_id"><option value="">Tất cả</option>@foreach($teams as $team)<option value="{{ $team->id }}" @selected($teamId === $team->id)>{{ $team->name }}</option>@endforeach</select></div>
    <div class="min-w-56 flex-1"><label class="form-label" for="sa-search">Tìm nhân viên</label>
        <input class="form-input" id="sa-search" name="search" value="{{ $search }}" placeholder="Tên, mã hoặc email..."></div>
    <button class="btn-secondary" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button>
    <a class="btn-ghost" href="{{ route('staff-accounts.index') }}">Xoá lọc</a>
</form>

@if($employees->isEmpty())
<div class="card p-10 text-center text-slate-500">Không có nhân viên nào phù hợp trong phạm vi được cấp quyền.</div>
@else
<div class="card overflow-hidden">
    <div class="overflow-auto">
        <table class="w-full min-w-[960px] text-sm tabular-nums">
            <thead><tr>
                <th class="table-th w-10"><input type="checkbox" id="provision-check-all" aria-label="Chọn tất cả nhân viên chưa có tài khoản trong trang"></th>
                <x-th-sort column="name" label="Nhân viên" /><x-th-sort column="email" label="Email" /><x-th-sort column="state" label="Trạng thái" /><x-th-sort column="last_login_at" label="Đăng nhập gần nhất" /><th class="table-th">Thao tác</th>
            </tr></thead>
            <tbody>
            @foreach($employees as $e)
            @php($state = $states[$e->id] ?? 'none')
            @php($u = $e->user)
            <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
                <td class="px-4 py-3">
                    @if($state === 'none')
                    <input type="checkbox" class="js-provision-check" value="{{ $e->id }}" data-label="{{ $e->name }} ({{ $e->code }})" @disabled(! filled($e->email)) aria-label="Chọn {{ $e->name }}">
                    @endif
                </td>
                <td class="px-4 py-3"><p class="font-semibold">{{ $e->name }}</p><p class="font-mono text-xs text-slate-500">{{ $e->code }} · {{ $e->team?->name }}@if($e->position) · {{ $e->position->name }}@endif</p></td>
                <td class="px-4 py-3 text-xs">
                    @if($u)<span>{{ $u->email }}</span>
                    @elseif(filled($e->email))<span>{{ $e->email }}</span>
                    @else<span class="text-red-600 dark:text-red-400">Thiếu email</span>@endif
                </td>
                <td class="px-4 py-3"><span class="badge {{ $stateMeta[$state][1] }}">{{ $stateMeta[$state][0] }}</span></td>
                <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{{ $u?->last_login_at?->format('d/m/Y H:i') ?? '—' }}</td>
                <td class="px-4 py-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @if($u)
                        <button type="button" class="btn-secondary whitespace-nowrap" onclick="openAccountInfo(this)"
                                data-name="{{ $e->name }}" data-email="{{ $u->email }}" data-state="{{ $stateMeta[$state][0] }}"
                                data-last-login="{{ $u->last_login_at?->format('d/m/Y H:i') ?? 'Chưa ghi nhận' }}"
                                data-invited="{{ $u->invited_at?->format('d/m/Y H:i') ?? '—' }}"><i class="bi bi-info-circle" aria-hidden="true"></i> Thông tin</button>
                        @endif
                        @if(in_array($state, ['invited', 'never'], true))
                        <form method="POST" action="{{ route('staff-accounts.invite', $e) }}" class="inline" onsubmit="return confirm('Gửi lại link đặt mật khẩu tới {{ $u?->email }}?')">@csrf
                            <button class="btn-secondary whitespace-nowrap" type="submit"><i class="bi bi-envelope-arrow-up" aria-hidden="true"></i> Gửi lại link</button></form>
                        @endif
                        @if(in_array($state, ['invited', 'never', 'active', 'resigned_open'], true))
                        <button type="button" class="btn-danger whitespace-nowrap" onclick="openLockModal(this)" data-action="{{ route('staff-accounts.lock', $e) }}" data-name="{{ $e->name }} ({{ $e->code }})"><i class="bi bi-lock" aria-hidden="true"></i> Khóa</button>
                        @elseif($state === 'locked')
                        <form method="POST" action="{{ route('staff-accounts.unlock', $e) }}" class="inline" onsubmit="return confirm('Mở khóa tài khoản của {{ $e->name }}?')">@csrf
                            <button class="btn-secondary whitespace-nowrap" type="submit"><i class="bi bi-unlock" aria-hidden="true"></i> Mở khóa</button></form>
                        @endif
                    </div>
                </td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
<div class="mt-4">{{ $employees->links() }}</div>
@endsection

@push('modals')
@include('staff-accounts.partials.provision-modal')
@include('staff-accounts.partials.account-info-modal')
@include('staff-accounts.partials.lock-modal')
@endpush
@include('hr.partials.modal-script')
@push('scripts')
<script>
(function () {
    const checks = function () { return Array.from(document.querySelectorAll('.js-provision-check:not(:disabled)')); };
    function refreshCount() {
        const n = checks().filter(function (c) { return c.checked; }).length;
        document.getElementById('provision-count-badge').textContent = n;
    }
    document.addEventListener('change', function (event) {
        if (event.target.id === 'provision-check-all') {
            checks().forEach(function (c) { c.checked = event.target.checked; });
        }
        if (event.target.classList && event.target.classList.contains('js-provision-check')) {
            const all = document.getElementById('provision-check-all');
            if (all) all.checked = checks().length > 0 && checks().every(function (c) { return c.checked; });
        }
        refreshCount();
    });
    window.openProvisionModal = function () {
        const selected = checks().filter(function (c) { return c.checked; });
        if (!selected.length) { alert('Hãy tick chọn ít nhất một nhân viên chưa có tài khoản (cần có email).'); return; }
        const holder = document.getElementById('provision-ids');
        holder.innerHTML = '';
        const list = document.getElementById('provision-list');
        list.innerHTML = '';
        selected.forEach(function (c) {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'employee_ids[]'; input.value = c.value;
            holder.appendChild(input);
            const li = document.createElement('li');
            li.textContent = c.dataset.label;
            list.appendChild(li);
        });
        document.getElementById('provision-total').textContent = selected.length;
        openModal('provision-accounts');
    };
    window.openAccountInfo = function (button) {
        document.getElementById('account-info-name').textContent = button.dataset.name;
        document.getElementById('account-info-email').textContent = button.dataset.email;
        document.getElementById('account-info-state').textContent = button.dataset.state;
        document.getElementById('account-info-last-login').textContent = button.dataset.lastLogin;
        document.getElementById('account-info-invited').textContent = button.dataset.invited;
        openModal('account-info');
    };
    window.copyLoginLink = function (button) {
        const text = document.getElementById('account-info-link').value;
        const done = function () { const old = button.innerHTML; button.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i> Đã sao chép'; setTimeout(function () { button.innerHTML = old; }, 1800); };
        if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(text).then(done); return; }
        const field = document.getElementById('account-info-link'); field.select(); document.execCommand('copy'); done();
    };
    window.openLockModal = function (button) {
        document.getElementById('lock-account-form').action = button.dataset.action;
        document.getElementById('lock-account-name').textContent = button.dataset.name;
        openModal('lock-account');
    };
    refreshCount();
})();
</script>
@endpush
