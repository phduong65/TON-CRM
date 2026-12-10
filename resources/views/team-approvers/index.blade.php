@extends('layouts.admin')

@section('title', 'Người duyệt đơn')
@section('page-title', 'Người duyệt đơn')
@section('page-subtitle', 'Chọn người được duyệt đơn nghỉ phép và yêu cầu của từng đội nhóm')
@section('breadcrumb', 'Nhân sự / Người duyệt đơn')

@section('content')
<div class="mb-4 rounded-xl border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100" role="note">
    <i class="bi bi-info-circle" aria-hidden="true"></i>
    Người duyệt theo đội được <strong>cộng thêm</strong> vào quyền hiện có: quản lý và giám đốc vẫn duyệt mọi đơn như cũ. Áp dụng cho đơn nghỉ phép và các yêu cầu (không áp dụng cho đơn đổi ca). Người duyệt không tự duyệt đơn của chính mình. Đội chưa chọn người duyệt thì giữ nguyên luồng cũ.
</div>

@if($teams->isEmpty())
<div class="card p-10 text-center text-slate-500">Chưa có đội nhóm nào trong phạm vi được cấp quyền.</div>
@else
<div class="card overflow-hidden">
    <div class="overflow-auto">
        <table class="w-full min-w-[720px] text-sm tabular-nums">
            <thead><tr><th class="table-th">Đội nhóm</th><th class="table-th">Chi nhánh</th><th class="table-th">Nhân viên</th><th class="table-th">Người duyệt</th><th class="table-th">Thao tác</th></tr></thead>
            <tbody>
            @foreach($teams as $team)
            @php($approverIds = $team->leaveApprovers->pluck('user_id')->map(fn ($id) => (int) $id)->values())
            <tr class="border-b border-slate-200 last:border-0 dark:border-slate-700">
                <td class="px-4 py-3 font-semibold">{{ $team->name }}</td>
                <td class="px-4 py-3">{{ $team->branch?->name ?? '—' }}</td>
                <td class="px-4 py-3">{{ number_format($team->members_count) }}</td>
                <td class="px-4 py-3">
                    @forelse($approverIds as $id)
                    <span class="mr-1 inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-xs dark:bg-slate-700">{{ $namesById[$id] ?? ('#'.$id) }}</span>
                    @empty
                    <span class="text-xs text-slate-400">Chưa chọn — dùng luồng duyệt chung</span>
                    @endforelse
                </td>
                <td class="px-4 py-3">
                    <button type="button" class="btn-secondary whitespace-nowrap" onclick="openTeamApprovers(this)"
                            data-action="{{ route('team-approvers.update', $team) }}" data-team="{{ $team->name }}" data-user-ids="{{ $approverIds->toJson() }}">
                        <i class="bi bi-person-check" aria-hidden="true"></i> Chọn người duyệt</button>
                </td>
            </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
@endsection

@push('modals')
@php($modalId = 'team-approvers')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Chọn người duyệt đơn'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="#" class="space-y-3">
        @csrf @method('PUT')<input type="hidden" name="_modal" value="{{ $modalId }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Đội nhóm: <strong id="team-approvers-team"></strong> — tối đa {{ $maxApprovers }} người. Chỉ hiện tài khoản đang hoạt động có quyền duyệt (vai trò Trưởng nhóm được cấp sẵn quyền "Duyệt đơn theo đội").</p>
        <fieldset class="max-h-72 space-y-1 overflow-auto rounded-lg border border-slate-200 p-3 dark:border-slate-700">
            <legend class="px-1 text-xs text-slate-500">Người duyệt</legend>
            @forelse($candidates as $c)
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="user_ids[]" value="{{ $c->id }}" class="js-approver-check"> <span>{{ $c->name }} <span class="text-xs text-slate-500">{{ $c->email }}</span></span></label>
            @empty
            <p class="text-sm text-slate-500">Chưa có tài khoản nào đủ điều kiện. Gán quyền "Duyệt đơn theo đội" cho vai trò Trưởng nhóm trong Vai trò & Quyền hạn.</p>
            @endforelse
        </fieldset>
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Lưu</button></footer>
@include('hr.partials.modal-end')
@endpush
@include('hr.partials.modal-script')
@push('scripts')
<script>
window.openTeamApprovers = function (button) {
    const ids = JSON.parse(button.dataset.userIds || '[]').map(String);
    document.getElementById('team-approvers-form').action = button.dataset.action;
    document.getElementById('team-approvers-team').textContent = button.dataset.team;
    document.querySelectorAll('.js-approver-check').forEach(function (c) { c.checked = ids.indexOf(c.value) !== -1; });
    openModal('team-approvers');
};
</script>
@endpush
