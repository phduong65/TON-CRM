@php
    $tree = $attendanceTree ?? null;
    $stageLabel = $tree['stage_label'] ?? 'Bắt đầu';
    $treeStage = $tree['stage'] ?? 'seed';
    $treeCount = $tree['count'] ?? 0;
    $treeWilted = $treeStage === 'wilted';
    $progressPercent = $tree['progress_percent'] ?? 0;
    $nextMilestone = $tree['next_milestone'] ?? null;
    $treeImagePath = $tree ? public_path($tree['image']) : null;
    $treeImageVersion = $treeImagePath && is_file($treeImagePath) ? filemtime($treeImagePath) : 1;
    $rankImage = $tree['rank_image'] ?? 'assets/images/attendance-ranks/rookie.png';
    $rankImagePath = public_path($rankImage);
    $rankImageVersion = is_file($rankImagePath) ? filemtime($rankImagePath) : 1;
@endphp
@if ($tree)
    <section class="attendance-tree-card relative overflow-hidden rounded-2xl border border-emerald-300/80 bg-gradient-to-br from-[#d9f5e5] via-[#f1fadf] to-[#ffeeb3] p-4 shadow-md ring-1 ring-emerald-900/5 dark:border-emerald-800/70 dark:from-[#174234] dark:via-[#123328] dark:to-[#0d261d] dark:ring-white/5" data-attendance-stage="{{ $treeStage }}" data-attendance-rank="{{ $tree['rank_key'] ?? 'rookie' }}" data-attendance-character="{{ $tree['character_name'] ?? 'Cây xanh' }}" aria-labelledby="attendanceTreeTitle">
        <div class="absolute -right-8 -top-10 h-32 w-32 rounded-full bg-emerald-100/60 blur-2xl pointer-events-none dark:bg-emerald-700/15" aria-hidden="true"></div>
        <div class="relative flex items-start justify-between gap-2">
            <h2 id="attendanceTreeTitle" class="flex items-center gap-2 text-sm font-bold text-emerald-950 dark:text-emerald-100">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200"><i class="bi bi-droplet-fill" aria-hidden="true"></i></span>
                Bạn đồng hành chấm công
            </h2>
            <div class="flex shrink-0 items-center gap-1">
                <span data-attendance-tree-status class="rounded-full px-2 py-1 text-[11px] font-bold {{ $treeWilted ? 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200' : 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-200' }}">{{ $stageLabel }}</span>
                @can('checkin-attendance')
                    <a href="{{ route('profile.settings') }}" class="flex h-8 w-8 items-center justify-center rounded-lg text-emerald-800 hover:bg-emerald-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-emerald-700 dark:text-emerald-200 dark:hover:bg-emerald-900" aria-label="Cài đặt nhân vật streak" title="Cài đặt nhân vật streak"><i class="bi bi-gear" aria-hidden="true"></i></a>
                @endcan
            </div>
        </div>
        <div class="relative mt-2 flex items-center gap-3">
            <button type="button" data-attendance-showcase-open="streak" class="attendance-showcase-trigger flex h-32 w-28 shrink-0 items-end justify-center sm:h-36 sm:w-32" aria-label="Xem lớn linh vật streak {{ $tree['character_name'] ?? 'Cây xanh' }}">
                <img data-attendance-tree-image src="{{ asset($tree['image']) }}?v={{ $treeImageVersion }}" alt="{{ ($tree['character_name'] ?? 'Cây xanh') . ': ' . $stageLabel }}" width="144" height="144" loading="lazy" decoding="async" class="h-full w-full object-contain object-bottom">
                <span class="attendance-showcase-trigger__zoom" aria-hidden="true"><i class="bi bi-arrows-angle-expand"></i></span>
            </button>
            <div class="min-w-0 flex-1">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-800/70 dark:text-emerald-200/70">{{ $tree['character_name'] ?? 'Cây xanh' }} · Tháng {{ $tree['month'] ?? now()->format('m/Y') }}</p>
                <p class="mt-0.5 text-3xl font-black tabular-nums leading-none text-emerald-950 dark:text-white"><span data-attendance-tree-count>{{ $treeCount }}</span> <span class="text-sm font-semibold">ngày trong chuỗi tháng</span></p>
                <p data-attendance-tree-quote class="mt-2 text-xs font-medium leading-snug {{ $treeWilted ? 'text-red-800 dark:text-red-200' : 'text-emerald-950/80 dark:text-emerald-100/80' }}">{{ $tree['quote'] ?? '' }}</p>
            </div>
        </div>
        <div class="relative mt-3 rounded-xl bg-white/65 px-3 py-2.5 dark:bg-emerald-950/35">
            <div class="mb-2 flex items-end justify-between gap-3">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-wide text-emerald-800/75 dark:text-emerald-200/75">{{ $treeWilted ? 'Chuỗi đã ngắt' : ($nextMilestone ? 'Đến trạng thái tiếp theo' : 'Đã đạt mốc cao nhất') }}</p>
                    <p data-attendance-tree-milestone class="text-[11px] text-emerald-950/75 dark:text-emerald-100/75">{{ $treeWilted ? 'Check-in đúng giờ để bắt đầu lại' : ($nextMilestone ? $treeCount . '/' . $nextMilestone . ' ngày đúng giờ' : '21/21 ngày đúng giờ') }}</p>
                </div>
                <span data-attendance-tree-percent class="shrink-0 text-xl font-black tabular-nums leading-none {{ $treeWilted ? 'text-red-800 dark:text-red-200' : 'text-emerald-950 dark:text-emerald-100' }}">{{ $progressPercent }}%</span>
            </div>
            <div data-attendance-tree-progress class="h-2 overflow-hidden rounded-full bg-emerald-100 dark:bg-emerald-950" role="progressbar" aria-label="Tiến độ đến trạng thái tiếp theo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progressPercent }}">
                <div data-attendance-tree-progress-fill class="h-full rounded-full {{ $treeWilted ? 'bg-red-700 dark:bg-red-400' : 'bg-emerald-700 dark:bg-emerald-400' }} transition-[width] duration-500" style="width: {{ $progressPercent }}%"></div>
            </div>
        </div>
        <div class="relative mt-3 flex items-center gap-3 rounded-xl border border-white/70 bg-white/70 px-3 py-2 dark:border-emerald-800 dark:bg-emerald-950/35" aria-label="Rank chấm công tích luỹ">
            <button type="button" data-attendance-showcase-open="rank" class="attendance-showcase-trigger attendance-showcase-trigger--rank h-14 w-14 shrink-0" aria-label="Xem lớn huy hiệu {{ $tree['rank_name'] }}">
                <img data-attendance-rank-image src="{{ asset($rankImage) }}?v={{ $rankImageVersion }}" alt="" width="60" height="60" loading="lazy" decoding="async" class="{{ empty($tree['rank_image']) ? 'hidden' : '' }} h-full w-full object-contain">
                <span class="attendance-showcase-trigger__zoom" aria-hidden="true"><i class="bi bi-arrows-angle-expand"></i></span>
            </button>
            <div class="min-w-0">
                <a href="{{ route('attendance.achievements') }}" class="text-[10px] font-bold uppercase tracking-wide text-emerald-800/70 underline-offset-2 hover:underline focus-visible:underline dark:text-emerald-200/70">Rank tích luỹ <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                <p data-attendance-rank-name class="text-sm font-bold text-emerald-950 dark:text-white">{{ $tree['rank_name'] }}</p>
                <p class="text-xs text-emerald-900/70 dark:text-emerald-100/70"><span data-attendance-rank-score>{{ $tree['rank_points'] }}</span> điểm · <span data-attendance-rank-next>{{ $tree['next_rank_name'] ? 'Còn ' . $tree['rank_points_to_next'] . ' điểm đến ' . $tree['next_rank_name'] : 'Đã đạt rank cao nhất' }}</span></p>
            </div>
        </div>
    </section>
    <dialog id="attendanceShowcaseDialog" class="attendance-showcase-dialog" aria-labelledby="attendanceShowcaseTitle" aria-describedby="attendanceShowcaseDescription">
        <div class="attendance-showcase-panel">
            <button type="button" class="attendance-showcase-close" data-attendance-showcase-close aria-label="Đóng chế độ xem lớn"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
            <p class="attendance-showcase-eyebrow" id="attendanceShowcaseEyebrow"></p>
            <h2 class="attendance-showcase-title" id="attendanceShowcaseTitle"></h2>
            <div class="attendance-showcase-stage" aria-hidden="true">
                <span class="attendance-showcase-spark attendance-showcase-spark--one">✦</span>
                <span class="attendance-showcase-spark attendance-showcase-spark--two">✦</span>
                <span class="attendance-showcase-spark attendance-showcase-spark--three">✦</span>
                <span class="attendance-showcase-spark attendance-showcase-spark--four">✦</span>
                <img id="attendanceShowcaseImage" src="" alt="">
            </div>
            <p class="attendance-showcase-metric" id="attendanceShowcaseMetric"></p>
            <p class="attendance-showcase-description" id="attendanceShowcaseDescription"></p>
            <div class="attendance-showcase-progress" id="attendanceShowcaseProgress" role="progressbar" aria-label="Tiến độ streak" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span id="attendanceShowcaseProgressFill"></span></div>
            <p class="attendance-showcase-hint">Chạm bên ngoài hoặc nhấn Esc để đóng</p>
        </div>
    </dialog>
    @push('scripts')
        <script>
            (() => {
                const dialog = document.getElementById('attendanceShowcaseDialog');
                const card = document.querySelector('.attendance-tree-card');
                if (!dialog || !card) return;
                const title = dialog.querySelector('#attendanceShowcaseTitle');
                const eyebrow = dialog.querySelector('#attendanceShowcaseEyebrow');
                const image = dialog.querySelector('#attendanceShowcaseImage');
                const metric = dialog.querySelector('#attendanceShowcaseMetric');
                const description = dialog.querySelector('#attendanceShowcaseDescription');
                const progress = dialog.querySelector('#attendanceShowcaseProgress');
                const progressFill = dialog.querySelector('#attendanceShowcaseProgressFill');
                let previousOverflow = '';

                card.querySelectorAll('[data-attendance-showcase-open]').forEach(button => {
                    button.addEventListener('click', () => {
                        const kind = button.dataset.attendanceShowcaseOpen;
                        const isRank = kind === 'rank';
                        const sourceImage = card.querySelector(isRank ? '[data-attendance-rank-image]' : '[data-attendance-tree-image]');
                        const percent = Math.max(0, Math.min(100, Number(card.querySelector('[data-attendance-tree-percent]')?.textContent?.replace('%', '')) || 0));
                        dialog.dataset.showcaseKind = kind;
                        dialog.dataset.showcaseRank = card.dataset.attendanceRank || 'rookie';
                        dialog.dataset.showcaseStage = card.dataset.attendanceStage || 'seed';
                        eyebrow.textContent = isRank ? 'HUY HIỆU CHẤM CÔNG' : 'BẠN ĐỒNG HÀNH STREAK';
                        title.textContent = isRank ? card.querySelector('[data-attendance-rank-name]')?.textContent?.trim() : card.dataset.attendanceCharacter;
                        image.src = sourceImage?.currentSrc || sourceImage?.src || '';
                        image.alt = isRank ? 'Huy hiệu ' + title.textContent : 'Linh vật ' + title.textContent;
                        metric.textContent = isRank
                            ? (card.querySelector('[data-attendance-rank-score]')?.textContent?.trim() || '0') + ' điểm tích luỹ'
                            : (card.querySelector('[data-attendance-tree-count]')?.textContent?.trim() || '0') + ' ngày trong chuỗi tháng';
                        description.textContent = isRank
                            ? card.querySelector('[data-attendance-rank-next]')?.textContent?.trim() || ''
                            : card.querySelector('[data-attendance-tree-quote]')?.textContent?.trim() || '';
                        progress.hidden = isRank;
                        progress.setAttribute('aria-valuenow', String(percent));
                        progressFill.style.width = percent + '%';
                        previousOverflow = document.body.style.overflow;
                        document.body.style.overflow = 'hidden';
                        dialog.showModal();
                        dialog.querySelector('[data-attendance-showcase-close]').focus();
                    });
                });
                dialog.querySelector('[data-attendance-showcase-close]').addEventListener('click', () => dialog.close());
                dialog.addEventListener('click', event => {
                    if (event.target === dialog) dialog.close();
                });
                dialog.addEventListener('close', () => { document.body.style.overflow = previousOverflow; });
            })();
        </script>
    @endpush
@endif
