@php
    $rows = [];
    $walk = function (array $nodes) use (&$walk, &$rows) {
        foreach ($nodes as $n) {
            $rows[] = $n;
            $walk($n['children']);
        }
    };
    $walk($branch['teams']);
@endphp
<div class="table-container overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
    <table class="table-base">
        <thead>
            <tr>
                <th class="table-th">Đơn vị</th><th class="table-th">Mã</th><th class="table-th">Phòng ban</th><th class="table-th">Phụ trách theo vai trò</th>
                <th class="table-th text-center">Đang làm</th>
                <th class="table-th text-center">Cả đơn vị</th>
                <th class="table-th text-center">Định biên</th>
                <th class="table-th text-center">Còn thiếu</th>
                <th class="table-th text-center">Trạng thái</th>
                @if(isset($editableBranches[$branch['id']]))<th class="table-th text-center print:hidden">Thao tác</th>@endif
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $n)
                <tr class="table-tr-hover">
                    <td class="table-td">{{ $branch['name'] }}</td><td class="table-td text-slate-500">{{ $n['code'] ?: '—' }}</td><td class="table-td font-semibold text-slate-800 dark:text-slate-100"><span style="padding-left: {{ ($n['depth'] - 1) * 1.25 }}rem">{{ $n['depth'] > 1 ? '└ ' : '' }}{{ $n['name'] }}</span></td>
                    <td class="table-td">@php($leader = collect($n['people'])->first(fn ($person) => $person['badge'] && $person['employee']->is_active)) @if($leader) @canany(['view-employees', 'view-hr-profiles'])<a href="{{ route('employees.show', $leader['employee']) }}" data-employee-drawer class="font-semibold text-pcrm-700 underline dark:text-blue-300">{{ $leader['employee']->name }}</a>@else{{ $leader['employee']->name }}@endcanany @else<span class="text-slate-400">Chưa có</span>@endif</td>
                    <td class="table-td text-center">{{ $n['direct_active'] }}</td>
                    <td class="table-td text-center">{{ $n['total_active'] }}</td>
                    <td class="table-td text-center">{{ $n['quota'] > 0 ? $n['quota'] : '—' }}</td>
                    <td class="table-td text-center">{{ $n['quota'] > 0 ? $n['vacancies'] : '—' }}</td>
                    <td class="table-td text-center">
                        @if($n['is_over'])<span class="badge badge-danger">Vượt định biên</span>
                        @elseif($n['quota'] > 0 && $n['vacancies'] > 0)<span class="badge badge-warning">Còn thiếu</span>
                        @elseif($n['quota'] > 0)<span class="badge badge-success">Đủ</span>
                        @else<span class="text-slate-400">—</span>@endif
                    </td>
                    @if(isset($editableBranches[$branch['id']]))
                    <td class="table-td text-center print:hidden">
                        <button type="button" class="btn-ghost btn-sm text-amber-600 dark:text-amber-400" title="Sửa định biên" aria-label="Sửa định biên {{ $n['name'] }}"
                                data-action="{{ route('org-chart.headcount', $n['id']) }}" data-name="{{ $n['name'] }}" data-quota="{{ $n['quota'] }}"
                                onclick="openHeadcountModal(this)"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                    </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="10" class="table-td text-center py-6 text-slate-400">Chưa có phòng ban nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
