<dialog id="dashboardRankDialog" class="attendance-showcase-dialog" data-showcase-kind="rank" data-showcase-rank="{{ $tree['rank_key'] }}" aria-labelledby="dashboardRankTitle" aria-describedby="dashboardRankDescription">
    <div class="attendance-showcase-panel pcrm-modal-panel">
        <header class="pcrm-modal-header" data-modal-header>
            <div>
                <p class="attendance-showcase-eyebrow">Huy hiệu chấm công</p>
                <h2 class="attendance-showcase-title" id="dashboardRankTitle">{{ $tree['rank_name'] }}</h2>
            </div>
            <button type="button" class="pcrm-dialog-close" data-rank-close aria-label="Đóng"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>
        <div class="pcrm-modal-body" data-modal-body>
            <div class="attendance-showcase-stage">
                <img src="{{ asset($tree['rank_image']) }}" alt="Huy hiệu {{ $tree['rank_name'] }}">
            </div>
            <p class="attendance-showcase-metric">{{ $tree['rank_points'] }} điểm tích luỹ</p>
            <p class="attendance-showcase-description" id="dashboardRankDescription">{{ $tree['next_rank_name'] ? 'Còn ' . $tree['rank_points_to_next'] . ' điểm đến ' . $tree['next_rank_name'] : 'Đã đạt hạng cao nhất' }}</p>
            <p class="attendance-showcase-progress-label">{{ $tree['rank_target_points'] ? $tree['rank_points'] . ' / ' . $tree['rank_target_points'] . ' điểm' : '100%' }}</p>
            <div class="attendance-showcase-progress" role="progressbar" aria-label="Tiến độ điểm đến hạng tiếp theo" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $tree['rank_progress_percent'] }}"><span style="width: {{ $tree['rank_progress_percent'] }}%"></span></div>
        </div>
        <footer class="pcrm-modal-footer" data-modal-footer>
            <p class="attendance-showcase-hint">Nhấn Esc hoặc bên ngoài để đóng</p>
            <button type="button" class="btn-secondary" data-rank-close>Đóng</button>
        </footer>
    </div>
</dialog>
@push('scripts')
    <script>
        (() => {
            const dialog = document.getElementById('dashboardRankDialog');
            if (!dialog) return;
            document.querySelectorAll('.attendance-crest-trigger').forEach(button => {
                button.addEventListener('click', () => {
                    if (!dialog.open) dialog.showModal();
                });
            });
            dialog.querySelectorAll('[data-rank-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
            dialog.addEventListener('click', event => {
                if (event.target === dialog) dialog.close();
            });
        })();
    </script>
@endpush
