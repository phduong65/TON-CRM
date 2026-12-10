<script>
    let quickAttendanceReloadTimer;

    function quickAttendanceSetLoading(button, loading, type) {
        if (!button) return;
        const card = button.closest('[data-attendance-card]');
        const feedback = card?.querySelector('[data-mobile-attendance-feedback] span');
        if (loading) {
            card?.classList.remove('is-checkin-success', 'is-checkout-success');
            card?.classList.add(type === 'check-in' ? 'is-checking-in' : 'is-checking-out');
            if (feedback) feedback.textContent = type === 'check-in' ? 'Đang ghi nhận vào ca...' : 'Đang hoàn tất ca làm...';
            button.dataset.originalHtml = button.innerHTML;
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.classList.add('opacity-70', 'cursor-wait');
            button.innerHTML = '<span class="inline-flex items-center gap-2"><i class="bi bi-arrow-repeat animate-spin" aria-hidden="true"></i>' + (type === 'check-in' ? 'Đang check-in...' : 'Đang check-out...') + '</span>';
        } else {
            card?.classList.remove('is-checking-in', 'is-checking-out');
            if (feedback) feedback.textContent = 'Huy hiệu đồng hành cùng bạn';
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.classList.remove('opacity-70', 'cursor-wait', 'cursor-not-allowed');
            if (button.dataset.originalHtml) button.innerHTML = button.dataset.originalHtml;
        }
    }

    function quickAttendanceCelebrate(type, response) {
        const modal = document.getElementById('quickAttendanceSuccessModal');
        const modalImage = document.getElementById('quickAttendanceSuccessImage');
        const cardImage = document.querySelector('[data-attendance-tree-image]');
        const tree = response.attendance_tree;
        const rankKeys = ['rookie', 'regular', 'pro', 'master', 'legend'];
        const card = document.querySelector('[data-attendance-card]');
        const rankKey = rankKeys.includes(tree?.rank_key) ? tree.rank_key : (card?.dataset.attendanceRank || modal.dataset.attendanceRank || 'rookie');
        card?.classList.remove('is-checking-in', 'is-checking-out');
        card?.classList.add(type === 'check-in' ? 'is-checkin-success' : 'is-checkout-success');
        if (card) card.dataset.attendanceRank = rankKey;
        const feedback = card?.querySelector('[data-mobile-attendance-feedback] span');
        if (feedback) feedback.textContent = type === 'check-in' ? 'Vào ca rồi! Huy hiệu đang tỏa sáng ✨' : 'Hoàn thành ca! Hẹn bạn ngày mai ✨';
        const mobileCrest = card?.querySelector('[data-mobile-attendance-crest]');
        if (mobileCrest && tree?.rank_image_url) mobileCrest.src = tree.rank_image_url;
        const mobileRankName = card?.querySelector('[data-mobile-attendance-rank-name]');
        if (mobileRankName && tree?.rank_name) mobileRankName.textContent = tree.rank_name;
        document.querySelectorAll('.attendance-crest-trigger').forEach(button => {
            if (tree?.rank_name) button.setAttribute('aria-label', 'Xem lớn huy hiệu ' + tree.rank_name);
            const crest = button.querySelector('img');
            if (crest && tree?.rank_image_url) crest.src = tree.rank_image_url;
        });
        document.querySelectorAll('.attendance-rank-frame').forEach(frame => {
            rankKeys.forEach(key => frame.classList.remove('attendance-rank-frame--' + key));
            frame.classList.add('attendance-rank-frame--' + rankKey);
            const name = frame.querySelector('.attendance-rank-frame__name');
            if (name && tree?.rank_name) name.textContent = tree.rank_name;
        });
        const mobileRankIcon = card?.querySelector('[data-mobile-attendance-rank-icon]');
        if (mobileRankIcon) mobileRankIcon.className = 'bi ' + ({rookie:'bi-stars',regular:'bi-flower1',pro:'bi-lightning-charge-fill',master:'bi-shield-fill-check',legend:'bi-gem'}[rankKey]);
        modal.dataset.attendanceRank = rankKey;
        modal.dataset.attendanceAction = type;
        const modalRankImage = document.getElementById('quickAttendanceSuccessRankImage');
        if (modalRankImage && tree?.rank_image_url) modalRankImage.src = tree.rank_image_url;
        const modalRankName = document.getElementById('quickAttendanceSuccessRankName');
        if (modalRankName && tree?.rank_name) modalRankName.textContent = tree.rank_name;
        const previousImage = cardImage?.src || modalImage.src;
        const treeContainer = modal.querySelector('.attendance-success-tree');
        const isLate = tree?.stage === 'wilted';
        const title = type === 'check-in' ? 'Check-in thành công!' : 'Check-out thành công!';
        const message = isLate
            ? 'Hôm nay bạn đi trễ: chuỗi bắt đầu lại và rank trừ 10 điểm tích luỹ. Lần check-in đúng giờ tiếp theo, nhân vật sẽ lớn lên từ giai đoạn đầu.'
            : type === 'check-in'
                ? 'Bạn nhận 10 điểm rank tích luỹ và thêm 1 ngày vào chuỗi. Nhân vật đang lớn lên!'
                : 'Bạn đã hoàn tất ca làm. Hãy tiếp tục check-in đúng giờ để tích điểm!';

        document.getElementById('quickAttendanceSuccessTitle').textContent = title;
        document.getElementById('quickAttendanceSuccessMessage').textContent = message + (response.device_changed ? ' Lưu ý: bạn đã check-out bằng thiết bị khác.' : '');
        document.getElementById('quickAttendanceSuccessCount').textContent = tree ? tree.rank_points + ' điểm rank · ' + tree.count + ' ngày trong chuỗi tháng ' + tree.month : '';
        modalImage.src = previousImage;
        treeContainer.classList.remove('is-growing', 'is-wilting', 'is-completing');
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        window.setTimeout(() => {
            if (tree?.image_url) {
                const showcaseCard = document.querySelector('.attendance-tree-card');
                if (showcaseCard) {
                    showcaseCard.dataset.attendanceStage = tree.stage;
                    showcaseCard.dataset.attendanceRank = rankKey;
                }
                modalImage.src = tree.image_url;
                if (cardImage) cardImage.src = tree.image_url;
                const cardCount = document.querySelector('[data-attendance-tree-count]');
                if (cardCount) cardCount.textContent = tree.count;
                const cardStatus = document.querySelector('[data-attendance-tree-status]');
                if (cardStatus) cardStatus.textContent = tree.stage_label;
                const cardQuote = document.querySelector('[data-attendance-tree-quote]');
                if (cardQuote) cardQuote.textContent = tree.quote;
                const cardPercent = document.querySelector('[data-attendance-tree-percent]');
                if (cardPercent) cardPercent.textContent = tree.progress_percent + '%';
                const cardMilestone = document.querySelector('[data-attendance-tree-milestone]');
                if (cardMilestone) cardMilestone.textContent = isLate
                    ? 'Check-in đúng giờ để bắt đầu lại'
                    : tree.next_milestone ? tree.count + '/' + tree.next_milestone + ' ngày đúng giờ' : '21/21 ngày đúng giờ';
                const cardProgress = document.querySelector('[data-attendance-tree-progress]');
                if (cardProgress) cardProgress.setAttribute('aria-valuenow', tree.progress_percent);
                const cardProgressFill = document.querySelector('[data-attendance-tree-progress-fill]');
                if (cardProgressFill) cardProgressFill.style.width = tree.progress_percent + '%';
                const rankImage = document.querySelector('[data-attendance-rank-image]');
                if (rankImage) {
                    rankImage.classList.toggle('hidden', !tree.rank_image_url);
                    if (tree.rank_image_url) rankImage.src = tree.rank_image_url;
                }
                const rankName = document.querySelector('[data-attendance-rank-name]');
                if (rankName) rankName.textContent = tree.rank_name;
                const rankScore = document.querySelector('[data-attendance-rank-score]');
                if (rankScore) rankScore.textContent = tree.rank_points;
                const rankNext = document.querySelector('[data-attendance-rank-next]');
                if (rankNext) rankNext.textContent = tree.next_rank_name
                    ? 'Còn ' + tree.rank_points_to_next + ' điểm đến ' + tree.next_rank_name : 'Đã đạt rank cao nhất';
                const rankProgressLabel = document.querySelector('[data-attendance-rank-progress-label]');
                if (rankProgressLabel) rankProgressLabel.textContent = tree.next_rank_name ? 'Tiến độ đến rank tiếp theo' : 'Đã đạt hạng cao nhất';
                const rankRatio = document.querySelector('[data-attendance-rank-ratio]');
                if (rankRatio) rankRatio.textContent = tree.rank_target_points
                    ? tree.rank_points + ' / ' + tree.rank_target_points + ' điểm' : '100%';
                const rankProgress = document.querySelector('[data-attendance-rank-progress]');
                if (rankProgress) rankProgress.setAttribute('aria-valuenow', tree.rank_progress_percent);
                const rankProgressFill = document.querySelector('[data-attendance-rank-progress-fill]');
                if (rankProgressFill) rankProgressFill.style.width = tree.rank_progress_percent + '%';
            }
            treeContainer.classList.add(isLate ? 'is-wilting' : type === 'check-out' ? 'is-completing' : 'is-growing');
        }, 550);

        document.getElementById('quickAttendanceSuccessContinue').focus();
        window.clearTimeout(quickAttendanceReloadTimer);
        quickAttendanceReloadTimer = window.setTimeout(() => window.location.reload(), 3800);
    }
</script>
