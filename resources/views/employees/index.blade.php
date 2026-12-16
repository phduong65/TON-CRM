@extends('layouts.admin')

@section('title', 'Hồ sơ Nhân Sự')
@section('page-title', 'Hồ sơ Nhân Sự')
@section('page-subtitle', 'Danh sách nhân viên theo chi nhánh, đội nhóm và trạng thái')
@section('breadcrumb', 'Quản lý nhân sự')

@section('page-actions')
    @can('create-employees')
    <button onclick="openModal('createEmployeeModal')" class="btn-primary h-9 text-xs font-bold gap-1.5">
        <i class="bi bi-person-plus"></i>
        <span>Thêm hồ sơ</span>
    </button>
    @endcan
@endsection

@section('content')
    <div class="mb-5">
        <div class="mb-3 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Tổng quan nhân sự</h2>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Số liệu theo bộ lọc hiện tại</p>
            </div>
        </div>
        @php
            $total = (int) $summary->total;
            $active = (int) $summary->active;
            $inactive = (int) $summary->inactive;
        @endphp
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                ['Tổng hồ sơ', $total, 'bi-people', 'bg-blue-700', number_format($active).' đang làm · '.number_format($inactive).' đã nghỉ'],
                ['Đang làm', $active, 'bi-person-check', 'bg-emerald-800', number_format((int) $summary->full_time).' toàn thời gian · '.number_format((int) $summary->part_time).' bán thời gian · '.number_format((int) $summary->probation).' thử việc'],
                ['Đã nghỉ', $inactive, 'bi-person-dash', 'bg-slate-700', ($total ? number_format($inactive / $total * 100, 1) : '0').'%' .' tổng hồ sơ'],
                ['Đội nhóm', $summary->teams, 'bi-diagram-3', 'bg-violet-800', number_format((int) $summary->branches).' chi nhánh có nhân viên'],
            ] as [$label, $value, $icon, $background, $detail])
                <div class="{{ $background }} rounded-xl p-4 text-white shadow-sm">
                    <div class="flex items-center gap-2 text-xs font-semibold text-white"><span class="flex h-7 w-7 items-center justify-center rounded-lg bg-white/15"><i class="bi {{ $icon }} text-sm" aria-hidden="true"></i></span>{{ $label }}</div>
                    <div class="mt-2 text-2xl font-bold leading-none">{{ number_format((int) $value) }}</div>
                    <p class="mt-2 text-xs leading-relaxed text-white/80">{{ $detail }}</p>
                </div>
            @endforeach
        </div>
    </div>

    <section class="card mb-5" aria-labelledby="employee-filter-heading">
        <details open class="group p-4 sm:p-5">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-3 [&::-webkit-details-marker]:hidden">
                <span class="flex items-center gap-2">
                    <i class="bi bi-funnel text-pcrm-600 dark:text-pcrm-400" aria-hidden="true"></i>
                    <span id="employee-filter-heading" class="text-sm font-bold text-slate-900 dark:text-slate-100">Bộ lọc nhân sự</span>
                    @if(request()->anyFilled(['search', 'branch_id', 'team_id', 'status']))
                        <span class="badge badge-info">Đang lọc</span>
                    @endif
                </span>
                <span class="flex items-center gap-1.5 text-xs font-semibold text-slate-500 dark:text-slate-400">
                    <span class="group-open:hidden">Mở rộng</span>
                    <span class="hidden group-open:inline">Thu gọn</span>
                    <i class="bi bi-chevron-down group-open:rotate-180" aria-hidden="true"></i>
                </span>
            </summary>
            <form action="{{ route('employees.index') }}" method="GET" class="mt-4 grid grid-cols-1 items-end gap-3 sm:grid-cols-2 xl:grid-cols-12">
                <div class="xl:col-span-4">
                    <label for="employee-search" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Tìm kiếm</label>
                    <input id="employee-search" type="search" name="search" value="{{ request('search') }}" class="form-input w-full text-sm" placeholder="Tên, mã nhân viên hoặc email">
                </div>
                <div class="xl:col-span-2">
                    <label for="employee-branch" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Chi nhánh</label>
                    <select id="employee-branch" name="branch_id" class="form-input w-full text-sm">
                        <option value="">Tất cả chi nhánh</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}" @selected(request('branch_id') == $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="xl:col-span-2">
                    <label for="employee-team" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Đội nhóm</label>
                    <select id="employee-team" name="team_id" class="form-input w-full text-sm">
                        <option value="">Tất cả đội nhóm</option>
                        @foreach($teams as $team)
                            <option value="{{ $team->id }}" @selected(request('team_id') == $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="xl:col-span-2">
                    <label for="employee-status" class="mb-1.5 block text-xs font-semibold text-slate-600 dark:text-slate-300">Trạng thái</label>
                    <select id="employee-status" name="status" class="form-input w-full text-sm">
                        <option value="">Tất cả trạng thái</option>
                        <option value="1" @selected(request('status', '1') === '1')>Đang làm</option>
                        <option value="0" @selected(request('status') === '0')>Đã nghỉ</option>
                    </select>
                </div>
                <div class="flex gap-2 xl:col-span-2">
                    <button type="submit" class="btn-primary flex-1 whitespace-nowrap"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button>
                    <a href="{{ route('employees.index') }}" class="btn-secondary whitespace-nowrap">Đặt lại</a>
                </div>
            </form>
        </details>
    </section>

    <div class="card">
        <x-table-toolbar :paginator="$employees" />

        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base employees-table">
                    <thead>
                        <tr>
                            <x-th-sort column="code" label="Mã NV" />
                            <x-th-sort column="name" label="Họ và tên" data-mcard-title />
                            <x-th-sort column="email" label="Email" class="employee-email-col" />
                            <x-th-sort column="branch" label="Chi nhánh" />
                            <x-th-sort column="team" label="Đội nhóm" />
                            <x-th-sort column="position" label="Chức vụ" />
                            <x-th-sort column="status" label="Trạng thái" class="text-center" />
                            <x-th-sort column="score" label="Điểm" class="text-right" />
                            <th class="table-th text-center">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($employees as $emp)
                        <tr class="table-tr-hover">
                            <td class="table-td font-mono text-xs">{{ $emp->code ?? '—' }}</td>
                            <td class="table-td font-medium min-w-44">
                                <div class="flex items-center gap-2.5">
                                    <x-employee-avatar :employee="$emp" size="w-8 h-8" />
                                    <a href="{{ route('employees.show', $emp) }}" data-employee-drawer class="text-pcrm-600 dark:text-pcrm-400 hover:underline">
                                        {{ $emp->name }}
                                    </a>
                                    @php $missingFields = collect($requiredFields)->filter(fn($field) => blank($emp->hrProfile?->$field)); @endphp
                                    @if($missingFields->isNotEmpty())<span class="badge badge-warning whitespace-nowrap" title="Hồ sơ còn thiếu thông tin cơ bản">Thiếu {{ $missingFields->count() }} mục</span>@endif
                                </div>
                            </td>
                            <td class="table-td text-slate-500 employee-email-col">{{ $emp->email ?? '—' }}</td>
                            <td class="table-td">{{ $emp->branch->name ?? '—' }}</td>
                            <td class="table-td">{{ $emp->team->name ?? '—' }}</td>
                            <td class="table-td">{{ $emp->position?->name ?? '—' }}</td>
                            <td class="table-td text-center">
                                @if($emp->is_active)
                                    <span class="badge badge-success">Đang làm</span>
                                @else
                                    <span class="badge badge-neutral">Đã nghỉ</span>
                                @endif
                            </td>
                            <td class="table-td text-right font-semibold">{{ number_format($emp->total_score) }}</td>
                            <td class="table-td text-center">
                                <div class="flex items-center justify-center gap-1">
                                    <a href="{{ route('employees.show', $emp) }}" class="btn-ghost btn-sm" title="Xem chi tiết">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                    <a href="{{ route('employees.penalties', $emp) }}" class="btn-ghost btn-sm" title="Lịch sử xử phạt">
                                        <i class="bi bi-file-earmark-text"></i>
                                    </a>
                                    @canany(['edit-employees', 'edit-hr-profiles'])
                                    <button onclick="openModal('profile-{{ $emp->id }}')"
                                            class="btn-ghost btn-sm text-amber-600 dark:text-amber-400" title="Sửa">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    @endcanany
                                    @can('delete-employees')
                                    <button onclick="openDeleteEmployeeModal({{ $emp->id }}, '{{ addslashes($emp->name) }}')"
                                            class="btn-ghost btn-sm text-red-600 dark:text-red-400" title="Vô hiệu hóa">
                                        <i class="bi bi-slash-circle"></i>
                                    </button>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="9" class="table-td text-center py-8">
                                @if (request()->anyFilled(['search', 'branch_id', 'team_id', 'status']))
                                    <i class="bi bi-search text-3xl mb-2 block text-slate-400" aria-hidden="true"></i>
                                    <p class="font-semibold text-slate-700 dark:text-slate-200">Không tìm thấy nhân viên phù hợp</p>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Thử thay đổi bộ lọc hoặc từ khóa tìm kiếm.</p>
                                @else
                                      <i class="bi bi-people mb-2 block text-4xl text-slate-400" aria-hidden="true"></i>
                                    <p class="font-semibold text-slate-700 dark:text-slate-200">Chưa có nhân viên nào</p>
                                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Danh sách sẽ hiển thị khi nhân viên được thêm vào hệ thống.</p>
                                    @can('create-employees')
                                        <button type="button" onclick="openModal('createEmployeeModal')" class="btn-primary mt-4">
                                            <i class="bi bi-person-plus" aria-hidden="true"></i> Thêm hồ sơ
                                        </button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($employees->hasPages())
        <div class="card-footer">
            {{ $employees->links() }}
        </div>
        @endif
    </div>

    <x-bulk-delete module="employees" />
@endsection

@push('modals')
    @include('employees.partials.create-modal')
    @include('employees.partials.edit-modal')
    @include('employees.partials.delete-modal')

@endpush

@push('scripts')
<script>
function openDeleteEmployeeModal(id, name) {
    document.getElementById('deleteEmployeeName').textContent = name;
    const url = '/employees/' + id;
    document.getElementById('resignEmployeeForm').action = url;
    document.getElementById('deleteEmployeeForm').action = url;
    openModal('deleteEmployeeModal');
}

document.addEventListener('DOMContentLoaded', function () {
    const id = @json($errors->any() ? old('_modal') : (request('edit') ? 'profile-'.(int)request('edit') : null));
    if (id && document.getElementById(id)) openModal(id);
});
</script>
@endpush
