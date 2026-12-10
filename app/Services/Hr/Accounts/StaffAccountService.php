<?php

namespace App\Services\Hr\Accounts;

use App\Mail\StaffAccountInvitationMail;
use App\Models\Employee;
use App\Models\User;
use App\Services\Hr\Onboarding\OnboardingService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/** Vòng đời tài khoản đăng nhập của nhân viên: cấp hàng loạt, gửi lại link mời, khóa/mở khóa, thu hồi phiên. */
class StaffAccountService
{
    /** Vai trò được phép cấp tại trang này; vai trò cao hơn phải gán qua Quản lý người dùng (manage-users). */
    public const ASSIGNABLE_ROLES = ['staff', 'team_leader'];

    public const MAX_BATCH = 100;

    /** key => [nhãn, class badge]. */
    public const STATES = [
        'none' => ['Chưa cấp', 'badge-neutral'],
        'invited' => ['Chờ kích hoạt', 'badge-warning'],
        'never' => ['Chưa ghi nhận đăng nhập', 'badge-info'],
        'active' => ['Đang dùng', 'badge-success'],
        'locked' => ['Đã khóa', 'badge-danger'],
        'resigned_open' => ['Nghỉ việc còn mở tài khoản', 'badge-danger'],
        'pending' => ['Chờ duyệt đăng ký', 'badge-warning'],
    ];

    /** Cùng logic với statusOf() nhưng ở SQL (cần JOIN users) — dùng cho đếm và lọc. */
    public const STATE_SQL = "CASE
        WHEN employees.user_id IS NULL OR users.id IS NULL THEN 'none'
        WHEN users.status = 'pending' THEN 'pending'
        WHEN users.status <> 'active' THEN 'locked'
        WHEN employees.is_active = 0 THEN 'resigned_open'
        WHEN users.must_change_password = 1 AND users.password_set_at IS NULL THEN 'invited'
        WHEN users.last_login_at IS NULL THEN 'never'
        ELSE 'active' END";

    /** Trạng thái tính từ dữ liệu đã nạp ($employee->user phải được nạp trước để không phát sinh query). */
    public function statusOf(Employee $employee): string
    {
        $user = $employee->user;
        if (! $employee->user_id || ! $user) {
            return 'none';
        }
        if ($user->status === 'pending') {
            return 'pending';
        }
        if ($user->status !== 'active') {
            return 'locked';
        }
        if (! $employee->is_active) {
            return 'resigned_open';
        }
        if ($user->must_change_password && ! $user->password_set_at) {
            return 'invited';
        }

        return $user->last_login_at ? 'active' : 'never';
    }

    /**
     * Cấp tài khoản hàng loạt. Mỗi nhân viên một transaction riêng (khoá Employee) nên chạy lại không tạo trùng.
     *
     * @param  Collection<int, Employee>  $employees
     * @return array{created: int, skipped: list<array{employee: Employee, reason: string}>, mail_failed: int}
     */
    public function provision(User $actor, Collection $employees, string $role = 'staff'): array
    {
        if (! in_array($role, self::ASSIGNABLE_ROLES, true)) {
            throw new AccountActionException('Chỉ được cấp vai trò Nhân viên hoặc Trưởng nhóm tại đây. Vai trò cao hơn cần gán trong Quản lý người dùng.');
        }
        if (! Role::where('name', $role)->where('guard_name', 'web')->exists()) {
            throw new AccountActionException('Vai trò "'.$role.'" chưa tồn tại trong hệ thống.');
        }
        $employees = $employees->unique('id')->values();
        if ($employees->count() > self::MAX_BATCH) {
            throw new AccountActionException('Mỗi lần chỉ cấp tối đa '.self::MAX_BATCH.' tài khoản.');
        }

        $created = [];
        $skipped = [];
        foreach ($employees as $employee) {
            try {
                [$user, $reason] = DB::transaction(fn () => $this->provisionOne($actor, $employee, $role));
            } catch (\Throwable $e) {
                Log::error('Cấp tài khoản nhân viên thất bại', ['employee_id' => $employee->id, 'error' => $e->getMessage()]);
                [$user, $reason] = [null, 'Không tạo được tài khoản (lỗi dữ liệu), vui lòng thử lại.'];
            }
            if ($user) {
                $created[] = $user;
            } else {
                $skipped[] = ['employee' => $employee, 'reason' => $reason];
            }
        }

        // Gửi mail mời SAU khi các transaction đã commit.
        $mailFailed = 0;
        foreach ($created as $user) {
            if (! $this->sendInvitation($user)) {
                $mailFailed++;
            }
        }

        return ['created' => count($created), 'skipped' => $skipped, 'mail_failed' => $mailFailed];
    }

    /** @return array{0: ?User, 1: ?string} [user mới, lý do bỏ qua] */
    private function provisionOne(User $actor, Employee $employee, string $role): array
    {
        $locked = Employee::lockForUpdate()->find($employee->id);
        if (! $locked) {
            return [null, 'Nhân viên không còn tồn tại.'];
        }
        if ($locked->user_id) {
            return [null, 'Đã có tài khoản.'];
        }
        if (! $locked->is_active) {
            return [null, 'Nhân viên đã nghỉ việc.'];
        }
        $email = mb_strtolower(trim((string) $locked->email));
        if ($email === '') {
            return [null, 'Thiếu email — cập nhật email trong hồ sơ nhân viên trước.'];
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [null, 'Email không hợp lệ.'];
        }
        if (User::whereRaw('LOWER(email) = ?', [$email])->exists()) {
            return [null, 'Email đã được dùng bởi một tài khoản khác.'];
        }

        $user = new User;
        $user->forceFill([
            'name' => $locked->name,
            'email' => $email,
            // Mật khẩu ngẫu nhiên không ai biết; nhân viên tự đặt qua link mời.
            'password' => Str::random(40),
            'status' => 'active',
            'must_change_password' => true,
            'provisioned_at' => now(),
            'provisioned_by' => $actor->id,
        ])->save();
        $user->assignRole($role);

        $locked->forceFill(['user_id' => $user->id])->save();
        app(OnboardingService::class)->syncSelfAssignee($locked);

        activity()->performedOn($locked)->causedBy($actor)->inLog('staff_account')
            ->withProperties(['email' => $email, 'role' => $role])->log('provisioned_staff_account');

        return [$user, null];
    }

    /** Tạo token mời + gửi mail (queue, sau commit). Trả false nếu lỗi gửi — không làm hỏng luồng gọi. */
    public function sendInvitation(User $user): bool
    {
        try {
            $token = Password::broker('invites')->createToken($user);
            $url = route('account-setup.show', ['token' => $token, 'email' => $user->email]);
            $days = (int) ceil(((int) config('auth.passwords.invites.expire', 4320)) / 1440);
            Mail::to($user->email)->queue((new StaffAccountInvitationMail($user, $url, $days))->afterCommit());
            $user->forceFill(['invited_at' => now()])->saveQuietly();

            return true;
        } catch (\Throwable $e) {
            Log::error('Failed to send staff-account invitation: '.$e->getMessage());

            return false;
        }
    }

    /** Gửi lại link mời cho tài khoản đang "Chờ kích hoạt" hoặc "Chưa ghi nhận đăng nhập". */
    public function invite(User $actor, Employee $employee): void
    {
        $employee->loadMissing('user');
        $state = $this->statusOf($employee);
        if (! in_array($state, ['invited', 'never'], true)) {
            throw new AccountActionException('Chỉ gửi lại link cho tài khoản đang chờ kích hoạt hoặc chưa đăng nhập lần nào.');
        }
        if (! $this->sendInvitation($employee->user)) {
            throw new AccountActionException('Không gửi được email mời — kiểm tra cấu hình email rồi thử lại.');
        }
        activity()->performedOn($employee)->causedBy($actor)->inLog('staff_account')->log('resent_staff_account_invitation');
    }

    /** @return bool true nếu vừa khóa, false nếu tài khoản đã bị khóa từ trước. */
    public function lock(User $actor, Employee $employee, ?string $reason = null): bool
    {
        if (! $employee->user_id) {
            throw new AccountActionException('Nhân viên chưa có tài khoản.');
        }

        return DB::transaction(function () use ($actor, $employee, $reason) {
            $user = User::lockForUpdate()->find($employee->user_id);
            if (! $user) {
                throw new AccountActionException('Nhân viên chưa có tài khoản.');
            }
            if ($user->id === $actor->id) {
                throw new AccountActionException('Không thể tự khóa tài khoản của chính mình.');
            }
            if ($this->isAdminAccount($user) && ! $actor->can('manage-users')) {
                throw new AccountActionException('Không đủ quyền khóa tài khoản quản trị.');
            }
            if ($user->status === 'pending') {
                throw new AccountActionException('Tài khoản đang chờ duyệt đăng ký — dùng "Duyệt" hoặc "Từ chối" trong Quản lý người dùng.');
            }
            if ($user->status === 'inactive') {
                return false;
            }

            $user->update(['status' => 'inactive']);
            $this->revokeSessions($user);

            activity()->performedOn($employee)->causedBy($actor)->inLog('staff_account')
                ->withProperties(['reason' => $reason])->log('locked_staff_account');

            return true;
        });
    }

    /** @return bool true nếu vừa mở khóa, false nếu tài khoản vốn không bị khóa. */
    public function unlock(User $actor, Employee $employee): bool
    {
        if (! $employee->user_id) {
            throw new AccountActionException('Nhân viên chưa có tài khoản.');
        }

        return DB::transaction(function () use ($actor, $employee) {
            $user = User::lockForUpdate()->find($employee->user_id);
            $record = Employee::lockForUpdate()->find($employee->id);
            if (! $user || ! $record) {
                throw new AccountActionException('Nhân viên chưa có tài khoản.');
            }
            if ($this->isAdminAccount($user) && ! $actor->can('manage-users')) {
                throw new AccountActionException('Không đủ quyền mở khóa tài khoản quản trị.');
            }
            if ($user->status === 'pending') {
                throw new AccountActionException('Tài khoản đang chờ duyệt đăng ký — dùng "Duyệt" trong Quản lý người dùng.');
            }
            if ($user->status === 'active') {
                return false;
            }
            if (! $record->is_active) {
                throw new AccountActionException('Nhân viên đã nghỉ việc — kích hoạt lại nhân viên trước khi mở khóa tài khoản.');
            }

            $user->update(['status' => 'active']);
            activity()->performedOn($record)->causedBy($actor)->inLog('staff_account')->log('unlocked_staff_account');

            return true;
        });
    }

    /** Tài khoản quản trị: người có manage-users / manage-roles. */
    public function isAdminAccount(User $user): bool
    {
        return $user->can('manage-users') || $user->can('manage-roles');
    }

    /** Tài khoản đặc quyền: quản trị + người duyệt toàn hệ thống (nghỉ phép / yêu cầu nhân viên). */
    public function isPrivilegedAccount(User $user): bool
    {
        return $this->isAdminAccount($user) || $user->can('approve-leave-requests') || $user->can('approve-staff-requests');
    }

    /** Xoá mọi token đặt mật khẩu còn hiệu lực của email: cả quên mật khẩu lẫn link mời. */
    public function purgeTokens(?string ...$emails): void
    {
        $emails = array_values(array_unique(array_filter($emails)));
        if (! $emails) {
            return;
        }
        foreach (['users', 'invites'] as $broker) {
            DB::table(config("auth.passwords.$broker.table"))->whereIn('email', $emails)->delete();
        }
    }

    /**
     * Đá mọi phiên đang mở: token API, phiên web và remember-cookie.
     * Phiên web: xoá bảng sessions (driver database) + đổi remember_token; với driver khác (file, redis...)
     * AuthenticateSession đá ở request kế tiếp khi băm mật khẩu đổi, còn khoá tài khoản do EnsureAccountActive xử lý.
     */
    public function revokeSessions(User $user, ?string $exceptSessionId = null): void
    {
        $user->tokens()->delete();
        $sessions = DB::table('sessions')->where('user_id', $user->id);
        if ($exceptSessionId !== null && $exceptSessionId !== '') {
            $sessions->where('id', '!=', $exceptSessionId); // giữ phiên hiện tại của người tự đổi email
        }
        $sessions->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
