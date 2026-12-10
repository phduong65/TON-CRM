@php
    $reportUser = auth()->user();
    $reportTile = 'btn-secondary min-h-11 min-w-0 justify-start gap-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-pcrm-500';
    $reportLinks = collect([
        ['icon' => 'bi-people', 'label' => 'Nhân sự', 'url' => route('employees.index'), 'show' => $reportUser->canAny(['view-employees', 'view-hr-profiles'])],
        ['icon' => 'bi-clock-history', 'label' => 'Chấm công', 'url' => route('attendance-logs.index'), 'show' => $reportUser->can('view-attendance')],
        ['icon' => 'bi-cash-stack', 'label' => 'Bảng lương', 'url' => route('payroll.index'), 'show' => $reportUser->can('view-payroll')],
        ['icon' => 'bi-arrow-left-right', 'label' => 'Nhân sự mới', 'url' => route('hr-dashboard.metric', ['metric' => 'joined'] + ($dashboardQuery ?? [])), 'show' => $reportUser->canAny(['view-employees', 'view-hr-profiles'])],
        ['icon' => 'bi-folder2-open', 'label' => 'Hồ sơ giấy tờ', 'url' => route('hr-document-matrix.index', array_filter(['branch_id' => $branchId])), 'show' => $reportUser->can('view-document-compliance')],
        ['icon' => 'bi-calendar2-check', 'label' => 'Nghỉ phép', 'url' => route('leave-requests.index'), 'show' => $reportUser->can('view-leave-requests')],
        ['icon' => 'bi-diagram-3', 'label' => 'Sơ đồ tổ chức', 'url' => route('org-chart.index'), 'show' => $reportUser->can('view-org-chart')],
    ])->where('show', true);
@endphp
@if($reportLinks->isNotEmpty())
    <section class="card min-w-0" id="hrd-reports" aria-labelledby="hrd-reports-title">
        <div class="border-b border-slate-100 px-5 py-4 dark:border-slate-800"><h2 id="hrd-reports-title" class="font-semibold text-slate-900 dark:text-white">Báo cáo chi tiết</h2></div>
        <div class="grid grid-cols-2 gap-3 p-5 sm:grid-cols-3 xl:flex xl:flex-wrap">
            @foreach($reportLinks as $link)
                <a href="{{ $link['url'] }}" class="{{ $reportTile }}"><i class="bi {{ $link['icon'] }} text-pcrm-700 dark:text-pcrm-300" aria-hidden="true"></i><span class="truncate">{{ $link['label'] }}</span></a>
            @endforeach
        </div>
    </section>
@endif
