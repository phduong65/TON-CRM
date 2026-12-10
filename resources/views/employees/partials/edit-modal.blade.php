@canany(['edit-employees', 'edit-hr-profiles'])
@foreach($employees as $employee)
@include('employees.partials.form-modal', ['modalId' => 'profile-'.$employee->id, 'modalTitle' => 'Cập nhật hồ sơ · '.$employee->name])
@endforeach
@endcanany
