{{-- Bốn ô người phụ trách. Cần $ownerUsers, $buddyOptions, $modalId; $values = giá trị đang chọn. --}}
<div class="grid gap-4 sm:grid-cols-2">
    @foreach(['hr_owner_user_id' => 'Phụ trách nhân sự', 'manager_user_id' => 'Trưởng bộ phận', 'it_owner_user_id' => 'Phụ trách thiết bị, tài khoản'] as $field => $label)
    <div><label class="form-label" for="{{ $modalId }}-{{ $field }}">{{ $label }}</label>
        <select class="form-input" id="{{ $modalId }}-{{ $field }}" name="{{ $field }}"><option value="">{{ $modalId === 'start-onboarding' ? 'Mặc định' : 'Chưa chọn' }}</option>@foreach($ownerUsers as $u)<option value="{{ $u->id }}" @selected((string) ($values[$field] ?? '') === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
    @endforeach
    <div><label class="form-label" for="{{ $modalId }}-buddy_employee_id">Người đồng hành</label>
        <select class="form-input" id="{{ $modalId }}-buddy_employee_id" name="buddy_employee_id"><option value="">Chưa chọn</option>@foreach($buddyOptions as $b)<option value="{{ $b->id }}" @selected((string) ($values['buddy_employee_id'] ?? '') === (string) $b->id)>{{ $b->name }} ({{ $b->code }})</option>@endforeach</select></div>
</div>
