@php
    $isCreate = ! $employee->exists;
    $values = $employee->hrProfile?->toArray() ?? [];
    if (auth()->user()->can('view-sensitive-employee-data') && $employee->hrProfile) {
        foreach (\App\Models\EmployeeProfile::SENSITIVE_FIELDS as $field) $values[$field] = $employee->hrProfile->$field;
    }
    $values['date_of_birth'] = $employee->hrProfile?->date_of_birth?->format('Y-m-d');
    $values['identity_issued_on'] = auth()->user()->can('view-sensitive-employee-data') ? $employee->hrProfile?->identity_issued_on?->format('Y-m-d') : null;
    $values = array_merge($values, $employee->only(['branch_id', 'team_id', 'position_id', 'name', 'phone', 'email', 'employment_type', 'code', 'is_office', 'is_active']));
    $values['employment_type'] = $values['employment_type'] ?: 'full_time';
    $values['joined_at'] = $employee->joined_at?->format('Y-m-d');
    if(old('_modal') === $modalId) $values = array_merge($values, old());
@endphp
@include('hr.partials.modal-start')
<form method="POST" action="{{ $isCreate ? route('employees.store') : route('employees.update', $employee) }}" class="pcrm-modal-form">
    @csrf @unless($isCreate) @method('PUT') @endunless<input type="hidden" name="_modal" value="{{ $modalId }}">
    <div class="pcrm-modal-body space-y-6" data-modal-body>
        @include('hr.partials.errors')
        @if(! $isCreate)<p class="text-sm text-slate-500">{{ $employee->code }} · {{ $employee->branch?->name }} · {{ $employee->is_active ? 'Đang làm việc' : 'Đã nghỉ việc' }}</p>@endif
        <fieldset class="space-y-4"><legend class="mb-3 font-bold">Thông tin công việc</legend>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div><label class="form-label" for="{{ $modalId }}-employment">Loại hình làm việc *</label><select class="form-input" id="{{ $modalId }}-employment" name="employment_type" required>@foreach(['full_time' => 'Toàn thời gian', 'part_time' => 'Bán thời gian', 'probation' => 'Thử việc', 'intern' => 'Thực tập'] as $value => $label)<option value="{{ $value }}" {{ ($values['employment_type'] ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
                @include('hr-profiles.partials.field', ['field' => 'joined_at', 'label' => 'Ngày vào làm', 'type' => 'date'])
                @include('hr-profiles.partials.field', ['field' => 'code', 'label' => 'Mã nhân viên *', 'required' => true])
                @foreach(['branch_id' => ['Chi nhánh *', $branches], 'team_id' => ['Đội nhóm *', $teams], 'position_id' => ['Chức danh', $positions]] as $field => $definition)
                    <div><label for="{{ $modalId }}-{{ $field }}" class="form-label">{{ $definition[0] }}</label><select id="{{ $modalId }}-{{ $field }}" name="{{ $field }}" class="form-input" {{ in_array($field, ['branch_id', 'team_id']) ? 'required' : '' }}><option value="">Chọn...</option>@foreach($definition[1] as $option)<option value="{{ $option->id }}" {{ (string)($values[$field] ?? '') === (string)$option->id ? 'selected' : '' }}>{{ $option->name }}</option>@endforeach</select></div>
                @endforeach
            </div>
        </fieldset>
        <fieldset><legend class="mb-4 font-bold">Thông tin cá nhân</legend><div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            @include('hr-profiles.partials.field', ['field' => 'name', 'label' => 'Họ và tên *', 'required' => true])
            <div><label class="form-label" for="{{ $modalId }}-gender">Giới tính</label><select class="form-input" name="gender" id="{{ $modalId }}-gender">@foreach(['' => 'Chưa khai báo', 'male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $value => $label)<option value="{{ $value }}" {{ ($values['gender'] ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
            @include('hr-profiles.partials.field', ['field' => 'date_of_birth', 'label' => 'Ngày sinh', 'type' => 'date'])
            @can('view-sensitive-employee-data')
                @include('hr-profiles.partials.field', ['field' => 'identity_number', 'label' => 'Số CCCD / giấy tờ định danh'])
                @include('hr-profiles.partials.field', ['field' => 'identity_issued_on', 'label' => 'Ngày cấp CCCD', 'type' => 'date'])
            @endcan
            @include('hr-profiles.partials.field', ['field' => 'ethnicity', 'label' => 'Dân tộc'])
            @include('hr-profiles.partials.field', ['field' => 'hometown', 'label' => 'Quê quán'])
            @include('hr-profiles.partials.field', ['field' => 'address', 'label' => 'Địa chỉ thường trú', 'wide' => true])
            @include('hr-profiles.partials.field', ['field' => 'phone', 'label' => 'Số điện thoại', 'type' => 'tel'])
            @include('hr-profiles.partials.field', ['field' => 'email', 'label' => 'Email công ty', 'type' => 'email', 'required' => $isCreate || (bool)$employee->user_id])
            @include('hr-profiles.partials.field', ['field' => 'education_level', 'label' => 'Trình độ học vấn'])
            <div><label class="form-label" for="{{ $modalId }}-marital">Tình trạng hôn nhân</label><select id="{{ $modalId }}-marital" name="marital_status" class="form-input">@foreach(['' => 'Chưa khai báo', 'single' => 'Độc thân', 'married' => 'Đã kết hôn', 'divorced' => 'Đã ly hôn', 'widowed' => 'Góa', 'other' => 'Khác'] as $value => $label)<option value="{{ $value }}" {{ ($values['marital_status'] ?? '') === $value ? 'selected' : '' }}>{{ $label }}</option>@endforeach</select></div>
        </div></fieldset>
        <fieldset><legend class="mb-4 font-bold">Gia đình, liên hệ khi cần thiết</legend><div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            @can('view-sensitive-employee-data')
                @include('hr-profiles.partials.field', ['field' => 'dependents_count', 'label' => 'Số người phụ thuộc (giảm trừ thuế)', 'type' => 'number'])
                @include('hr-profiles.partials.field', ['field' => 'young_children_count', 'label' => 'Số con từ 6 tuổi trở xuống', 'type' => 'number'])
                <div class="hidden sm:block" aria-hidden="true"></div>
            @endcan
            @include('hr-profiles.partials.field', ['field' => 'emergency_name', 'label' => 'Họ tên người thân liên hệ'])
            @include('hr-profiles.partials.field', ['field' => 'emergency_relationship', 'label' => 'Quan hệ'])
            @include('hr-profiles.partials.field', ['field' => 'emergency_phone', 'label' => 'SĐT người thân liên hệ', 'type' => 'tel'])
        </div></fieldset>
        @can('view-sensitive-employee-data')
        <fieldset><legend class="mb-4 font-bold">Bảo hiểm, thuế và ngân hàng</legend><div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            @include('hr-profiles.partials.field', ['field' => 'insurance_number', 'label' => 'Số sổ BHXH'])
            @include('hr-profiles.partials.field', ['field' => 'bank_name', 'label' => 'Ngân hàng'])
            @include('hr-profiles.partials.field', ['field' => 'bank_account', 'label' => 'Số tài khoản'])
            @include('hr-profiles.partials.field', ['field' => 'bank_account_holder', 'label' => 'Chủ tài khoản'])
            @include('hr-profiles.partials.field', ['field' => 'bank_branch', 'label' => 'Chi nhánh ngân hàng'])
            <div><label for="{{ $modalId }}-salary_payment_method" class="form-label">Hình thức nhận lương</label>
                <select id="{{ $modalId }}-salary_payment_method" name="salary_payment_method" class="form-input"><option value="">— Chưa chọn (tự theo số tài khoản) —</option>@foreach(\App\Models\EmployeeProfile::PAYMENT_METHODS as $k => $l)<option value="{{ $k }}" @selected(($values['salary_payment_method'] ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
            @include('hr-profiles.partials.field', ['field' => 'tax_number', 'label' => 'Mã số thuế'])
        </div></fieldset>
        @endcan
        <div class="flex flex-wrap gap-4 text-sm">
            <label class="flex items-center gap-2"><input type="hidden" name="is_office" value="0"><input type="checkbox" name="is_office" value="1" {{ !empty($values['is_office']) ? 'checked' : '' }}> Nhân viên văn phòng (áp dụng phép năm)</label>
        </div>
    </div>
    <footer class="pcrm-modal-footer" data-modal-footer>
        <div class="flex-1">@if(!$isCreate && $employee->is_active && auth()->user()->can('edit-hr-profiles'))<button type="button" class="btn-secondary text-red-700 dark:text-red-300" onclick="openModal('resign-{{ $employee->id }}')">Cho nghỉ việc…</button>@endif
            @if(!$isCreate && !$employee->is_active && auth()->user()->can('edit-hr-profiles'))<button type="button" class="btn-secondary text-emerald-700 dark:text-emerald-300" onclick="openModal('rehire-{{ $employee->id }}')">Cho đi làm lại…</button>@endif</div>
        <button type="button" class="btn-secondary" onclick="closeModal('{{ $modalId }}')">Hủy</button><button class="btn-primary" type="submit">{{ $isCreate ? 'Tạo hồ sơ' : 'Lưu thay đổi' }}</button>
    </footer>
</form>
@include('hr.partials.modal-end')
@if(!$isCreate && $employee->is_active && auth()->user()->can('edit-hr-profiles'))
@include('hr.partials.modal-start', ['modalId' => 'resign-'.$employee->id, 'modalTitle' => 'Xác nhận nghỉ việc · '.$employee->name])
<form method="POST" action="{{ route('hr-profiles.resign', $employee) }}" class="pcrm-modal-form">
    @csrf<input type="hidden" name="_modal" value="resign-{{ $employee->id }}">
    <div class="pcrm-modal-body space-y-4" data-modal-body>
        @include('hr.partials.errors', ['modalId' => 'resign-'.$employee->id])
        <p>Đánh dấu nghỉ việc có hiệu lực ngay, ngừng tài khoản đăng nhập và hủy các ca tương lai chưa chấm công. Hồ sơ và lịch sử được giữ lại.</p>
        <label class="form-label" for="resign-{{ $employee->id }}-reason">Lý do nghỉ việc *</label><textarea class="form-input" name="reason" id="resign-{{ $employee->id }}-reason" required maxlength="500">{{ old('_modal') === 'resign-'.$employee->id ? old('reason') : '' }}</textarea>
    </div>
    <footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('resign-{{ $employee->id }}')">Hủy</button><button type="submit" class="btn-danger">Xác nhận nghỉ việc</button></footer>
</form>
@include('hr.partials.modal-end')
@endif
@if(!$isCreate && !$employee->is_active && auth()->user()->can('edit-hr-profiles'))
@include('hr.partials.modal-start', ['modalId' => 'rehire-'.$employee->id, 'modalTitle' => 'Cho đi làm lại · '.$employee->name])
<form method="POST" action="{{ route('hr-profiles.rehire', $employee) }}" class="pcrm-modal-form">
    @csrf<input type="hidden" name="_modal" value="rehire-{{ $employee->id }}">
    <div class="pcrm-modal-body space-y-4" data-modal-body>
        @include('hr.partials.errors', ['modalId' => 'rehire-'.$employee->id])
        <p>Chuyển nhân viên về trạng thái đang làm, xoá ngày nghỉ việc{{ $employee->resigned_on ? ' ('.$employee->resigned_on->format('d/m/Y').')' : '' }}. Hồ sơ và lịch sử được giữ nguyên. Tài khoản đăng nhập và các ca đã hủy khi nghỉ việc <strong>không</strong> tự khôi phục.</p>
        <label class="form-label" for="rehire-{{ $employee->id }}-reason">Lý do đi làm lại *</label><textarea class="form-input" name="reason" id="rehire-{{ $employee->id }}-reason" required maxlength="500">{{ old('_modal') === 'rehire-'.$employee->id ? old('reason') : '' }}</textarea>
    </div>
    <footer class="pcrm-modal-footer" data-modal-footer><button type="button" class="btn-secondary" onclick="closeModal('rehire-{{ $employee->id }}')">Hủy</button><button type="submit" class="btn-primary">Xác nhận đi làm lại</button></footer>
</form>
@include('hr.partials.modal-end')
@endif
