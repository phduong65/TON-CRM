@php($modalId = 'ask-payslip-question')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Hỏi về phiếu lương'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('my-payslips.ask', $payslip) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <div><label class="form-label" for="{{ $modalId }}-body">Câu hỏi của bạn</label>
        <textarea class="form-input" id="{{ $modalId }}-body" name="body" rows="4" maxlength="1000" required>{{ old('_modal') === $modalId ? old('body') : '' }}</textarea></div>
    <p class="text-xs text-slate-500">Câu hỏi được gửi tới bộ phận nhân sự của chi nhánh. Không chia sẻ mật khẩu hay thông tin nhạy cảm.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Gửi câu hỏi</button></footer>
@include('hr.partials.modal-end')
