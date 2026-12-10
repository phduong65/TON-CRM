{{-- Biểu mẫu trả lời gọn nằm ngay dưới câu hỏi (biến $q). --}}
<form method="POST" action="{{ route('payslip-questions.answer', $q) }}" class="mt-2 space-y-2">
    @csrf
    <label class="form-label" for="answer-{{ $q->id }}">Câu trả lời</label>
    <textarea class="form-input" id="answer-{{ $q->id }}" name="answer" rows="3" maxlength="1000" required></textarea>
    @error('answer')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
    <button class="btn-primary" type="submit">Gửi trả lời</button>
</form>
