@can('create-employees')
@include('employees.partials.form-modal', ['employee' => new \App\Models\Employee(['is_active' => true]), 'modalId' => 'createEmployeeModal', 'modalTitle' => 'Thêm Hồ sơ Nhân Sự'])
@endcan
