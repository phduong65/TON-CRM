@php $zoneBadge = ['green' => 'badge-success', 'yellow' => 'badge-info', 'orange' => 'badge-warning', 'red' => 'badge-danger']; @endphp
@if ($items->isEmpty())
    <x-empty-state mascot icon="bi-search" :title="$emptyText" />
@else
    <div class="table-container mt-4 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
        <table class="table-base w-full text-sm">
            <thead><tr>
                <th class="table-th w-20">Hạng</th><th class="table-th">{{ $panel === 'teams' ? 'Đội nhóm' : 'Nhân sự' }}</th>
                <th class="table-th">{{ $panel === 'yearly' ? 'Thông tin kỳ' : 'Chi nhánh / Đội nhóm' }}</th><th class="table-th">Trạng thái</th>
                @if($isAdmin)<th class="table-th text-right">Điểm</th>@endif
            </tr></thead>
            <tbody>
                @foreach($items as $it)
                    @php $isMe = $myId && $it['id'] === $myId; @endphp
                    <tr class="table-tr-hover {{ $isMe ? 'bg-rank-50 dark:bg-rank-900/20' : '' }}" @if($isMe) id="rk-me-{{ $panel }}" @endif>
                        <td class="table-td"><span class="inline-flex h-8 min-w-8 items-center justify-center rounded-full {{ $it['rank'] <= 3 ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-200' }} text-xs font-bold tabular-nums">{{ $it['rank'] }}</span></td>
                        <td class="table-td"><div class="flex items-center gap-2.5">
                            @if($it['employee'])<x-employee-avatar :employee="$it['employee']" size="w-9 h-9" :initials="2" />@elseif($it['demo_person'] ?? false)<x-employee-avatar :name="$it['name']" size="w-9 h-9" :initials="2" />@else<span class="icon-chip icon-chip-primary"><i class="bi bi-people-fill" aria-hidden="true"></i></span>@endif
                            <div class="min-w-0">@if($it['url'])<a href="{{ $it['url'] }}" class="font-semibold text-slate-900 hover:text-pcrm-600 dark:text-slate-100">{{ $it['name'] }}</a>@else<span class="font-semibold text-slate-900 dark:text-slate-100">{{ $it['name'] }}</span>@endif @if($isMe)<span class="badge badge-warning">Bạn</span>@endif</div>
                        </div></td>
                        <td class="table-td text-slate-500 dark:text-slate-400">{{ $it['sub'] ?: '—' }}</td>
                        <td class="table-td">@if($it['zone'])<span class="badge {{ $zoneBadge[$it['zone']] ?? 'badge-neutral' }}">{{ \App\Models\MonthlyEmployeeScore::zoneLabel($it['zone']) }}</span>@else<span class="text-slate-400">—</span>@endif</td>
                        @if($isAdmin)<td class="table-td text-right font-bold tabular-nums">{{ $it['score'] }} <span class="text-xs font-normal text-slate-500">{{ $it['unit'] }}</span>@if(($it['surplus'] ?? 0) > 0)<span class="block text-xs font-medium text-emerald-700 dark:text-emerald-400">+{{ $it['surplus'] }} HS</span>@endif</td>@endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
