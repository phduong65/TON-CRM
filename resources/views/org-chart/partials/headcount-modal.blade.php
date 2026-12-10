<div id="headcountModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('headcountModal')">
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-2xl w-full max-w-sm">
        <div class="flex items-center justify-between px-4 sm:px-6 py-3 sm:py-4 border-b border-slate-200 dark:border-slate-700">
            <h3 class="font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                <i class="bi bi-people text-pcrm-600" aria-hidden="true"></i> Định biên phòng ban
            </h3>
            <button type="button" aria-label="Đóng" onclick="closeModal('headcountModal')" class="w-7 h-7 flex items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-700">
                <i class="bi bi-x-lg text-sm" aria-hidden="true"></i>
            </button>
        </div>
        <form id="headcountForm" method="POST" class="px-4 sm:px-6 py-4 sm:py-5 space-y-4">
            @csrf @method('PUT')
            <input type="hidden" name="_modal" value="headcountModal">
            <input type="hidden" name="_action" value="{{ old('_action') }}">
            <input type="hidden" name="_team_name" value="{{ old('_team_name') }}">
            <p class="text-sm text-slate-600 dark:text-slate-300">Phòng ban: <strong id="headcountTeamName"></strong></p>
            <div>
                <label for="headcountQuota" class="form-label">Định biên (số nhân sự tối đa) <span class="text-red-500">*</span></label>
                <input type="number" id="headcountQuota" name="headcount_quota" min="0" max="9999" class="form-input" required>
                <p class="text-[11px] text-slate-400 mt-1">Nhập 0 nếu không đặt định biên (không bao giờ tính là vượt).</p>
                @error('headcount_quota') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-slate-200 dark:border-slate-700">
                <button type="button" onclick="closeModal('headcountModal')" class="btn-secondary">Hủy</button>
                <button type="submit" class="btn-primary"><i class="bi bi-floppy" aria-hidden="true"></i> Lưu</button>
            </div>
        </form>
    </div>
</div>
