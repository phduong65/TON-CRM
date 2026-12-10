<?php

namespace App\Services\Hr;

use App\Models\Employee;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Services\Hr\Accounts\StaffAccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PersonnelProfileService
{
    public const EMPLOYEE_FIELDS = ['code', 'name', 'email', 'phone', 'branch_id', 'team_id', 'position_id', 'joined_at', 'employment_type', 'is_office', 'is_active'];

    public const PROFILE_FIELDS = ['date_of_birth', 'gender', 'ethnicity', 'hometown', 'education_level', 'marital_status', 'address', 'emergency_name', 'emergency_relationship', 'emergency_phone', ...EmployeeProfile::SENSITIVE_FIELDS];

    public function saveProfile(Employee $employee, array $data): void
    {
        $profile = array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
        if (isset($profile['bank_account']) && is_string($profile['bank_account'])) {
            $profile['bank_account'] = preg_replace('/\s+/u', '', $profile['bank_account']);
        }
        if ($profile) {
            EmployeeProfile::updateOrCreate(['employee_id' => $employee->id], $profile);
        }
    }

    public function update(Employee $employee, array $data, User $actor): Employee
    {
        app(HrAccess::class)->employee($actor, $employee);
        abort_unless($actor->can('manage-hr-all-branches') ||
            ($actor->can('view-hr-team') && (int) $actor->employee?->branch_id === (int) $data['branch_id']), 403);

        return DB::transaction(function () use ($employee, $data, $actor) {
            $accounts = app(StaffAccountService::class);
            $account = $employee->user_id ? User::lockForUpdate()->find($employee->user_id) : null;
            $wasActive = (bool) Employee::whereKey($employee->id)->value('is_active');

            // Đổi email tài khoản = đổi nơi nhận link đặt lại mật khẩu → chặn chiếm tài khoản đặc quyền.
            $newEmail = mb_strtolower(trim((string) ($data['email'] ?? '')));
            $oldEmail = $account?->email;
            $emailChanged = $account && $newEmail !== '' && $newEmail !== mb_strtolower((string) $oldEmail);
            if ($emailChanged) {
                if ($accounts->isPrivilegedAccount($account) && ! $actor->can('manage-users')) {
                    throw ValidationException::withMessages(['email' => 'Không đủ quyền đổi email của tài khoản quản trị/người duyệt — cần quyền Quản lý người dùng.']);
                }
                if (User::whereRaw('LOWER(email) = ?', [$newEmail])->whereKeyNot($account->id)->exists()) {
                    throw ValidationException::withMessages(['email' => 'Email đã được dùng bởi một tài khoản khác.']);
                }
            }

            $record = app(EmployeeAssignmentService::class)->update($employee,
                array_intersect_key($data, array_flip(self::EMPLOYEE_FIELDS)),
                $data['reason'] ?? 'Cập nhật Hồ sơ Nhân Sự', $actor);
            $this->saveProfile($record, $data);
            if ($account) {
                $account->name = $record->name;
                if ($emailChanged) {
                    $account->email = $record->email;
                }
                // Chỉ khoá khi nghỉ việc (true→false); lưu hồ sơ không bao giờ tự mở lại tài khoản inactive/pending.
                if ($wasActive && ! $record->is_active && $account->status === 'active') {
                    $account->status = 'inactive';
                }
                $account->save();
                if (! $record->is_active) {
                    $account->tokens()->delete();
                }
                if ($emailChanged) {
                    $accounts->purgeTokens($oldEmail, $account->email);
                    $keep = $account->id === $actor->id && app()->bound('session.store') ? request()->session()->getId() : null;
                    $accounts->revokeSessions($account, $keep);
                    activity()->performedOn($account)->causedBy($actor)->inLog('staff_account')
                        ->withProperties(['old_email' => $oldEmail, 'new_email' => $account->email, 'employee_id' => $record->id])
                        ->log('changed_staff_account_email');
                }
            }
            activity()->performedOn($record)->causedBy($actor)
                ->withProperties(['changed_fields' => array_keys($data), 'reason' => $data['reason'] ?? null])
                ->log('updated_hr_profile');

            return $record;
        });
    }
}
