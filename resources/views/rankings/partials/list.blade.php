{{-- Danh sách từ hạng 4 trở đi. Nhận $items (đã chuẩn hoá), $isAdmin, $myId (id nhân viên đang đăng nhập hoặc null), $emptyText. --}}
@php $rest = array_slice($items, 3); @endphp
@if (empty($items))
    <div class="py-14 text-center">
        <div class="w-14 h-14 mx-auto mb-3 rounded-full bg-slate-100 dark:bg-slate-700 flex items-center justify-center">
            <i class="bi bi-trophy text-2xl text-slate-400"></i>
        </div>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $emptyText }}</p>
    </div>
@elseif (count($rest))
    <ol class="rk-list">
        @foreach ($rest as $i => $it)
            @php $isMe = $myId && $it['id'] === $myId; @endphp
            <li style="animation-delay: {{ min(0.03 * $i, 0.5) }}s" class="rk-row-wrap">
                <a href="{{ $it['url'] ?? '#' }}"
                    class="rk-row rk-zone-{{ $it['zone'] }} {{ $isMe ? 'rk-row-me' : '' }} {{ $it['url'] ? '' : 'pointer-events-none' }}"
                    @if ($isMe) id="rk-me-{{ $panel }}" @endif>
                    <span class="rk-row-rank">{{ $it['rank'] }}</span>
                    @if ($it['employee'])
                        <x-employee-avatar :employee="$it['employee']" size="w-10 h-10" :initials="2"
                            fallback="bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300" />
                    @else
                        <span class="w-10 h-10 rounded-xl flex items-center justify-center bg-pcrm-100 dark:bg-pcrm-900/30 text-pcrm-700 dark:text-pcrm-300 shrink-0">
                            <i class="bi bi-people-fill text-sm"></i>
                        </span>
                    @endif
                    <span class="flex-1 min-w-0">
                        <span class="flex items-center gap-1.5 min-w-0">
                            <span class="text-sm font-semibold text-slate-800 dark:text-slate-100 truncate">{{ $it['name'] }}</span>
                            @if ($isMe)
                                <span class="rk-me-tag">Bạn</span>
                            @endif
                        </span>
                        @if ($it['sub'])
                            <span class="block text-xs text-slate-400 truncate mt-0.5">{{ $it['sub'] }}</span>
                        @endif
                    </span>
                    @if ($it['zone'])
                        <span class="rk-zone-dot" title="{{ \App\Models\MonthlyEmployeeScore::zoneLabel($it['zone']) }}"></span>
                    @endif
                    @if ($isAdmin)
                        <span class="text-right shrink-0">
                            <span class="block text-sm sm:text-base font-extrabold text-slate-800 dark:text-white tabular-nums">
                                {{ $it['score'] }}<small class="ml-0.5 text-[10px] font-medium text-slate-400">{{ $it['unit'] }}</small>
                            </span>
                            @if (($it['surplus'] ?? 0) > 0)
                                <span class="block text-[10px] font-semibold text-emerald-500">+{{ $it['surplus'] }} HS</span>
                            @endif
                        </span>
                    @endif
                </a>
            </li>
        @endforeach
    </ol>
@endif
