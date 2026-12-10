{{-- Modal "Tạo khiếu nại": nhân viên chọn phiếu phạt của CHÍNH mình. $eligiblePenalties, $prefillPenaltyId do AppealsController@index truyền vào. --}}
<div id="createAppealModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-2 sm:p-4"
     onclick="if(event.target===this)closeModal('createAppealModal')">
    <div class="pcrm-dialog max-w-md" role="dialog" aria-modal="true" aria-labelledby="createAppealTitle">
        <div class="pcrm-dialog-head">
            <span class="pcrm-dialog-icon bg-[#E9EEFF] text-[#12296A] dark:bg-[#12296A]/20 dark:text-[#809ff9]" aria-hidden="true"><i class="bi bi-chat-left-text"></i></span>
            <div class="min-w-0 flex-1">
                <h3 id="createAppealTitle" class="pcrm-dialog-title">Tạo khiếu nại</h3>
                <p class="pcrm-dialog-sub">Chọn phiếu phạt bạn không đồng ý — quản lý sẽ xem xét và phản hồi</p>
            </div>
            <button type="button" onclick="closeModal('createAppealModal')" class="pcrm-dialog-close" aria-label="Đóng"><i class="bi bi-x-lg"></i></button>
        </div>
        <form id="createAppealForm" method="POST" action="{{ route('appeals.store') }}" class="pcrm-dialog-form">
            @csrf
            <input type="hidden" name="_modal" value="createAppealModal">
            <div class="pcrm-dialog-body">
                @if ($errors->has('penalty_id') || $errors->has('reason'))
                    <p class="pcrm-callout pcrm-callout-warning" role="alert">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span>{{ $errors->first('penalty_id') ?: $errors->first('reason') }}</span>
                    </p>
                @endif

                @if ($eligiblePenalties->isEmpty())
                    <p class="text-sm text-slate-500 dark:text-slate-400">Bạn không có phiếu phạt nào có thể khiếu nại (chỉ phiếu đã duyệt, chưa thu hồi và chưa có khiếu nại đang chờ).</p>
                @else
                    <div>
                        <label for="createAppealPenalty" class="form-label">Phiếu phạt <span class="text-red-500">*</span></label>
                        <select id="createAppealPenalty" name="penalty_id" class="form-input" required>
                            <option value="">— Chọn phiếu phạt —</option>
                            @foreach ($eligiblePenalties as $p)
                                @php
                                    $isMain = $p->employee?->user_id === auth()->id();
                                    $myPoints = $isMain ? $p->total_points_deducted : ($p->members->first()?->points_deducted ?? 0);
                                @endphp
                                <option value="{{ $p->id }}" @selected((string) old('penalty_id', $prefillPenaltyId) === (string) $p->id)>
                                    {{ $p->code }} · {{ $p->violation?->name ?? 'Vi phạm nội bộ' }} · {{ $isMain ? 'Chính' : 'Liên đới' }} · -{{ number_format($myPoints) }} điểm
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="createAppealReason" class="form-label">Lý do khiếu nại <span class="text-red-500">*</span></label>
                        <textarea id="createAppealReason" name="reason" class="form-input" rows="4" required maxlength="1000"
                                  placeholder="Trình bày rõ lý do bạn không đồng ý với phiếu phạt này...">{{ old('reason') }}</textarea>
                        <p class="pcrm-help">Tối đa 1000 ký tự.</p>
                    </div>
                @endif
            </div>
            <div class="pcrm-dialog-foot justify-end">
                <div class="flex items-center gap-2">
                    <button type="button" onclick="closeModal('createAppealModal')" class="btn-secondary">Hủy</button>
                    @if ($eligiblePenalties->isNotEmpty())
                        <button type="submit" class="btn-primary"><i class="bi bi-send"></i> Gửi khiếu nại</button>
                    @endif
                </div>
            </div>
        </form>
    </div>
</div>
