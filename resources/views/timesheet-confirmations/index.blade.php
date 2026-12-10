@extends('layouts.admin')

@section('title', 'Xác nhận công (HR)')
@section('page-title', 'Xác nhận công (HR)')
@section('breadcrumb', 'Ca làm việc & Chấm công')

@section('page-subtitle')
    Theo dõi trạng thái xác nhận bảng công của nhân viên theo từng tháng
@endsection

@section('content')
    <section class="mb-5 grid gap-3 sm:grid-cols-3" aria-label="Tổng quan xác nhận công">
        <div class="rounded-2xl bg-pcrm-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Nhân viên trong danh sách</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-people" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($employees->total()) }}</p><p class="mt-1 text-xs text-white/85">Theo bộ lọc hiện tại</p></div>
        <div class="rounded-2xl bg-emerald-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Đã xác nhận</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-check-circle" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($confirmedCount) }}</p><p class="mt-1 text-xs text-white/85">Bảng công đã được xác nhận</p></div>
        <div class="rounded-2xl bg-amber-800 p-5 text-white"><div class="flex items-center justify-between gap-3"><p class="text-sm font-semibold">Chưa xác nhận</p><span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-clock-history" aria-hidden="true"></i></span></div><p class="mt-2 text-3xl font-bold tabular-nums">{{ number_format($employees->total() - $confirmedCount) }}</p><p class="mt-1 text-xs text-white/85">Bảng công đang chờ xác nhận</p></div>
    </section>
    <div class="card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 sm:px-6"><div><h2 class="text-base font-bold text-slate-900 dark:text-white">Danh sách xác nhận công</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Xem trạng thái và chi tiết bảng công của từng nhân viên.</p></div><button type="button" onclick="toggleFilterDrawer(true)" class="inline-flex items-center gap-2 rounded-lg bg-pcrm-50 px-3 py-2 text-xs font-semibold text-pcrm-700 hover:bg-pcrm-100 dark:bg-slate-800 dark:text-pcrm-200"><i class="bi bi-calendar3" aria-hidden="true"></i> Tháng {{ sprintf('%02d/%04d', $month, $year) }} <i class="bi bi-chevron-down" aria-hidden="true"></i></button></div>
        <x-table-toolbar :paginator="$employees">
            <button type="button" onclick="toggleFilterDrawer(true)" class="btn-secondary h-9 px-3 gap-1.5 text-xs font-black relative">
                <i class="bi bi-funnel"></i>
                <span>Bộ lọc</span>
                @if(request()->anyFilled(['employee_id', 'branch_id', 'team_id', 'month', 'year']))
                    <span class="absolute -top-1 -right-1 w-2.5 h-2.5 bg-pcrm-600 rounded-full animate-pulse"></span>
                @endif
            </button>
        </x-table-toolbar>

        <div class="card-body p-0">
            <div class="table-container border-0 rounded-none">
                <table class="table-base">
                    <thead>
                        <tr>
                            <x-th-sort column="name" label="Nhân viên" />
                            <x-th-sort column="branch" label="Chi nhánh" />
                            <x-th-sort column="team" label="Đội nhóm" />
                            <x-th-sort column="status" label="Trạng thái" class="text-center" />
                            <th class="table-th text-center">Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($employees as $employee)
                            @php $confirmation = $employee->timesheetConfirmations->first(); @endphp
                            <tr class="table-tr-hover">
                                <td class="table-td">
                                    <div class="flex items-center gap-2.5">
                                        <x-employee-avatar :employee="$employee" size="w-8 h-8" />
                                        <div class="min-w-0">
                                            <span class="font-semibold text-slate-800 dark:text-slate-100">{{ $employee->name }}</span>
                                            <span class="block text-xs text-slate-400">{{ $employee->code }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td class="table-td">{{ $employee->branch->name ?? '—' }}</td>
                                <td class="table-td">{{ $employee->team->name ?? '—' }}</td>
                                <td class="table-td text-center">
                                    @if($confirmation && $confirmation->isConfirmed())
                                        <span class="badge {{ $confirmation->statusBadgeClass() }}">{{ $confirmation->statusLabel() }}</span>
                                    @else
                                        <span class="badge badge-warning">Chưa xác nhận</span>
                                    @endif
                                </td>
                                <td class="table-td text-center">
                                    <a href="{{ route('timesheet-confirmations.show', [$employee, 'month' => $month, 'year' => $year]) }}"
                                        class="btn-secondary btn-sm">
                                        <i class="bi bi-eye" aria-hidden="true"></i> Xem chi tiết
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="table-td text-center py-12 text-slate-400"><i class="bi bi-person-search mb-2 block text-3xl" aria-hidden="true"></i><p class="font-semibold text-slate-600 dark:text-slate-300">Không có nhân viên phù hợp</p><p class="mt-1 text-xs">Hãy thử điều chỉnh bộ lọc để xem kết quả.</p></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if($employees->hasPages())
        <div class="px-4 py-3 border-t border-slate-100 dark:border-slate-700">
            {{ $employees->links() }}
        </div>
        @endif
    </div>
@endsection

@push('modals')
    <!-- Overlay for filter drawer -->
    <div id="filterDrawerOverlay" class="fixed inset-0 bg-black/40 z-40 hidden opacity-0 transition-opacity duration-300 pointer-events-none" onclick="toggleFilterDrawer(false)"></div>

    <!-- Right-Side Filter Drawer -->
    <aside id="filterDrawer" class="fixed inset-y-0 right-0 z-50 w-full max-w-xs sm:max-w-sm bg-white dark:bg-slate-900 border-l border-slate-200 dark:border-slate-800 shadow-2xl transform translate-x-full transition-transform duration-300 ease-in-out flex flex-col">
        <div class="px-5 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between flex-shrink-0">
            <h3 class="text-sm font-black text-slate-855 dark:text-slate-100 uppercase tracking-wide flex items-center gap-1.5">
                <i class="bi bi-funnel text-pcrm-600"></i> Bộ lọc tìm kiếm
            </h3>
            <button aria-label="Đóng bộ lọc" type="button" onclick="toggleFilterDrawer(false)" class="w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-750 transition-colors">
                <i class="bi bi-x-lg text-sm"></i>
            </button>
        </div>
        <form action="{{ route('timesheet-confirmations.index') }}" method="GET" class="flex-1 flex flex-col overflow-y-auto">
            <div class="p-5 space-y-4 flex-1">
                <div>
                    <x-employee-combobox name="employee_id" :employees="$allEmployees" :selected="request('employee_id')"
                        label="Nhân viên" placeholder="Tìm theo tên, mã NV..." :compact="true" />
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Chi nhánh</label>
                    <select name="branch_id" class="form-input text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}" @selected(request('branch_id') == $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Đội nhóm</label>
                    <select name="team_id" class="form-input text-sm w-full">
                        <option value="">Tất cả</option>
                        @foreach($teams as $t)
                            <option value="{{ $t->id }}" @selected(request('team_id') == $t->id)>{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-450 dark:text-slate-500 uppercase tracking-wider mb-2">Tháng</label>
                    <select name="month_year" class="form-input text-sm w-full"
                        onchange="const [m,y]=this.value.split('-'); document.getElementById('monthField').value=m; document.getElementById('yearField').value=y;">
                        @foreach($monthOptions as $opt)
                            <option value="{{ $opt['month'] }}-{{ $opt['year'] }}" @selected($opt['month'] == $month && $opt['year'] == $year)>{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" id="monthField" name="month" value="{{ $month }}">
                    <input type="hidden" id="yearField" name="year" value="{{ $year }}">
                </div>
            </div>
            <div class="p-5 border-t border-slate-100 dark:border-slate-800/80 flex items-center gap-3 bg-slate-50/50 dark:bg-slate-950/20 flex-shrink-0">
                <button type="button" onclick="resetFilters()" class="btn-secondary flex-1 py-2.5 px-3 text-xs font-bold">Đặt lại</button>
                <button type="submit" class="btn-primary flex-1 py-2.5 px-3 text-xs font-bold">Áp dụng</button>
            </div>
        </form>
    </aside>
@endpush

@push('scripts')
<script>
function toggleFilterDrawer(open) {
    const drawer = document.getElementById('filterDrawer');
    const overlay = document.getElementById('filterDrawerOverlay');
    if (open) {
        overlay.classList.remove('hidden');
        overlay.offsetHeight; // trigger reflow
        overlay.classList.add('opacity-100', 'pointer-events-auto');
        drawer.classList.remove('translate-x-full');
    } else {
        overlay.classList.remove('opacity-100', 'pointer-events-auto');
        drawer.classList.add('translate-x-full');
        setTimeout(() => {
            if (drawer.classList.contains('translate-x-full')) {
                overlay.classList.add('hidden');
            }
        }, 300);
    }
}

function resetFilters() {
    const drawer = document.getElementById('filterDrawer');
    const inputs = drawer.querySelectorAll('input, select');
    inputs.forEach(input => {
        if (input.type === 'text' || input.type === 'date' || input.type === 'hidden') {
            input.value = '';
        } else if (input.tagName === 'SELECT') {
            input.selectedIndex = 0;
        }
    });
    toggleFilterDrawer(false);
    window.location.href = "{{ route('timesheet-confirmations.index') }}";
}
</script>
@endpush
