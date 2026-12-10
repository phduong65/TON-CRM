@php
    $modalId = 'start-onboarding';
    $isOld = old('_modal') === $modalId;
    $oldEmployee = $isOld ? $prepare->firstWhere('id', (int) old('employee_id')) : null;
@endphp
@include('hr.partials.modal-start', ['modalId' => $modalId, 'modalTitle' => 'Bắt đầu hành trình hội nhập'])
<div class="pcrm-modal-body" data-modal-body>
    <form id="{{ $modalId }}-form" method="POST" action="{{ route('onboarding.store') }}" class="space-y-4">
        @csrf<input type="hidden" name="_modal" value="{{ $modalId }}"><input type="hidden" name="employee_id" value="{{ $isOld ? old('employee_id') : '' }}">
        @include('hr.partials.errors', ['modalId' => $modalId])
        <p class="text-sm">Nhân viên: <strong id="{{ $modalId }}-employee">{{ $oldEmployee ? $oldEmployee->name.' ('.$oldEmployee->code.')' : '' }}</strong></p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="form-label" for="{{ $modalId }}-template">Mẫu hành trình</label>
                <select class="form-input" id="{{ $modalId }}-template" name="template_id" required>@foreach($templates as $t)<option value="{{ $t->id }}" @selected((string) ($isOld ? old('template_id') : '') === (string) $t->id)>{{ $t->name }}</option>@endforeach</select></div>
            <div><label class="form-label" for="{{ $modalId }}-date">Ngày đi làm</label><input class="form-input" type="date" id="{{ $modalId }}-date" name="start_date" required value="{{ $isOld ? old('start_date') : today()->toDateString() }}"></div>
        </div>
        <p class="text-xs text-slate-500">Để trống người phụ trách để hệ thống chọn mặc định (bạn là người phụ trách nhân sự; trưởng bộ phận theo phòng ban của nhân viên). Có thể đổi sau.</p>
        @include('onboarding.partials.owner-fields', ['modalId' => $modalId, 'values' => $isOld ? old() : []])
    </form>
</div>
<footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Huỷ</button><button class="btn-primary" type="submit" form="{{ $modalId }}-form">Bắt đầu hội nhập</button></footer>
@include('hr.partials.modal-end')
