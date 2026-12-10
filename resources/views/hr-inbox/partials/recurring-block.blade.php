<section class="card mb-4" aria-label="Việc định kỳ">
    <div class="px-5 py-4 flex items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-700">
        <div><h2 class="text-base font-semibold text-slate-900 dark:text-white"><i class="bi bi-arrow-repeat text-pcrm-600 dark:text-pcrm-300" aria-hidden="true"></i> Việc định kỳ</h2><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Theo dõi các công việc lặp lại sắp đến hạn</p></div>
        @can('manage-hr-recurring-tasks')
        <button type="button" class="btn-secondary btn-sm" onclick="document.getElementById('recurringManage').classList.toggle('hidden')"><i class="bi bi-gear" aria-hidden="true"></i> Thiết lập</button>
        @endcan
    </div>
    <div class="divide-y divide-slate-100 dark:divide-slate-800">
        @forelse($recurring as $t)
            @php
                $left = $t->daysLeft(\Carbon\CarbonImmutable::today());
                $isOverdue = $left !== null && $left < 0;
                $soon = $left !== null && $left >= 0 && $left <= 3;
            @endphp
            <div class="px-5 py-3 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0"><p class="text-sm font-medium">{{ $t->title }}</p><p class="text-xs text-slate-500">{{ $t->basis }}{{ $t->branchName ? ' · '.$t->branchName : '' }}</p></div>
                <div class="flex items-center gap-2">
                    <span class="text-xs tabular-nums text-slate-600 dark:text-slate-300">{{ $t->dueDate?->format('d/m/Y') }}</span>
                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $isOverdue ? 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' : ($soon ? 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300') }}">
                        @if($isOverdue)Quá {{ abs($left) }} ngày @elseif($left === 0)Hôm nay @else Còn {{ $left }} ngày @endif
                    </span>
                    @if($t->actionUrl)<a href="{{ $t->actionUrl }}" class="btn-secondary btn-sm">{{ $t->actionLabel }}</a>@endif
                    @can('resolve-hr-inbox')<button type="button" class="btn-primary btn-sm" data-task-key="{{ $t->key }}" data-task-title="{{ $t->title }}" onclick="openResolveModal(this)">✓ Xong</button>@endcan
                </div>
            </div>
        @empty
            <p class="px-4 py-3 text-sm text-slate-500">Chưa có việc định kỳ nào.</p>
        @endforelse
    </div>
    @can('manage-hr-recurring-tasks')
    <div id="recurringManage" class="hidden border-t border-slate-200 dark:border-slate-700 px-4 py-3">
        <div class="flex items-center justify-between mb-2"><p class="text-sm font-semibold">Danh sách việc định kỳ</p><button type="button" onclick="openModal('createRecurringModal')" class="btn-primary btn-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm việc</button></div>
        <div class="overflow-x-auto"><table class="table-base min-w-full">
            <thead><tr><th class="table-th" scope="col">Tên</th><th class="table-th" scope="col">Ngày</th><th class="table-th" scope="col">Nhắc trước</th><th class="table-th" scope="col">Chi nhánh</th><th class="table-th" scope="col">Trạng thái</th><th class="table-th" scope="col"><span class="sr-only">Thao tác</span></th></tr></thead>
            <tbody>
            @forelse($recurringTasks as $rt)
                <tr>
                    <td class="table-td">{{ $rt->name }}</td><td class="table-td">{{ $rt->day_of_month }}</td><td class="table-td">{{ $rt->remind_before_days }} ngày</td>
                    <td class="table-td">{{ $rt->branch?->name ?? 'Tất cả' }}</td><td class="table-td">{{ $rt->is_active ? 'Đang bật' : 'Tắt' }}</td>
                    <td class="table-td whitespace-nowrap">
                        <button type="button" class="btn-ghost btn-sm" data-recurring="{{ json_encode(['id' => $rt->id, 'name' => $rt->name, 'day_of_month' => $rt->day_of_month, 'remind_before_days' => $rt->remind_before_days, 'shift_weekend' => $rt->shift_weekend, 'is_active' => $rt->is_active, 'sort_order' => $rt->sort_order, 'owner_user_id' => $rt->owner_user_id, 'target_route' => $rt->target_route, 'branch_id' => $rt->branch_id], JSON_UNESCAPED_UNICODE) }}" data-action="{{ route('hr-recurring-tasks.update', $rt) }}" onclick="openEditRecurringModal(this)">Sửa</button>
                        <button type="button" class="btn-danger btn-sm" onclick="openDeleteRecurringModal('{{ route('hr-recurring-tasks.destroy', $rt) }}', this.dataset.name)" data-name="{{ $rt->name }}">Xoá</button>
                    </td>
                </tr>
            @empty
                <tr><td class="table-td text-slate-500" colspan="6">Chưa có việc định kỳ nào.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    @endcan
</section>
