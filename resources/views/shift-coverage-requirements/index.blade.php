@extends('layouts.admin')

@section('title', 'Định biên nhân sự theo khung giờ')

@section('page-title', 'Định biên nhân sự theo khung giờ')
@section('breadcrumb', 'Ca làm việc')

@section('page-subtitle')
    Thiết lập số nhân sự tối thiểu và mục tiêu cần có mặt đồng thời theo chi nhánh, bộ phận và khung giờ.
@endsection

@section('page-actions')
    <a href="{{ route('operational-schedule.index') }}" class="btn-secondary">
        <i class="bi bi-calendar2-range" aria-hidden="true"></i>
        <span>Xem Lịch vận hành</span>
    </a>
    @can('manage-shift-coverage')
    <button type="button" onclick="openModal('createRequirementModal')" class="btn-primary">
        <i class="bi bi-plus-lg" aria-hidden="true"></i>
        <span>Thêm quy tắc định biên</span>
    </button>
    @endcan
@endsection

@section('content')
<div class="card">
    <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-700">
        <form method="GET" action="{{ route('shift-coverage-requirements.index') }}"
              class="grid grid-cols-1 sm:grid-cols-3 md:grid-cols-4 gap-3 items-end">
            <div>
                <label for="coverageFilterBranch" class="form-label">Chi nhánh</label>
                <select id="coverageFilterBranch" name="branch_id" onchange="this.form.submit()" class="form-input h-9 text-sm w-full">
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ $selectedBranchId == $b->id ? 'selected' : '' }}>{{ $b->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="coverageFilterTeam" class="form-label">Bộ phận</label>
                <select id="coverageFilterTeam" name="team_id" onchange="this.form.submit()" class="form-input h-9 text-sm w-full">
                    <option value="">-- Tất cả bộ phận --</option>
                    @foreach($teams as $t)
                        <option value="{{ $t->id }}" {{ $selectedTeamId == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <a href="{{ route('shift-coverage-requirements.index') }}" class="btn-secondary h-9 w-full text-sm">
                    <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Đặt lại bộ lọc
                </a>
            </div>
        </form>
    </div>

    <div class="card-body p-0">
        <div class="table-container border-0 rounded-none">
            <table class="table-base">
                <thead>
                    <tr>
                        <x-th-sort column="name" label="Khung vận hành" data-mcard-title />
                        <x-th-sort column="team" label="Bộ phận" />
                        <x-th-sort column="time" label="Khung giờ" />
                        <th class="table-th">Ngày áp dụng</th>
                        <x-th-sort column="minimum" label="Tối thiểu" class="text-center" />
                        <x-th-sort column="target" label="Mục tiêu" class="text-center" />
                        <x-th-sort column="effective" label="Thời hạn hiệu lực" />
                        <x-th-sort column="status" label="Trạng thái" class="text-center" />
                        <th class="table-th text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requirements as $req)
                        <tr class="table-tr-hover">
                            <td class="table-td font-semibold text-slate-800 dark:text-white">
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full {{ $req->is_active ? 'bg-emerald-500' : 'bg-slate-400' }}" aria-hidden="true"></span>
                                    {{ $req->name }}
                                </div>
                                @if($req->shift)
                                    <p class="text-xs font-normal text-slate-500 dark:text-slate-400 mt-0.5 ml-4">
                                        Mẫu: {{ $req->shift->name }}
                                    </p>
                                @endif
                            </td>
                            <td class="table-td">
                                <span class="badge-neutral">{{ $req->team?->name }}</span>
                            </td>
                            <td class="table-td font-mono font-medium tabular-nums">
                                {{ substr($req->start_time, 0, 5) }} – {{ substr($req->end_time, 0, 5) }}
                                @if($req->isOvernight())
                                    <span class="badge-warning ml-1 font-sans">Qua đêm</span>
                                @endif
                            </td>
                            <td class="table-td font-medium text-pcrm-600 dark:text-pcrm-400">
                                {{ $req->daysLabel() }}
                            </td>
                            <td class="table-td text-center">
                                <span class="badge-danger font-bold tabular-nums">{{ $req->minimum_staff }} người</span>
                            </td>
                            <td class="table-td text-center">
                                @if($req->target_staff)
                                    <span class="badge-info font-bold tabular-nums">{{ $req->target_staff }} người</span>
                                @else
                                    <span class="text-slate-400 text-xs">—</span>
                                @endif
                            </td>
                            <td class="table-td text-xs tabular-nums">
                                <div>Từ: {{ $req->effective_from?->format('d/m/Y') }}</div>
                                <div>Đến: {{ $req->effective_until ? $req->effective_until->format('d/m/Y') : 'Không thời hạn' }}</div>
                            </td>
                            <td class="table-td text-center">
                                @if($req->is_active)
                                    <span class="badge-success"><i class="bi bi-check-circle-fill text-xs" aria-hidden="true"></i> Kích hoạt</span>
                                @else
                                    <span class="badge-neutral">Tạm dừng</span>
                                @endif
                            </td>
                            <td class="table-td text-right">
                                <div class="inline-flex items-center gap-1">
                                    @can('manage-shift-coverage')
                                    <button type="button"
                                        onclick="openEditModal({{ json_encode($req) }})"
                                        class="btn-ghost btn-sm"
                                        aria-label="Chỉnh sửa quy tắc {{ $req->name }}"
                                        title="Chỉnh sửa">
                                        <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                    </button>
                                    <button type="button"
                                        onclick="openDeleteModal({{ $req->id }}, '{{ addslashes($req->name) }}', '{{ route('shift-coverage-requirements.destroy', $req) }}')"
                                        class="btn-ghost btn-sm text-red-600 dark:text-red-400"
                                        aria-label="Xoá quy tắc {{ $req->name }}"
                                        title="Xoá">
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                    </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-0">
                                <x-empty-state icon="bi-shield-slash" title="Chưa có quy tắc định biên nào cho chi nhánh này.">
                                    @can('manage-shift-coverage')
                                    <button type="button" onclick="openModal('createRequirementModal')" class="btn-secondary btn-sm">
                                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm quy tắc định biên đầu tiên
                                    </button>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($requirements->hasPages())
        <div class="card-footer">
            {{ $requirements->links() }}
        </div>
    @endif
</div>

{{-- Modals --}}
@include('shift-coverage-requirements.partials.create-modal')
@include('shift-coverage-requirements.partials.edit-modal')
@include('shift-coverage-requirements.partials.delete-modal')

@push('scripts')
<script>
function selectDaysPreset(prefix, daysArray) {
    const selector = prefix === 'create' ? '.create-day-checkbox' : '.edit-day-checkbox';
    document.querySelectorAll(selector).forEach(cb => {
        cb.checked = daysArray.includes(parseInt(cb.value));
    });
}

function openEditModal(req) {
    document.getElementById('editRequirementId').value = req.id;
    document.getElementById('editRequirementForm').action = '/shift-coverage-requirements/' + req.id;
    document.getElementById('editBranchId').value = req.branch_id;
    document.getElementById('editTeamId').value = req.team_id;
    document.getElementById('editName').value = req.name;
    document.getElementById('editStartTime').value = req.start_time ? req.start_time.substring(0, 5) : '';
    document.getElementById('editEndTime').value = req.end_time ? req.end_time.substring(0, 5) : '';
    document.getElementById('editMinStaff').value = req.minimum_staff;
    document.getElementById('editTargetStaff').value = req.target_staff || '';
    document.getElementById('editEffectiveFrom').value = req.effective_from ? req.effective_from.substring(0, 10) : '';
    document.getElementById('editEffectiveUntil').value = req.effective_until ? req.effective_until.substring(0, 10) : '';
    document.getElementById('editShiftId').value = req.shift_id || '';
    document.getElementById('editIsActive').checked = !!req.is_active;

    // Reset and check days
    const activeDays = Array.isArray(req.days_of_week) ? req.days_of_week.map(d => parseInt(d)) : [];
    for (let i = 1; i <= 7; i++) {
        const cb = document.getElementById('edit_day_' + i);
        if (cb) cb.checked = activeDays.includes(i);
    }

    openModal('editRequirementModal');
}

function openDeleteModal(id, name, actionUrl) {
    document.getElementById('deleteRequirementName').textContent = name;
    document.getElementById('deleteRequirementForm').action = actionUrl;
    openModal('deleteRequirementModal');
}

// Tự động mở lại modal nếu có validation error
@if($errors->any())
document.addEventListener('DOMContentLoaded', function() {
    const modalId = '{{ old("_modal", "createRequirementModal") }}';
    openModal(modalId);
});
@endif
</script>
@endpush
@endsection
