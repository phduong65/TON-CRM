@php($modalId = 'verify-payroll-parameter')
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Xác nhận tham số theo luật'])
<form id="{{ $modalId }}-form" method="POST" action="#" class="pcrm-modal-body space-y-3" data-modal-body>
    @csrf
    <dl class="space-y-2 text-sm">
        <div><dt class="text-xs text-slate-500">Tham số</dt><dd class="font-semibold" id="{{ $modalId }}-label"></dd></div>
        <div><dt class="text-xs text-slate-500">Giá trị</dt><dd id="{{ $modalId }}-summary" class="tabular-nums"></dd></div>
        <div><dt class="text-xs text-slate-500">Hiệu lực từ · phạm vi</dt><dd><span id="{{ $modalId }}-from"></span> · <span id="{{ $modalId }}-scope"></span></dd></div>
        <div><dt class="text-xs text-slate-500">Căn cứ pháp lý</dt><dd id="{{ $modalId }}-basis"></dd></div>
        <div><dt class="text-xs text-slate-500">Người nhập</dt><dd id="{{ $modalId }}-creator"></dd></div>
    </dl>
    @if($separateVerifier)<p class="text-xs text-slate-500">Người xác nhận phải khác người đã nhập tham số.</p>@endif
    <label class="flex items-start gap-2 rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-900"><input type="checkbox" name="confirm" value="1" required class="mt-0.5">
        <span>Tôi đã đối chiếu giá trị với căn cứ pháp lý nêu trên và xác nhận giá trị này đúng.</span></label>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Xác nhận</button></footer>
@include('hr.partials.modal-end')
