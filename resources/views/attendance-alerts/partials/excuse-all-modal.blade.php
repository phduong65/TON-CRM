<div id="excuseAllModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('excuseAllModal')">
    <div class="pcrm-dialog max-w-md" role="dialog" aria-modal="true" aria-labelledby="excuseAllTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon bg-[#e9eeff] text-[#2f55e7] dark:bg-[#2f55e7]/20 dark:text-[#809ff9]" aria-hidden="true"><i class="bi bi-check2-all"></i></span>
            <div class="min-w-0 flex-1">
                <h3 id="excuseAllTitle" class="pcrm-dialog-title">Miễn tất cả cảnh báo</h3>
                <p class="pcrm-dialog-sub">Mở khoá chấm công cho mọi nhân viên trong danh sách đang lọc</p>
            </div>
            <button type="button" onclick="closeModal('excuseAllModal')" class="pcrm-dialog-close" aria-label="Đóng"><i class="bi bi-x-lg"></i></button>
        </div>

        <form method="POST" action="{{ route('attendance-alerts.excuse-all') }}" class="pcrm-dialog-form">
            @csrf
            @foreach(request()->only(['branch_id', 'team_id', 'alert_type', 'date_from', 'date_to', 'search']) as $key => $value)
                @if(filled($value))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach

            <div class="pcrm-dialog-body">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Sẽ miễn <strong class="text-slate-900 dark:text-white">{{ $unresolvedCount }}</strong> cảnh báo chưa xử lý khớp bộ lọc hiện tại.
                </p>

                <div>
                    <label for="excuseAllNote" class="form-label">Lý do <span class="text-red-500">*</span></label>
                    <textarea id="excuseAllNote" name="resolution_note" required rows="3" maxlength="500" class="form-input"></textarea>
                </div>
            </div>
            <div class="pcrm-dialog-foot">
                <div class="ml-auto flex items-center gap-2">
                    <button type="button" onclick="closeModal('excuseAllModal')" class="btn-secondary">Huỷ</button>
                    <button type="submit" class="btn-primary"><i class="bi bi-check2-all"></i> Xác nhận miễn tất cả</button>
                </div>
            </div>
        </form>
    </div>
</div>
