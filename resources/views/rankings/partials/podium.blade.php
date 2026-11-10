{{--
    Bục vinh danh top 3. Nhận $items (mảng đã chuẩn hoá — xem rankings/index.blade.php), $isAdmin, $champLabel.
    Thứ tự hiển thị: hạng 2 - hạng 1 - hạng 3 (hạng 1 ở giữa, cao nhất).
--}}
@php
    $top = array_slice($items, 0, 3);
    $order = count($top) === 3 ? [1, 0, 2] : (count($top) === 2 ? [1, 0] : [0]);
    $tier = fn(int $pos) => ['gold', 'silver', 'bronze'][$pos];
@endphp
@if (count($top))
    <div class="rk-podium" role="list" aria-label="Top 3">
        @foreach ($order as $pos)
            @php $it = $top[$pos]; $t = $tier($pos); @endphp
            <div class="rk-podium-col rk-{{ $t }}" role="listitem" style="animation-delay: {{ [0.25, 0.1, 0.4][$pos] }}s">
                <a href="{{ $it['url'] ?? '#' }}" class="rk-podium-person {{ $it['url'] ? '' : 'pointer-events-none' }}">
                    @if ($pos === 0)
                        <span class="rk-crown" aria-hidden="true">👑</span>
                    @endif
                    <span class="rk-avatar-ring">
                        @if ($it['employee'])
                            <x-employee-avatar :employee="$it['employee']" size="rk-avatar" :initials="2" text="rk-avatar-text"
                                fallback="rk-avatar-fallback" />
                        @else
                            <span class="rk-avatar rk-avatar-fallback flex items-center justify-center rounded-full">
                                <i class="bi bi-people-fill"></i>
                            </span>
                        @endif
                        <span class="rk-medal-badge">{{ $it['rank'] }}</span>
                    </span>
                    <span class="rk-podium-name" title="{{ $it['name'] }}">{{ $it['name'] }}</span>
                    @if ($it['sub'])
                        <span class="rk-podium-sub">{{ $it['sub'] }}</span>
                    @endif
                    @if ($isAdmin)
                        <span class="rk-podium-score">
                            {{ $it['score'] }}<small>{{ $it['unit'] }}</small>
                        </span>
                        @if (($it['surplus'] ?? 0) > 0)
                            <span class="rk-podium-surplus">+{{ $it['surplus'] }} HS</span>
                        @endif
                    @endif
                </a>
                <div class="rk-pedestal">
                    <span class="rk-pedestal-icon" aria-hidden="true">{{ ['🏆', '🥈', '🥉'][$pos] }}</span>
                    <span class="rk-pedestal-num">{{ $it['rank'] }}</span>
                    @if ($pos === 0 && $champLabel)
                        <span class="rk-pedestal-label">{{ $champLabel }}</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
