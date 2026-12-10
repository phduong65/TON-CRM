@php($modalId = 'mark-paid-payout')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Đánh dấu đã chi'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payouts.mark-paid', $batch) }}" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <p class="text-sm">Xác nhận đã chi bảng <strong>{{ $batch->code }}</strong> cho {{ $batch->person_count }} người. Sau khi đánh dấu, bảng chi không còn huỷ được@if($batch->type === 'cash') và mọi người được ghi nhận là đã nhận tiền@endif. Khi mọi dòng lương của kỳ đều đã chi, bảng lương chuyển sang "Đã chi trả".</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Đã chi</button></footer>
@include('hr.partials.modal-end')
