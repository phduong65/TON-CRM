{{-- $unverified contains effective parameters awaiting verification. --}}
@php
    $unverifiedCount = count($unverified ?? []);
    $parameterDefinitions = config('payroll.parameters', []);
    $parameterGroups = config('payroll.groups', []);
    $groupedUnverified = collect($unverified ?? [])->groupBy(fn ($item, $key) => $parameterDefinitions[$key]['group'] ?? 'other', preserveKeys: true);
    $tabsId = 'payroll-parameters-'.\Illuminate\Support\Str::uuid();
@endphp
@if($unverifiedCount > 0)
<section class="mb-4 overflow-hidden rounded-2xl border border-amber-200 bg-white dark:border-amber-800 dark:bg-slate-800" data-payroll-unverified-banner aria-label="Tham số chờ xác nhận">
    <div class="flex flex-wrap items-start gap-3 bg-amber-50 px-4 py-4 dark:bg-amber-950/40 sm:px-5">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-100"><i class="bi bi-shield-exclamation text-lg" aria-hidden="true"></i></span>
        <div class="min-w-0 flex-1">
            <h2 class="text-sm font-bold text-amber-950 dark:text-amber-100">{{ $unverifiedCount }} tham số có hiệu lực chưa được kế toán/pháp chế xác nhận</h2>
            <p class="mt-1 text-xs leading-relaxed text-amber-800 dark:text-amber-200">Các tham số này cần được kiểm tra trước khi sử dụng kết quả tính lương.</p>
        </div>
        @can('view-payroll-settings')
        <a href="{{ route('payroll-settings.index', ['tab' => 'parameters']) }}" class="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-slate-800 dark:text-amber-100"><i class="bi bi-gear" aria-hidden="true"></i> Cài đặt tham số</a>
        @endcan
    </div>
    <details class="group px-4 sm:px-5">
        <summary class="flex cursor-pointer list-none items-center gap-2 py-3 text-xs font-semibold text-amber-900 dark:text-amber-200"><i class="bi bi-chevron-right transition-transform group-open:rotate-90" aria-hidden="true"></i> Xem danh sách {{ $unverifiedCount }} tham số</summary>
        <div id="{{ $tabsId }}" class="border-t border-amber-100 pb-4 pt-3 dark:border-amber-900">
            <div role="tablist" aria-label="Nhóm tham số" class="flex flex-wrap gap-2">
                @foreach($groupedUnverified as $group => $items)
                <button type="button" role="tab" id="{{ $tabsId }}-tab-{{ $loop->index }}" aria-controls="{{ $tabsId }}-panel-{{ $loop->index }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" class="rounded-lg border px-3 py-2 text-left text-xs font-semibold {{ $loop->first ? 'border-pcrm-800 bg-pcrm-800 text-white' : 'border-slate-200 bg-white text-slate-700 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200' }}">{{ $parameterGroups[$group] ?? 'Tham số khác' }} <span class="ml-1 opacity-75">{{ $items->count() }}</span></button>
                @endforeach
            </div>
            @foreach($groupedUnverified as $group => $items)
            <div role="tabpanel" id="{{ $tabsId }}-panel-{{ $loop->index }}" aria-labelledby="{{ $tabsId }}-tab-{{ $loop->index }}" @if(!$loop->first) hidden @endif class="mt-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700">
                <ul class="divide-y divide-slate-100 dark:divide-slate-700">
                    @foreach($items as $key => $item)
                    <li class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 bg-white px-4 py-3 text-sm dark:bg-slate-800"><span class="font-medium text-slate-800 dark:text-slate-100">{{ $parameterDefinitions[$key]['label'] ?? $key }}</span><span class="text-xs text-slate-500 dark:text-slate-400">Hiệu lực từ {{ \Carbon\Carbon::parse($item->effectiveFrom)->format('d/m/Y') }}</span></li>
                    @endforeach
                </ul>
            </div>
            @endforeach
        </div>
    </details>
</section>
<script>
    (() => {
        const root = document.getElementById(@json($tabsId));
        const tabs = Array.from(root.querySelectorAll('[role="tab"]'));
        const select = (tab) => {
            tabs.forEach((item) => {
                const active = item === tab;
                item.setAttribute('aria-selected', String(active));
                item.tabIndex = active ? 0 : -1;
                document.getElementById(item.getAttribute('aria-controls')).hidden = !active;
                item.classList.toggle('border-pcrm-800', active);
                item.classList.toggle('bg-pcrm-800', active);
                item.classList.toggle('text-white', active);
                ['border-slate-200', 'bg-white', 'text-slate-700', 'dark:border-slate-600', 'dark:bg-slate-800', 'dark:text-slate-200'].forEach((name) => item.classList.toggle(name, !active));
            });
        };
        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => select(tab));
            tab.addEventListener('keydown', (event) => {
                if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
                event.preventDefault();
                const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                select(tabs[next]);
                tabs[next].focus();
            });
        });
    })();
</script>
@endif
