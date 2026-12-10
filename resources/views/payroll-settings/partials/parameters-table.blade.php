@php
    $dateLabel = \Carbon\Carbon::parse($date)->format('d/m/Y');
@endphp
<p class="mb-3 text-xs text-slate-500">
    Giá trị hiển thị là phiên bản có hiệu lực tại ngày {{ $dateLabel }}@if($branchId) (ưu tiên phiên bản riêng của chi nhánh, nếu không có thì dùng bản toàn hệ thống)@endif.
    Tham số cần được đối chiếu và xác nhận trước khi duyệt kỳ lương; hệ thống cảnh báo nếu giá trị đang dùng chưa được xác nhận.
</p>

@foreach($schema->groups() as $groupKey => $groupLabel)
@continue(isset($onlyGroup) && $groupKey !== $onlyGroup)
@php
    $keys = collect($schema->all())->filter(fn ($def) => $def['group'] === $groupKey)->keys();
@endphp
@if($keys->isNotEmpty())
<section class="card mb-4 overflow-hidden" aria-labelledby="pg-{{ $groupKey }}">
    <h2 id="pg-{{ $groupKey }}" class="border-b border-slate-200 px-5 py-3 text-sm font-bold dark:border-slate-700">{{ $groupLabel }}</h2>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[900px] text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase text-slate-500 dark:bg-slate-900">
                <tr><th class="px-4 py-2">Tham số</th><th class="px-4 py-2">Giá trị hiệu lực</th><th class="px-4 py-2">Hiệu lực từ</th><th class="px-4 py-2">Phạm vi</th><th class="px-4 py-2">Trạng thái</th><th class="px-4 py-2"><span class="sr-only">Thao tác</span></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-700">
            @foreach($keys as $key)
                @php
                    $def = $schema->definition($key);
                    $all = $versions->get($key, collect());
                    $eff = $effective[$key] ?? null;
                    $current = $eff ? $all->firstWhere('id', $eff->versionId) : null;
                    $others = $all->reject(fn ($row) => $current && $row->id === $current->id);
                @endphp
                @if($current)
                    @include('payroll-settings.partials.parameter-row', ['version' => $current, 'key' => $key, 'def' => $def, 'primary' => true, 'historyCount' => $others->count()])
                @else
                    <tr>
                        <td class="px-4 py-2"><p class="font-medium">{{ $def['label'] }}</p><p class="text-xs text-slate-500">{{ $key }}@isset($def['unit']) · {{ $def['unit'] }}@endisset</p></td>
                        <td class="px-4 py-2 text-red-700 dark:text-red-300" colspan="4"><i class="bi bi-exclamation-octagon" aria-hidden="true"></i> Chưa có phiên bản nào có hiệu lực tại ngày {{ $dateLabel }}. Việc tính lương cần tham số này sẽ bị chặn.</td>
                        <td class="whitespace-nowrap px-4 py-2 text-right">
                            @if($manages($branchId, 'edit-payroll-settings') || $manages(null, 'edit-payroll-settings') || (isset($onlyGroup) && $onlyGroup === 'insurance' && ($manages($branchId, 'edit-insurance-settings') || $manages(null, 'edit-insurance-settings'))))
                            <button type="button" class="btn-secondary" onclick="openCreatePayrollParameter(@js($key), @js($branchId))"><i class="bi bi-plus-lg" aria-hidden="true"></i> Thêm</button>
                            @endif
                        </td>
                    </tr>
                @endif
                @if($others->isNotEmpty())
                    <tr class="bg-slate-50/60 dark:bg-slate-900/40"><td colspan="6" class="px-4 py-1.5">
                        <details>
                            <summary class="cursor-pointer select-none text-xs text-slate-500">Các phiên bản khác của "{{ $def['label'] }}" ({{ $others->count() }})</summary>
                            <table class="mt-2 w-full text-sm"><tbody class="divide-y divide-slate-100 dark:divide-slate-700">
                            @foreach($others as $row)
                                @include('payroll-settings.partials.parameter-row', ['version' => $row, 'key' => $key, 'def' => $def, 'primary' => false, 'historyCount' => 0])
                            @endforeach
                            </tbody></table>
                        </details>
                    </td></tr>
                @endif
            @endforeach
            </tbody>
        </table>
    </div>
</section>
@endif
@endforeach

@if($unknown->isNotEmpty())
<p class="text-xs text-slate-500">Có phiên bản của khoá không còn trong danh sách: {{ $unknown->implode(', ') }}.</p>
@endif
