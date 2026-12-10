@php
    $badge = ['urgent' => 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300', 'action' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300', 'watch' => 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300'][$task->severity];
    $edge = ['urgent' => 'border-l-red-600! dark:border-l-red-400!', 'action' => 'border-l-amber-600!', 'watch' => 'border-l-blue-600!'][$task->severity];
    $left = $task->daysLeft(\Carbon\CarbonImmutable::today());
    $dueText = $task->dueDate ? ($left < 0 ? 'Quá '.abs($left).' ngày' : ($left === 0 ? 'Hôm nay' : 'Còn '.$left.' ngày')) : null;
    $employee = $task->employeeId ? $taskEmployees->get($task->employeeId) : null;
    $canViewProfile = $employee && (auth()->user()->can('view-employees') || auth()->user()->can('view-hr-profiles'));
    $typeLabel = isset($providers[$task->type]) ? $providers[$task->type]->label() : $task->severityLabel();
@endphp
<article class="card border-l-4 {{ $edge }} px-4 py-3 sm:px-4 {{ $resolution ? 'opacity-80' : '' }}">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0 flex-1">
            <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex min-w-0 items-center gap-2">
                    @if($task->employeeName)
                        <x-employee-avatar :employee="$employee" :name="$task->employeeName" size="w-8 h-8" text="text-sm" fallback="bg-teal-100 dark:bg-teal-900 text-teal-800 dark:text-teal-200" />
                        <div class="min-w-0"><p class="break-words text-sm font-semibold text-slate-900 dark:text-white">{{ $task->employeeName }}</p><p class="text-xs text-slate-500 dark:text-slate-400">{{ $task->teamName ?: ($task->employeeCode ?: 'Nhân viên') }}</p></div>
                    @else
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><i class="bi {{ $task->severity === 'urgent' ? 'bi-exclamation-triangle' : 'bi-building' }} text-lg" aria-hidden="true"></i></span>
                        <div><p class="text-sm font-semibold text-slate-900 dark:text-white">{{ $task->teamName ?: 'Cả đơn vị' }}</p><p class="text-xs text-slate-500 dark:text-slate-400">{{ $task->branchName ?: 'Toàn công ty' }}</p></div>
                    @endif
                </div>
                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-semibold {{ $badge }}"><i class="bi {{ $task->severity === 'urgent' ? 'bi-exclamation-triangle' : 'bi-info-circle' }}" aria-hidden="true"></i>{{ $typeLabel }}</span>
                @if($task->branchName)<span class="rounded-md bg-teal-50 px-2 py-1 text-xs font-medium text-teal-800 dark:bg-teal-950/40 dark:text-teal-300">{{ $task->branchName }}</span>@endif
            </div>
            <h3 class="break-words text-sm font-bold leading-snug text-slate-900 dark:text-white">{{ $task->title }}</h3>
            @if($task->description)<p class="mt-1 break-words text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ $task->description }}</p>@endif
        </div>
        @if($dueText)
            <div class="flex shrink-0 items-center gap-2">
                <div class="overflow-hidden rounded-lg border border-slate-200 text-center dark:border-slate-700"><p class="bg-slate-700 px-2 py-0.5 text-[10px] font-semibold leading-tight text-white">Th{{ $task->dueDate->format('m/y') }}</p><p class="px-2 text-base font-bold tabular-nums text-slate-900 dark:text-white">{{ $task->dueDate->format('d') }}</p></div>
                <p class="text-xs font-semibold {{ $left < 0 ? 'text-red-700 dark:text-red-300' : 'text-amber-700 dark:text-amber-300' }}">{{ $dueText }}</p>
            </div>
        @endif
    </div>
    <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div class="min-w-0 flex-1">
            @if($task->basis)<p class="break-words text-xs text-slate-500 dark:text-slate-400"><span class="font-semibold text-slate-700 dark:text-slate-200">Căn cứ:</span> {{ $task->basis }}</p>@endif
            @if($resolution)<p class="mt-1 text-xs font-medium text-emerald-700 dark:text-emerald-300"><i class="bi bi-check2-circle" aria-hidden="true"></i> Đã xử lý {{ $resolution->resolved_at->format('d/m/Y H:i') }}{{ $resolution->resolver ? ' bởi '.$resolution->resolver->name : '' }}{{ $resolution->note ? ' — '.$resolution->note : '' }}</p>@endif
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
        @if($task->actionUrl)<a href="{{ $task->actionUrl }}" class="btn-primary btn-sm">{{ $task->actionLabel ?? 'Mở' }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endif
        @if($canViewProfile)<a href="{{ route('employees.show', $employee) }}" class="btn-secondary btn-sm">Mở hồ sơ</a>@endif
        @can('resolve-hr-inbox')
            @if($resolution)
                <form method="POST" action="{{ route('hr-inbox.unresolve', $resolution) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary btn-sm">Hoàn tác</button></form>
            @else
                <button type="button" class="btn-secondary btn-sm" data-task-key="{{ $task->key }}" data-task-title="{{ $task->title }}" onclick="openResolveModal(this)"><i class="bi bi-check2" aria-hidden="true"></i> Đã xử lý</button>
            @endif
        @endcan
        </div>
    </div>
</article>
