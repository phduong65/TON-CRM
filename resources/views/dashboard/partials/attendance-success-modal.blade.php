<div id="quickAttendanceSuccessModal" data-attendance-rank="{{ $attendanceTree['rank_key'] ?? 'rookie' }}" class="hidden fixed inset-0 z-[100] flex items-center justify-center bg-emerald-950/70 p-4 backdrop-blur-sm" role="dialog" aria-modal="true" aria-labelledby="quickAttendanceSuccessTitle" aria-describedby="quickAttendanceSuccessMessage">
    <div class="attendance-success-panel relative w-full max-w-sm overflow-hidden rounded-3xl border border-emerald-200 bg-[#fffbe9] p-6 text-center shadow-2xl dark:border-emerald-800 dark:bg-[#123328]">
        <div class="absolute -left-12 -top-12 h-36 w-36 rounded-full bg-emerald-300/40 blur-3xl" aria-hidden="true"></div>
        <div class="relative mx-auto mb-2 flex h-10 w-10 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300"><i class="bi bi-check-lg text-2xl" aria-hidden="true"></i></div>
        <p class="relative text-xs font-bold uppercase tracking-[0.16em] text-emerald-700 dark:text-emerald-300">Bạn đồng hành chấm công</p>
        <h2 id="quickAttendanceSuccessTitle" class="relative mt-1 text-xl font-black text-emerald-950 dark:text-white">Chấm công thành công!</h2>
        <div class="attendance-success-rank relative mx-auto mt-3 inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs font-bold">
            <img id="quickAttendanceSuccessRankImage" src="{{ asset($attendanceTree['rank_image'] ?? 'assets/images/attendance-ranks/rookie.png') }}" alt="" class="h-8 w-8 object-contain" aria-hidden="true">
            <span id="quickAttendanceSuccessRankName">{{ $attendanceTree['rank_name'] ?? 'Tân binh đúng giờ' }}</span>
        </div>
        <div class="attendance-success-tree relative mx-auto mt-2 flex h-44 w-44 items-end justify-center" aria-hidden="true">
            <span class="attendance-success-spark absolute left-3 top-6 text-amber-500">✦</span>
            <span class="attendance-success-spark absolute right-2 top-12 text-amber-500">✦</span>
            <span class="attendance-success-spark absolute right-8 top-1 text-emerald-500">✦</span>
            @php
                $successImage = $attendanceTree['image'] ?? 'assets/images/streak-tree/seed.png';
                $successImagePath = public_path($successImage);
            @endphp
            <img id="quickAttendanceSuccessImage" src="{{ asset($successImage) }}?v={{ is_file($successImagePath) ? filemtime($successImagePath) : 1 }}" alt="" class="h-full w-full object-contain object-bottom">
        </div>
        <p id="quickAttendanceSuccessMessage" class="relative mt-2 text-sm leading-relaxed text-emerald-950/80 dark:text-emerald-100/80" aria-live="polite"></p>
        <p id="quickAttendanceSuccessCount" class="relative mt-2 text-base font-black text-emerald-800 dark:text-emerald-200"></p>
        <button type="button" id="quickAttendanceSuccessContinue" onclick="window.location.reload()" class="relative mt-5 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition hover:bg-emerald-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-500">Tiếp tục</button>
        <p class="relative mt-2 text-[11px] text-emerald-900/60 dark:text-emerald-100/60">Trang sẽ tự cập nhật sau khi nhân vật thay đổi</p>
    </div>
</div>
<style>
    .attendance-success-panel { animation: attendance-panel-in .42s cubic-bezier(.16,1,.3,1) both; }
    .attendance-success-tree.is-growing img { animation: attendance-tree-grow .95s cubic-bezier(.18,1.45,.36,1) both; }
    .attendance-success-tree.is-completing img { animation: attendance-tree-complete 1.15s cubic-bezier(.2,.8,.25,1) both; }
    .attendance-success-tree.is-wilting img { animation: attendance-tree-wilt .9s ease-in-out both; }
    .attendance-success-spark { opacity: 0; }
    .attendance-success-tree.is-growing .attendance-success-spark { animation: attendance-spark 1.2s ease-out both; }
    .attendance-success-tree.is-growing .attendance-success-spark:nth-child(2) { animation-delay: .18s; }
    .attendance-success-tree.is-growing .attendance-success-spark:nth-child(3) { animation-delay: .34s; }
    .attendance-success-tree.is-completing .attendance-success-spark { animation: attendance-spark 1.15s ease-out both; }
    @keyframes attendance-panel-in { from { opacity: 0; transform: translateY(16px) scale(.95); } to { opacity: 1; transform: translateY(0) scale(1); } }
    @keyframes attendance-tree-grow { 0% { opacity: .5; transform: scale(.78) translateY(12px); } 55% { opacity: 1; transform: scale(1.12) translateY(-7px); } 100% { transform: scale(1) translateY(0); } }
    @keyframes attendance-tree-complete { 0% { transform: translateX(-8px) rotate(-6deg); } 55% { transform: translateX(6px) rotate(4deg) scale(1.06); } 100% { transform: translateX(0) rotate(0) scale(1); } }
    @keyframes attendance-tree-wilt { 0% { opacity: .7; transform: rotate(0) scale(1.04); } 100% { opacity: 1; transform: rotate(-5deg) scale(1); } }
    @keyframes attendance-spark { 0% { opacity: 0; transform: translateY(12px) scale(.4); } 40% { opacity: 1; } 100% { opacity: 0; transform: translateY(-20px) scale(1.3); } }
    @media (prefers-reduced-motion: reduce) { .attendance-success-panel, .attendance-success-tree img, .attendance-success-spark { animation: none !important; } }
</style>
