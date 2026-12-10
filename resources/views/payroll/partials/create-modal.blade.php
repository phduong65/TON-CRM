@php($modalId = 'create-payroll-period')
@php($isOld = old('_modal') === $modalId)
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Tạo bảng lương tháng'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll.store') }}" class="pcrm-modal-body space-y-4" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh</label>
            <select class="form-input" id="{{ $modalId }}-branch" name="branch_id" required><option value="">— Chọn chi nhánh —</option>@foreach($creatableBranches as $b)<option value="{{ $b->id }}" @selected($isOld && (string) old('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="form-label" for="{{ $modalId }}-month">Tháng</label>
            <input class="form-input" type="month" id="{{ $modalId }}-month" name="month" required value="{{ $isOld ? old('month') : today()->format('Y-m') }}"></div>
    </div>
    <p class="text-xs text-slate-500">Chỉ lập được khi cơ cấu nhân sự của tháng đó đã được duyệt. Sau khi tạo, bấm Tính lương để tính từ cơ cấu, chấm công và tham số.</p>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Tạo bảng lương</button></footer>
@include('hr.partials.modal-end')
