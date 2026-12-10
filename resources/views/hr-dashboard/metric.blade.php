@extends('layouts.admin')

@section('title', $title)
@section('page-title', $title)
@section('breadcrumb', 'Nhân sự')
@section('page-subtitle')
    @if(in_array($metric, ['joined', 'resigned'], true))Tháng {{ $month->format('m/Y') }} · @endif{{ $employees->total() }} nhân viên trong phạm vi đã chọn
@endsection
@section('page-actions')
    <a href="{{ route('hr-dashboard.index', array_filter(['month' => $month->format('Y-m'), 'branch_id' => $branchId])) }}" class="btn-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i> Bảng điều hành</a>
@endsection

@section('content')
<section class="card overflow-hidden" aria-label="{{ $title }}">
    <div class="overflow-x-auto">
        <table class="table-base min-w-full">
            <thead><tr><x-th-sort column="name" label="Nhân viên" scope="col" /><x-th-sort column="branch" label="Chi nhánh" scope="col" /><x-th-sort column="team" label="Bộ phận" scope="col" /><x-th-sort column="date" :label="$metric === 'resigned' ? 'Ngày nghỉ' : 'Ngày vào làm'" scope="col" /><x-th-sort column="status" label="Trạng thái" scope="col" /></tr></thead>
            <tbody>
                @forelse($employees as $employee)
                    <tr>
                        <td class="table-td"><div class="flex items-center gap-3"><x-employee-avatar :employee="$employee" size="w-8 h-8" /><div><a href="{{ route('employees.show', $employee) }}" class="font-semibold text-pcrm-700 hover:underline dark:text-pcrm-300">{{ $employee->name }}</a><p class="text-xs text-slate-500 dark:text-slate-400">{{ $employee->code }}</p></div></div></td>
                        <td class="table-td">{{ $employee->branch?->name ?? '—' }}</td><td class="table-td">{{ $employee->team?->name ?? '—' }}</td>
                        <td class="table-td">{{ ($metric === 'resigned' ? $employee->resigned_on : $employee->joined_at)?->format('d/m/Y') ?? '—' }}</td>
                        <td class="table-td">{{ $employee->is_active ? 'Đang làm' : 'Đã nghỉ' }}@if($employee->is_active && $employee->employment_type === 'probation') · Thử việc @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">Không có nhân viên phù hợp.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-4 py-3">{{ $employees->links() }}</div>
</section>
@endsection
