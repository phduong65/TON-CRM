{{-- Bục vinh danh hiển thị hạng thực tế, bao gồm các trường hợp đồng hạng. --}}
@php
    $top = array_slice($items, 0, 3);
    $deskOrder = ['sm:order-2', 'sm:order-1', 'sm:order-3'];
    $firstPlaceCount = collect($items)->where('rank', 1)->count();
@endphp
@if (count($top))
    <div class="rk-podium mx-auto grid w-full max-w-4xl grid-cols-1 items-end gap-4 {{ count($top) === 1 ? 'sm:grid-cols-1 sm:max-w-xs' : (count($top) === 2 ? 'sm:grid-cols-2 sm:max-w-xl' : 'sm:grid-cols-3') }}" role="list" aria-label="Ba vị trí nổi bật">
        @foreach ($top as $pos => $it)
            @php
                $rank = (int) $it['rank'];
                $isFirst = $rank === 1;
                $podiumTone = match ($rank) {
                    1 => 'bg-gradient-to-b from-amber-400 via-amber-500 to-amber-700',
                    2 => 'bg-gradient-to-b from-slate-400 to-slate-600',
                    3 => 'bg-gradient-to-b from-orange-500 to-orange-800',
                    default => 'bg-gradient-to-b from-slate-500 to-slate-700',
                };
                $ringTone = match ($rank) { 1 => 'ring-amber-500', 2 => 'ring-slate-400', 3 => 'ring-orange-600', default => 'ring-slate-500' };
                $height = $rank === 1 ? 'sm:min-h-36' : ($rank === 2 ? 'sm:min-h-28' : 'sm:min-h-24');
                $rankLabel = $isFirst && $firstPlaceCount > 1 ? 'Đồng hạng nhất' : ($isFirst ? $champLabel : 'Hạng '.$rank);
            @endphp
            <div class="min-w-0 {{ $deskOrder[$pos] }}" role="listitem">
                <{{ $it['url'] ? 'a' : 'div' }} @if($it['url']) href="{{ $it['url'] }}" @endif class="group flex h-full flex-col items-center text-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pcrm-600">
                    <span class="mb-1 flex h-12 items-center justify-center" aria-hidden="true">
                        @if($isFirst)<img src="{{ asset('images/ranking-trophy-2d.png') }}" alt="" class="h-12 w-12 object-contain" aria-hidden="true">@endif
                    </span>
                    <span class="relative rounded-full ring-2 {{ $ringTone }} ring-offset-4 ring-offset-white dark:ring-offset-slate-800 shadow-lg">
                        @if($isFirst)<i class="bi bi-stars absolute -left-5 top-1/2 -translate-y-1/2 text-lg text-amber-400" aria-hidden="true"></i><i class="bi bi-stars absolute -right-5 top-1/2 -translate-y-1/2 text-lg text-amber-400" aria-hidden="true"></i>@endif
                        @if ($it['employee'])
                            <x-employee-avatar :employee="$it['employee']" :size="$isFirst ? 'w-20 h-20' : 'w-16 h-16'" :text="$isFirst ? 'text-xl' : 'text-lg'" :initials="2" fallback="bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-100" />
                        @elseif($it['demo_person'] ?? false)
                            <x-employee-avatar :name="$it['name']" :size="$isFirst ? 'w-20 h-20' : 'w-16 h-16'" :initials="2" fallback="bg-slate-100 text-slate-700" />
                        @else
                            <span class="flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 text-2xl text-slate-600 dark:bg-slate-700 dark:text-slate-100" aria-hidden="true"><i class="bi bi-people-fill"></i></span>
                        @endif
                        <span class="absolute -bottom-2 left-1/2 flex h-6 w-6 -translate-x-1/2 items-center justify-center rounded-full border-2 border-white {{ $rank === 1 ? 'bg-amber-600' : ($rank === 2 ? 'bg-slate-500' : 'bg-orange-700') }} text-xs font-bold text-white shadow-sm dark:border-slate-800">{{ $rank }}</span>
                    </span>
                    <span class="mt-4 max-w-full break-words text-sm font-bold text-slate-900 dark:text-white" title="{{ $it['name'] }}">{{ $it['name'] }}</span>
                    @if ($it['sub'])<span class="mt-1 max-w-full truncate text-xs text-slate-500 dark:text-slate-400">{{ $it['sub'] }}</span>@endif
                    @if ($isAdmin)
                        <span class="mt-2 text-xl font-bold text-slate-800 dark:text-slate-100 tabular-nums">{{ $it['score'] }} <small class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $it['unit'] }}</small></span>
                        @if (($it['surplus'] ?? 0) > 0)<span class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">+{{ $it['surplus'] }} HS</span>@endif
                    @endif
                    <span class="mt-3 flex min-h-20 w-full flex-col items-center justify-center rounded-t-2xl rounded-b-md {{ $podiumTone }} {{ $height }} px-3 py-4 text-white shadow-sm transition-shadow group-hover:shadow-md">
                        @if($isFirst)<img src="{{ asset('images/ranking-trophy-2d.png') }}" alt="" class="h-10 w-10 object-contain" aria-hidden="true">@else<svg class="h-9 w-9" viewBox="0 0 40 40" fill="none" aria-hidden="true"><path d="M10 3h8l3 11-7 3L10 3Z" fill="#5184D9"/><path d="M30 3h-8l-3 11 7 3L30 3Z" fill="#8DB3F0"/><circle cx="20" cy="23" r="11" fill="{{ $rank === 2 ? '#DCE4EF' : '#F3A65F' }}"/><circle cx="20" cy="23" r="8" fill="{{ $rank === 2 ? '#A7B6CA' : '#CA6A31' }}"/><path d="m20 17 1.7 3.5 3.8.5-2.7 2.7.6 3.8-3.4-1.8-3.4 1.8.6-3.8-2.7-2.7 3.8-.5L20 17Z" fill="#FFF7DF"/></svg>@endif
                        <span class="mt-1 text-3xl font-bold leading-none tabular-nums drop-shadow-sm">{{ $rank }}</span>
                        <span class="mt-2 rounded-full bg-black/20 px-2.5 py-1 text-xs font-semibold">{{ $rankLabel }}</span>
                    </span>
                </{{ $it['url'] ? 'a' : 'div' }}>
            </div>
        @endforeach
    </div>
@endif
