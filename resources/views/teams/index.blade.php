@extends('layouts.admin')

@section('title', 'Đội nhóm')
@section('page-title', 'Đội nhóm')
@section('breadcrumb', 'Nhân sự')

@section('page-subtitle')
    Danh sách tất cả đội nhóm trong hệ thống
@endsection

@section('page-actions')
    @can('create-teams')
    <button onclick="openModal('createTeamModal')" class="btn-primary">
        <i class="bi bi-plus-lg"></i>
        <span>Thêm đội nhóm</span>
    </button>
    @endcan
@endsection

@section('content')
    <div class="mb-5">
        <div class="mb-3"><h2 class="text-sm font-bold text-slate-900 dark:text-white">Tổng quan đội nhóm</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Số liệu theo bộ lọc hiện tại</p></div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                ['Tổng đội nhóm', $summary->total, 'bi-diagram-3', 'bg-blue-800', 'Đội nhóm phù hợp bộ lọc'],
                ['Đang hoạt động', $summary->active, 'bi-check-circle', 'bg-emerald-800', 'Đội nhóm đang hoạt động'],
                ['Ngừng hoạt động', $summary->inactive, 'bi-pause-circle', 'bg-slate-700', 'Đội nhóm đã ngừng'],
                ['Chi nhánh', $summary->branches, 'bi-building', 'bg-indigo-800', 'Có đội nhóm trong kết quả'],
            ] as [$label, $value, $icon, $background, $description])
                <div class="{{ $background }} rounded-xl p-4 text-white shadow-sm">
                    <div class="flex items-center gap-2 text-xs font-semibold"><span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/15"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>{{ $label }}</div>
                    <p class="mt-2 text-2xl font-bold tabular-nums">{{ number_format((int) $value) }}</p><p class="mt-1 text-xs text-white/80">{{ $description }}</p>
                </div>
            @endforeach
        </div>
    </div>

    @php $teamFilterActive = request()->anyFilled(['search', 'branch_id', 'status']); @endphp
    <section class="card mb-5" aria-label="Bộ lọc đội nhóm">
        <details open class="group p-4 sm:p-5">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                <span class="flex items-center gap-2 text-sm font-bold text-slate-900 dark:text-slate-100"><i class="bi bi-funnel text-pcrm-600" aria-hidden="true"></i>Bộ lọc đội nhóm @if($teamFilterActive)<span class="badge badge-info">Đang lọc</span>@endif</span>
                <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400"><span class="group-open:hidden">Mở rộng</span><span class="hidden group-open:inline">Thu gọn</span><i class="bi bi-chevron-down group-open:rotate-180" aria-hidden="true"></i></span>
            </summary>
            <form action="{{ route('teams.index') }}" method="GET" class="mt-4 grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-12">
                <div class="xl:col-span-5"><label for="team-search" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Tìm kiếm</label><input id="team-search" type="search" name="search" value="{{ request('search') }}" class="form-input w-full text-sm" placeholder="Tên hoặc mã đội nhóm"></div>
                <div class="xl:col-span-3"><label for="team-branch" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Chi nhánh</label><select id="team-branch" name="branch_id" class="form-input w-full text-sm"><option value="">Tất cả chi nhánh</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(request('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</select></div>
                <div class="xl:col-span-2"><label for="team-status" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Trạng thái</label><select id="team-status" name="status" class="form-input w-full text-sm"><option value="">Tất cả trạng thái</option><option value="1" @selected(request('status') === '1')>Hoạt động</option><option value="0" @selected(request('status') === '0')>Ngừng hoạt động</option></select></div>
                <div class="flex gap-2 xl:col-span-2"><button type="submit" class="btn-primary flex-1"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button><a href="{{ route('teams.index') }}" class="btn-secondary whitespace-nowrap">Đặt lại</a></div>
            </form>
        </details>
    </section>

    <div class="card">
        <x-table-toolbar :paginator="$teams" />
        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <x-th-sort column="code" label="Mã" />
                            <x-th-sort column="name" label="Tên đội nhóm" data-mcard-title />
                            <x-th-sort column="branch" label="Chi nhánh" />
                            <x-th-sort column="employees_count" label="Số nhân viên" class="text-center" />
                            <x-th-sort column="headcount" label="Định biên" class="text-center" />
                            <th class="table-th text-right">Điểm TB</th>
                            <x-th-sort column="status" label="Trạng thái" class="text-center" />
                            <th class="table-th text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($teams as $t)
                        <tr class="table-tr-hover">
                            <td class="table-td font-mono text-xs">{{ $t->code ?? '—' }}</td>
                            <td class="table-td font-medium"><div class="flex items-center gap-2.5"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-pcrm-50 text-pcrm-600 dark:bg-pcrm-900/40 dark:text-pcrm-300"><i class="bi bi-people-fill" aria-hidden="true"></i></span><span class="font-semibold text-slate-900 dark:text-slate-100">{{ $t->name }}</span></div></td>
                            <td class="table-td">{{ $t->branch->name ?? '—' }}</td>
                            <td class="table-td text-center">{{ $t->employees_count ?? 0 }}</td>
                            <td class="table-td text-center">
                                @if($t->headcount_quota > 0)
                                    <span class="{{ $t->active_employees_count > $t->headcount_quota ? 'badge badge-danger' : 'font-medium' }}">{{ $t->active_employees_count }}/{{ $t->headcount_quota }}</span>
                                @else
                                    <span class="text-slate-400">{{ $t->active_employees_count }}/—</span>
                                @endif
                            </td>
                            <td class="table-td text-right font-semibold">{{ number_format($t->average_score ?? 0, 1) }}</td>
                            <td class="table-td text-center">
                                @if($t->is_active)
                                    <span class="badge badge-success">Hoạt động</span>
                                @else
                                    <span class="badge badge-neutral">Ngừng</span>
                                @endif
                            </td>
                            <td class="table-td text-center">
                                <div class="flex items-center justify-center gap-1">
                                    @can('edit-teams')
                                    <button onclick='openEditTeamModal({{ json_encode(["id"=>$t->id,"code"=>$t->code,"name"=>$t->name,"branch_id"=>$t->branch_id,"parent_id"=>$t->parent_id,"sort_order"=>$t->sort_order,"description"=>$t->description,"is_office"=>(bool)$t->is_office,"is_active"=>$t->is_active]) }})'
                                            class="btn-ghost btn-sm text-amber-600 dark:text-amber-400" title="Sửa">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endcan
                                    @can('delete-teams')
                                    <button onclick="openDeleteTeamModal({{ $t->id }}, '{{ addslashes($t->name) }}')"
                                            class="btn-ghost btn-sm text-red-600 dark:text-red-400" title="Vô hiệu hóa / Xóa">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="8" class="table-td text-center py-8 text-slate-400">
                                <i class="bi bi-diagram-3 text-3xl mb-2 block opacity-40"></i>
                                <p class="font-semibold text-slate-700 dark:text-slate-200">{{ $teamFilterActive ? 'Không tìm thấy đội nhóm phù hợp' : 'Chưa có đội nhóm nào' }}</p><p class="mt-1 text-xs text-slate-500">{{ $teamFilterActive ? 'Thử thay đổi bộ lọc hoặc từ khóa tìm kiếm.' : 'Danh sách sẽ hiển thị khi có đội nhóm mới.' }}</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($teams->hasPages())
        <div class="card-footer">
            {{ $teams->links() }}
        </div>
        @endif
    </div>

    <x-bulk-delete module="teams" />
@endsection

@push('modals')
    @include('teams.partials.create-modal')
    @include('teams.partials.edit-modal')
    @include('teams.partials.delete-modal')
@endpush

@push('scripts')
<script>
function filterTeamParents(selectId, branchId, excludeId) {
    const select = document.getElementById(selectId);
    if (!select) return;
    Array.from(select.options).forEach(function (opt) {
        if (!opt.value) return;
        const hide = String(opt.dataset.branch) !== String(branchId) || (excludeId && String(opt.value) === String(excludeId));
        opt.hidden = hide;
        opt.disabled = hide;
        if (hide && opt.selected) select.value = '';
    });
}
function openEditTeamModal(data) {
    document.getElementById('editTeamId').value      = data.id;
    document.getElementById('editTeamCode').value    = data.code        ?? '';
    document.getElementById('editTeamName').value    = data.name        ?? '';
    document.getElementById('editTeamDesc').value    = data.description ?? '';
    document.getElementById('editTeamBranch').value  = data.branch_id   ?? '';
    filterTeamParents('editTeamParent', data.branch_id, data.id);
    document.getElementById('editTeamParent').value  = data.parent_id   ?? '';
    document.getElementById('editTeamSort').value    = data.sort_order  ?? 0;
    document.getElementById('editTeamOffice').checked = !!data.is_office;
    document.getElementById('editTeamActive').checked = !!data.is_active;
    document.getElementById('editTeamForm').action   = '/teams/' + data.id;
    openModal('editTeamModal');
}
function openDeleteTeamModal(id, name) {
    document.getElementById('deleteTeamName').textContent = name;
    const url = '/teams/' + id;
    document.getElementById('deactivateTeamForm').action = url;
    document.getElementById('deleteTeamForm').action = url;
    openModal('deleteTeamModal');
}

@if($errors->any() && old('_modal'))
document.addEventListener('DOMContentLoaded', function() {
    @if(old('_modal') === 'editTeamModal')
    openEditTeamModal({
        id: '{{ old("_edit_id") }}',
        code: '{{ old("code") }}',
        name: '{{ old("name") }}',
        branch_id: '{{ old("branch_id") }}',
        parent_id: '{{ old("parent_id") }}',
        sort_order: '{{ old("sort_order") }}',
        description: '{{ old("description") }}',
        is_active: {{ old("is_active") ? "true" : "false" }}
    });
    @else
    openModal('{{ old("_modal") }}');
    @endif
});
@endif
</script>
@endpush
