@php
    $dashboardScope = $branchId ? $branches->firstWhere('id', $branchId)?->name : null;
    $heroDay = ucfirst($today->copy()->locale('vi')->isoFormat('dddd'));
    $heroBtn = 'inline-flex min-h-10 items-center justify-center gap-2 rounded-lg px-3 text-sm transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-pcrm-800';
@endphp
<section id="hrd-hero" aria-label="Tổng quan hôm nay" class="dash-hero overflow-hidden rounded-2xl bg-pcrm-800 px-5 py-5 text-white sm:px-7">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm text-white/80"><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $heroDay }}, {{ $today->format('d/m/Y') }} · {{ $dashboardScope ?? ($branches->isNotEmpty() ? 'Tất cả chi nhánh' : 'Phạm vi được phân quyền') }}</p>
            <h2 class="mt-1 break-words text-2xl font-bold tracking-tight text-white">{{ $greeting }}, {{ auth()->user()->name }}</h2>
            <p class="mt-1 text-sm text-white/85">@if($urgentTotal > 0)Có <strong class="font-bold">{{ $urgentTotal }} việc gấp</strong> cần theo dõi.@else Không có việc gấp. @endif</p>
        </div>
        <div class="flex flex-wrap gap-2 sm:justify-end">
            @can('view-hr-inbox')<a href="{{ route('hr-inbox.index') }}" class="{{ $heroBtn }} bg-white font-semibold text-pcrm-800 hover:bg-white/90"><i class="bi bi-inboxes" aria-hidden="true"></i>Việc cần xử lý</a>@endcan
            @can('view-document-compliance')<a href="{{ route('hr-document-matrix.index', array_filter(['branch_id' => $branchId])) }}" class="{{ $heroBtn }} border border-white/50 font-medium text-white hover:bg-white/10"><i class="bi bi-folder2-open" aria-hidden="true"></i>Hồ sơ giấy tờ</a>@endcan
            @can('export-hr-inbox')<a href="{{ route('hr-inbox.export') }}" class="{{ $heroBtn }} border border-white/50 font-medium text-white hover:bg-white/10"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i>Xuất Excel</a>@endcan
        </div>
    </div>
</section>
