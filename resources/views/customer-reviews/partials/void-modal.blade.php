<x-modal id="voidReviewModal" title="Huỷ đánh giá {{ $review->reference_code }}" sub="Thu hồi mọi phiếu phạt/thưởng tự động và hoàn điểm" icon="bi-x-circle"
         :action="route('customer-reviews.void', $review)" submit="Xác nhận huỷ">
    <div class="space-y-3">
        <div>
            <label for="voidReviewReason" class="form-label">Lý do huỷ <span class="text-red-500">*</span></label>
            <textarea id="voidReviewReason" name="reason" rows="3" maxlength="500" required class="form-input" aria-describedby="voidReviewNote">{{ old('_modal') === 'voidReviewModal' ? old('reason') : '' }}</textarea>
            @if(old('_modal') === 'voidReviewModal') @error('reason') <p class="form-error">{{ $message }}</p> @enderror @endif
        </div>
        <p id="voidReviewNote" class="text-xs text-slate-500 dark:text-slate-400">
            Lưu ý: số điểm "đã dùng trong ngày" (trần phạt/thưởng theo ngày) chỉ tăng — huỷ đánh giá sẽ hoàn điểm cho nhân viên nhưng không trả lại hạn mức trong ngày.
            Không thể huỷ lần thứ hai.
        </p>
    </div>
</x-modal>
