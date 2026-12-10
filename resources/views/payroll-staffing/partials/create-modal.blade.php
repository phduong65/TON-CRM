@php($modalId = 'create-staffing-sheet')
@php($isOld = old('_modal') === $modalId)
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Tạo cơ cấu nhân sự tháng'])
<form id="{{ $modalId }}-form" method="POST" action="{{ route('payroll-staffing.store') }}" class="pcrm-modal-body space-y-4" data-modal-body>
    @csrf<input type="hidden" name="_modal" value="{{ $modalId }}">@include('hr.partials.errors', ['modalId' => $modalId])
    <div class="grid gap-4 sm:grid-cols-2">
        <div><label class="form-label" for="{{ $modalId }}-branch">Chi nhánh</label>
            <select class="form-input" id="{{ $modalId }}-branch" name="branch_id" required><option value="">— Chọn chi nhánh —</option>@foreach($creatableBranches as $b)<option value="{{ $b->id }}" @selected($isOld && (string) old('branch_id') === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="form-label" for="{{ $modalId }}-month">Tháng</label>
            <input class="form-input" type="month" id="{{ $modalId }}-month" name="period_month" required value="{{ $isOld ? old('period_month', substr((string) old('period_start'), 0, 7)) : today()->format('Y-m') }}"></div>
        <div class="sm:col-span-2"><label class="form-label" for="{{ $modalId }}-source">Nguồn dữ liệu</label>
            <select class="form-input" id="{{ $modalId }}-source" name="source" required>@foreach(\App\Models\PayrollStaffingSheet::SOURCES as $k => $label)<option value="{{ $k }}" @selected($isOld && old('source') === $k)>{{ $label }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">Từ hợp đồng: lấy lương và phụ cấp ghi trong hợp đồng hiệu lực của tháng. Sao chép tháng trước: dùng lại bản đã duyệt của tháng liền trước, tự thêm nhân viên mới và bỏ người đã nghỉ.</p></div>
    </div>
</form>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Tạo cơ cấu</button></footer>
@include('hr.partials.modal-end')
