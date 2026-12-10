{{-- Thẻ team trong sơ đồ cây: nhánh con được vẽ đệ quy bằng <ul>/<li> + đường nối CSS (xem @push('styles') ở index) --}}
@php
    $diff = $node['quota'] > 0 ? $node['quota'] - $node['direct_active'] : 0;
@endphp
<li>
    <div class="orgtree-card overflow-hidden rounded-2xl border {{ $node['is_over'] ? 'border-red-300 dark:border-red-800' : 'border-blue-200 dark:border-slate-700' }} bg-white text-left shadow-sm dark:bg-slate-800">
        <div class="flex items-start justify-between gap-2 bg-pcrm-800 px-4 py-3 text-white">
            <div class="flex min-w-0 items-start gap-2.5">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-white/15 text-white"><i class="bi bi-people" aria-hidden="true"></i></span>
                <div class="min-w-0"><p class="text-base font-bold leading-tight text-white">{{ $node['name'] }}</p>
                <p class="mt-1 text-xs text-white/75">
                    <span class="font-semibold text-white">{{ $node['direct_active'] }}{{ $node['quota'] > 0 ? '/'.$node['quota'] : '' }}</span> nhân sự
                    @unless($node['is_active']) · <span class="badge badge-neutral">Ngừng</span>@endunless
                </p></div>
            </div>
            @if(isset($editableBranches[$node['branch_id']]))
                <button type="button" class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15 text-white hover:bg-white/25 print:hidden" title="Sửa định biên" aria-label="Sửa định biên {{ $node['name'] }}"
                        data-action="{{ route('org-chart.headcount', $node['id']) }}" data-name="{{ $node['name'] }}" data-quota="{{ $node['quota'] }}"
                        onclick="openHeadcountModal(this)"><i class="bi bi-pencil" aria-hidden="true"></i></button>
            @endif
        </div>

        @if($node['quota'] > 0)<div class="h-1 bg-slate-100 dark:bg-slate-700"><div class="h-full {{ $node['is_over'] ? 'bg-rose-500' : 'bg-emerald-500' }}" style="width: {{ min(100, round($node['direct_active'] / $node['quota'] * 100)) }}%"></div></div>@endif
        <div class="px-4 pb-4 pt-2">
        @if($node['is_over'])
            <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> Vượt định biên {{ $node['direct_active'] - $node['quota'] }}</p>
        @elseif($diff > 0)
            <p class="mt-1.5 text-xs font-semibold text-orange-700 dark:text-orange-300">Thiếu {{ $diff }} so với định biên</p>
        @endif

        <ul class="orgtree-members mt-3 space-y-2 border-t border-slate-100 pt-3 dark:border-slate-700">
            @foreach($node['people'] as $p)
                @php($e = $p['employee'])
                <li class="flex items-center gap-3 rounded-lg py-1 {{ $e->is_active ? '' : 'opacity-60' }}">
                    <x-employee-avatar :employee="$e" size="w-10 h-10" text="text-xs" />
                    <div class="min-w-0 flex-1 leading-tight">
                        <p class="truncate text-sm font-semibold text-slate-800 dark:text-slate-100" title="{{ $e->name }}">@canany(['view-employees', 'view-hr-profiles'])<a href="{{ route('employees.show', $e) }}" data-employee-drawer class="rounded hover:text-pcrm-600 hover:underline focus-visible:outline-2 focus-visible:outline-blue-600">{{ $e->name }}</a>@else{{ $e->name }}@endcanany</p>
                        <p class="mt-1 truncate text-xs text-slate-500 dark:text-slate-400">{{ $p['position'] ?: $e->code }}</p>
                    </div>
                    <span class="ms-auto flex flex-wrap justify-end gap-1 shrink-0">
                        @if($p['badge'])<span class="badge badge-info">{{ $p['badge'] }}</span>@endif
                        @if($p['is_new'])<span class="badge badge-success">Mới</span>@endif
                        @if($p['is_probation'])<span class="badge badge-warning">Thử việc</span>@endif
                        @if(! $e->is_active)<span class="badge badge-neutral">Đã nghỉ</span>@endif
                    </span>
                </li>
            @endforeach
            @if($node['vacancies'] > 0)
                <li class="pt-2">
                    @if(auth()->user()->can('create-employees') && $employeeBranches->contains('id', $node['branch_id']))
                        <button type="button" onclick="openOrgEmployeeModal({{ $node['branch_id'] }}, {{ $node['id'] }})" class="flex min-h-12 w-full items-center gap-3 rounded-xl border border-dashed border-blue-300 bg-blue-50 px-3 py-2 text-left text-pcrm-700 transition hover:border-pcrm-600 hover:bg-blue-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-200 dark:hover:bg-blue-900/50" aria-label="Thêm nhân viên mới vào {{ $node['name'] }}">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white text-base shadow-sm dark:bg-slate-800"><i class="bi bi-person-plus" aria-hidden="true"></i></span><span><span class="block text-sm font-semibold">Thêm nhân viên mới</span><span class="block text-xs text-slate-500 dark:text-slate-400">{{ $node['vacancies'] }} vị trí còn trống</span></span>
                        </button>
                    @else
                        <span class="flex min-h-12 w-full items-center gap-3 rounded-xl border border-dashed border-slate-300 px-3 py-2 text-sm text-slate-500 dark:border-slate-600 dark:text-slate-400"><i class="bi bi-person-plus" aria-hidden="true"></i>{{ $node['vacancies'] }} vị trí còn trống</span>
                    @endif
                </li>
            @endif
        </ul>
        </div>
    </div>

    @if($node['children'])
        <ul>
            @foreach($node['children'] as $child)
                @include('org-chart.partials.tree-card', ['node' => $child])
            @endforeach
        </ul>
    @endif
</li>
