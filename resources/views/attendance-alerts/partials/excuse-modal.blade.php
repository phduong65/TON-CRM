<div id="excuseAlertModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('excuseAlertModal')">
    <div class="pcrm-dialog max-w-md" role="dialog" aria-modal="true" aria-labelledby="excuseAlertTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon bg-[#e9eeff] text-[#2f55e7] dark:bg-[#2f55e7]/20 dark:text-[#809ff9]" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
            <div class="min-w-0 flex-1">
                <h3 id="excuseAlertTitle" class="pcrm-dialog-title">Miễn cảnh báo chấm công</h3>
                <p class="pcrm-dialog-sub">Xác nhận nhân viên không cần bổ sung log</p>
            </div>
            <button type="button" onclick="closeModal('excuseAlertModal')" class="pcrm-dialog-close" aria-label="Đóng"><i class="bi bi-x-lg"></i></button>
        </div>

        <form id="excuseAlertForm" method="POST" action="" class="pcrm-dialog-form">
            @csrf
            <div class="pcrm-dialog-body">
                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                    <dt class="text-slate-500 dark:text-slate-400">Nhân viên</dt>
                    <dd id="excuseEmployeeName" class="font-medium text-slate-900 dark:text-white"></dd>
                    <dt class="text-slate-500 dark:text-slate-400">Ca làm việc</dt>
                    <dd id="excuseShiftInfo" class="text-slate-700 dark:text-slate-200"></dd>
                    <dt class="text-slate-500 dark:text-slate-400">Loại cảnh báo</dt>
                    <dd id="excuseAlertInfo" class="font-medium text-amber-600 dark:text-amber-400"></dd>
                </dl>

                <div>
                    <label for="excuseResolutionNote" class="form-label">Lý do miễn cảnh báo <span class="text-red-500">*</span></label>
                    <textarea id="excuseResolutionNote" name="resolution_note" required rows="3" maxlength="500" class="form-input"
                        placeholder="Ghi rõ lý do miễn (VD: đi công tác ngoài nhà hàng được duyệt trước, thiết bị hỏng, ...)"></textarea>
                </div>
            </div>
            <div class="pcrm-dialog-foot">
                <div class="ml-auto flex items-center gap-2">
                    <button type="button" onclick="closeModal('excuseAlertModal')" class="btn-secondary">Huỷ</button>
                    <button type="submit" class="btn-primary"><i class="bi bi-check2"></i> Xác nhận miễn</button>
                </div>
            </div>
        </form>
    </div>
</div>
