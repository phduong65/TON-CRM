@extends('layouts.admin')

@section('title', 'Thành tích chấm công')
@if (!($isMobileView ?? $isMobileDevice ?? false))
    @section('page-title', 'Thành tích chấm công')
    @section('page-subtitle', 'Bộ sưu tập linh vật theo điểm chấm công tích luỹ')
    @section('breadcrumb', 'Chấm công')
@endif

@section('content')
    @php
        $points = $attendanceTree['rank_points'];
        $currentRank = $attendanceTree['rank_name'];
        $unlockedRanks = collect(array_keys($ranks))->filter(fn (int $milestone) => $milestone <= $points)->count();
    @endphp

    <div class="mx-auto max-w-6xl space-y-4 sm:space-y-5">
        @if ($isMobileView ?? $isMobileDevice ?? false)
            <header class="rounded-2xl border border-slate-100 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-center gap-3">
                    <a href="{{ route('dashboard') }}" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-600 dark:bg-slate-700 dark:text-white" aria-label="Quay lại tổng quan"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
                    <div>
                        <h1 class="text-lg font-bold text-slate-950 dark:text-white">Thành tích chấm công</h1>
                        <p class="text-xs text-slate-500 dark:text-slate-300">Bộ sưu tập rank đúng giờ</p>
                    </div>
                </div>
            </header>
        @endif

        <div class="overflow-hidden rounded-3xl bg-[#111e25] px-4 py-5 text-white shadow-xl sm:px-7 sm:py-7">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[0.16em] text-emerald-300">Rank tích luỹ</p>
                    <h2 class="mt-1 text-2xl font-black tracking-tight sm:text-3xl">Bộ sưu tập đúng giờ</h2>
                    <p class="mt-1 text-sm text-slate-300">Đúng giờ +10 điểm · Đi trễ −10 điểm · Nghỉ off 0 điểm. Chuỗi tháng {{ $attendanceTree['month'] }} hiện có {{ $attendanceTree['count'] }} ngày.</p>
                </div>
                <a href="{{ route('attendance.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-white/20 px-4 text-sm font-semibold text-white transition hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"><i class="bi bi-clock" aria-hidden="true"></i> Chấm công</a>
            </div>

            <section class="mt-7" aria-labelledby="attendance-records-title">
                <h3 id="attendance-records-title" class="text-base font-bold sm:text-lg">Thành tích của bạn</h3>
                <div class="mt-3 grid grid-cols-2 gap-2.5 sm:gap-3 lg:grid-cols-4">
                    <div class="rounded-2xl border border-orange-300/15 bg-gradient-to-br from-[#813d20] to-[#3b2422] p-3 sm:p-4">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/10 text-lg" aria-hidden="true">🔥</span>
                        <p class="mt-3 text-2xl font-black tabular-nums text-orange-200">{{ $points }}</p>
                        <p class="mt-1 text-xs font-semibold text-white">Điểm tích luỹ</p>
                    </div>
                    <div class="rounded-2xl border border-emerald-300/15 bg-gradient-to-br from-[#18594c] to-[#17342e] p-3 sm:p-4">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/10 text-lg" aria-hidden="true">🏅</span>
                        <p class="mt-3 text-2xl font-black tabular-nums text-emerald-200">{{ $unlockedRanks }}/{{ count($ranks) }}</p>
                        <p class="mt-1 text-xs font-semibold text-white">Rank đã mở</p>
                    </div>
                    <div class="rounded-2xl border border-amber-300/15 bg-gradient-to-br from-[#725122] to-[#34291d] p-3 sm:p-4">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/10 text-lg" aria-hidden="true">⭐</span>
                        <p class="mt-3 line-clamp-2 min-h-8 text-sm font-black leading-4 text-amber-100 sm:text-base">{{ $currentRank }}</p>
                        <p class="mt-1 text-xs font-semibold text-white">Rank hiện tại</p>
                    </div>
                    <div class="rounded-2xl border border-violet-300/15 bg-gradient-to-br from-[#544578] to-[#27263b] p-3 sm:p-4">
                        <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-white/10 text-lg" aria-hidden="true">✨</span>
                        <p class="mt-3 text-2xl font-black tabular-nums text-violet-200">{{ $attendanceTree['rank_points_to_next'] }}</p>
                        <p class="mt-1 text-xs font-semibold text-white">{{ $attendanceTree['next_rank_name'] ? 'Điểm đến rank tiếp' : 'Đã đạt rank cao nhất' }}</p>
                    </div>
                </div>
            </section>

            <section class="mt-8" aria-labelledby="attendance-awards-title">
                <div class="flex items-end justify-between gap-3">
                    <div>
                        <h3 id="attendance-awards-title" class="text-base font-bold sm:text-lg">Huy hiệu rank</h3>
                        <p class="mt-0.5 text-xs text-slate-400">Tân binh khi mới vào; các mốc tiếp theo ở 150, 300, 600 và 900 điểm tích luỹ.</p>
                    </div>
                    <span class="rounded-full bg-white/10 px-2.5 py-1 text-xs font-bold text-emerald-200">{{ $unlockedRanks }}/{{ count($ranks) }} mở khóa</span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    @foreach ($ranks as $milestone => $rank)
                        @php
                            $unlocked = $points >= $milestone;
                            $isCurrent = $attendanceTree['rank_name'] === $rank['name'];
                            $image = 'assets/images/attendance-ranks/' . $rank['image'] . '.png';
                            $imagePath = public_path($image);
                        @endphp
                        <article class="relative min-w-0 rounded-2xl border p-3 text-center transition sm:p-4 {{ $isCurrent ? 'border-amber-300/70 bg-amber-300/10 shadow-[0_0_28px_rgba(251,191,36,0.12)]' : 'border-white/10 bg-white/[0.04]' }}" aria-label="{{ $rank['name'] }}, {{ $unlocked ? 'đã mở' : 'chưa mở' }}">
                            <div class="flex min-h-32 items-center justify-center sm:min-h-36">
                                <img src="{{ asset($image) }}?v={{ is_file($imagePath) ? filemtime($imagePath) : 1 }}" alt="" width="144" height="144" loading="lazy" decoding="async" class="h-32 w-full object-contain sm:h-36 {{ $unlocked ? '' : 'opacity-75' }}">
                            </div>
                            <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] font-black {{ $unlocked ? 'bg-emerald-400/15 text-emerald-200' : 'bg-white/10 text-slate-400' }}">{{ $isCurrent ? 'RANK HIỆN TẠI' : ($unlocked ? 'ĐÃ MỞ' : 'CẦN ' . $milestone . ' ĐIỂM') }}</span>
                            <h4 class="mt-2 text-sm font-bold leading-tight text-white">{{ $rank['name'] }}</h4>
                            <p class="mt-1 text-xs text-slate-400">{{ $milestone === 0 ? 'Mới vào · 0 điểm' : $rank['days'] . ' ngày đúng giờ tương đương · ' . $milestone . ' điểm' }}</p>
                        </article>
                    @endforeach
                </div>
            </section>
        </div>
    </div>
@endsection
