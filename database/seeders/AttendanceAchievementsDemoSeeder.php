<?php

namespace Database\Seeders;

use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Position;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\Team;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Run explicitly on local only: php artisan db:seed --class=AttendanceAchievementsDemoSeeder
 */
class AttendanceAchievementsDemoSeeder extends Seeder
{
    private const EMAIL = 'rank.demo@pcrm.local';
    private const PASSWORD = 'Demo@2026!';

    public function run(): void
    {
        if (!app()->environment('local')) {
            throw new \RuntimeException('AttendanceAchievementsDemoSeeder chỉ được chạy ở môi trường local.');
        }

        DB::transaction(function (): void {
            $branch = Branch::firstOrCreate(
                ['code' => 'ACH-DEMO'],
                ['name' => 'Chi nhánh Demo Thành tích', 'is_active' => true]
            );
            $team = Team::firstOrCreate(
                ['code' => 'ACH-DEMO-TEAM'],
                ['name' => 'Đội Demo Thành tích', 'branch_id' => $branch->id, 'is_office' => true, 'is_active' => true]
            );
            $position = Position::firstOrCreate(['name' => 'Nhân viên Demo Thành tích'], ['is_active' => true]);
            $user = User::updateOrCreate(
                ['email' => self::EMAIL],
                [
                    'name' => 'Linh vật Rank Demo',
                    'password' => Hash::make(self::PASSWORD),
                    'status' => 'active',
                    'streak_character' => 'seven_color_rabbit',
                    'theme' => 'light',
                ]
            );

            Role::findOrCreate('staff', 'web');
            $user->assignRole('staff');
            foreach (['checkin-attendance', 'view-own-attendance'] as $permission) {
                $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
            }

            $employee = Employee::updateOrCreate(
                ['code' => 'ACH-DEMO-EMPLOYEE'],
                [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'position_id' => $position->id,
                    'branch_id' => $branch->id,
                    'team_id' => $team->id,
                    'is_active' => true,
                    'joined_at' => now()->subYear()->toDateString(),
                    'employment_type' => 'full_time',
                    'is_office' => true,
                ]
            );
            $shift = Shift::updateOrCreate(
                ['code' => 'ACH-DEMO-WFH'],
                [
                    'name' => 'Ca WFH Demo Thành tích',
                    'branch_id' => $branch->id,
                    'start_time' => '09:00',
                    'end_time' => '18:00',
                    'break_minutes' => 60,
                    'grace_late_minutes' => 5,
                    'grace_early_minutes' => 5,
                    'standard_work_hours' => 8,
                    'shift_type' => 'fulltime',
                    'work_mode' => 'wfh',
                    'color' => '#8f0500',
                    'is_active' => true,
                ]
            );

            $month = now('Asia/Ho_Chi_Minh')->startOfMonth();
            // Dữ liệu tháng trước chứng minh điểm rank được giữ qua tháng mới.
            // Một ngày trễ trừ 10 điểm nhưng không xóa toàn bộ điểm đã tích luỹ.
            for ($offset = 30; $offset >= 1; $offset--) {
                $dateString = $month->copy()->subDays($offset)->toDateString();
                $lateMinutes = $offset === 10 ? 12 : 0;
                $schedule = ShiftSchedule::updateOrCreate(
                    ['employee_id' => $employee->id, 'work_date' => $dateString],
                    [
                        'shift_id' => $shift->id,
                        'branch_id' => $branch->id,
                        'team_id' => $team->id,
                        'assignment_type' => 'fixed',
                        'status' => 'scheduled',
                        'note' => 'Ca WFH demo điểm rank tích luỹ.',
                    ]
                );
                AttendanceLog::updateOrCreate(
                    ['employee_id' => $employee->id, 'work_date' => $dateString],
                    [
                        'shift_schedule_id' => $schedule->id,
                        'check_in_at' => Carbon::parse($dateString . ' 09:00:00', 'Asia/Ho_Chi_Minh')->addMinutes($lateMinutes),
                        'check_out_at' => Carbon::parse($dateString . ' 18:00:00', 'Asia/Ho_Chi_Minh'),
                        'check_in_method' => 'wfh',
                        'check_out_method' => 'wfh',
                        'late_minutes' => $lateMinutes,
                        'early_minutes' => 0,
                        'check_in_device' => 'Demo seeder',
                        'check_out_device' => 'Demo seeder',
                    ]
                );
            }

            $lastDay = min(now('Asia/Ho_Chi_Minh')->day, 10);
            for ($day = 1; $day <= $lastDay; $day++) {
                $date = $month->copy()->day($day);
                $dateString = $date->toDateString();
                $isOff = $day === 4;
                $schedule = ShiftSchedule::updateOrCreate(
                    ['employee_id' => $employee->id, 'work_date' => $dateString],
                    [
                        'shift_id' => $shift->id,
                        'branch_id' => $branch->id,
                        'team_id' => $team->id,
                        'assignment_type' => 'fixed',
                        'status' => $isOff ? 'cancelled' : 'scheduled',
                        'note' => $isOff ? 'Nghỉ off đã duyệt — vẫn giữ streak.' : 'Ca WFH demo thành tích.',
                    ]
                );

                if ($day > 8 || $isOff) {
                    continue;
                }

                AttendanceLog::updateOrCreate(
                    ['employee_id' => $employee->id, 'work_date' => $dateString],
                    [
                        'shift_schedule_id' => $schedule->id,
                        'check_in_at' => Carbon::parse($dateString . ' 08:55:00', 'Asia/Ho_Chi_Minh'),
                        'check_out_at' => Carbon::parse($dateString . ' 18:00:00', 'Asia/Ho_Chi_Minh'),
                        'check_in_method' => 'wfh',
                        'check_out_method' => 'wfh',
                        'late_minutes' => 0,
                        'early_minutes' => 0,
                        'check_in_device' => 'Demo seeder',
                        'check_out_device' => 'Demo seeder',
                    ]
                );
            }

            if ($lastDay >= 4) {
                $offDate = $month->copy()->day(4)->toDateString();
                LeaveRequest::updateOrCreate(
                    ['code' => 'ACH-OFF-' . $month->format('Ym')],
                    [
                        'employee_id' => $employee->id,
                        'date_from' => $offDate,
                        'date_to' => $offDate,
                        'type' => 'annual',
                        'reason' => 'Nghỉ off demo để kiểm tra streak không bị ngắt.',
                        'status' => 'approved',
                        'reviewed_at' => now(),
                    ]
                );
            }
        });

        $this->command?->info('Đã tạo tài khoản demo thành tích: ' . self::EMAIL);
    }
}
