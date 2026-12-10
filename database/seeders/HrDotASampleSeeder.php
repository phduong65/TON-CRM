<?php

namespace Database\Seeders;

use App\Models\Position;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Dữ liệu mẫu Đợt A (Sơ đồ tổ chức, Hồ sơ giấy tờ, Việc cần xử lý, Bảng điều hành nhân sự).
 *
 * Chỉ THÊM mới, không sửa/xoá dữ liệu có sẵn. Idempotent: mọi bản ghi tra theo khoá tự nhiên
 * (code/number/email/employee+date) nên chạy nhiều lần không nhân đôi.
 * Ngày được tính tương đối so với hôm nay; chạy lại ở ngày khác sẽ dời các mốc này theo.
 * Tài khoản test (mật khẩu 'Test@12345') chỉ dùng cho môi trường local.
 */
class HrDotASampleSeeder extends Seeder
{
    private const PASSWORD = 'Test@12345';

    private CarbonImmutable $today;

    /** @var array<string,int> */
    private array $branch = [];

    /** @var array<string,int> */
    private array $team = [];

    /** @var array<string,int> */
    private array $emp = [];

    /** @var array<string,int> */
    private array $docType = [];

    public function run(): void
    {
        $this->today = CarbonImmutable::today();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            $this->branchesAndTeams();
            $this->employeesAndUsers();
            $this->profiles();
            $this->contracts();
            $this->leaves();
            $this->holidayAndAttendance();
            $this->schedules();
            $this->documents();
            $this->recurringTasks();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function d(int $offsetDays): string
    {
        return $this->today->addDays($offsetDays)->toDateString();
    }

    private function upsert(string $table, array $key, array $values): int
    {
        $now = now();
        $existing = DB::table($table)->where($key)->first();
        if ($existing) {
            DB::table($table)->where('id', $existing->id)->update($values + ['updated_at' => $now]);

            return (int) $existing->id;
        }

        return (int) DB::table($table)->insertGetId($key + $values + ['created_at' => $now, 'updated_at' => $now]);
    }

    private function branchesAndTeams(): void
    {
        foreach ([['DSE', 'Đốm Sáng Edu'], ['DSH', 'Đốm Sáng Health']] as [$code, $name]) {
            $existing = DB::table('branches')->where('name', $name)->orWhere('code', $code)->first();
            $this->branch[$code] = $existing
                ? (int) $existing->id
                : $this->upsert('branches', ['code' => $code], ['name' => $name, 'is_active' => true, 'deleted_at' => null]);
        }

        // [code, tên, chi nhánh, mã cha, is_office, định biên, thứ tự]
        $teams = [
            ['DSE-BGD', 'Ban Giám đốc', 'DSE', null, true, 2, 1],
            ['DSE-VP', 'Khối Văn phòng', 'DSE', null, true, 0, 2],
            ['DSE-HCNS', 'Hành chính Nhân sự', 'DSE', 'DSE-VP', true, 3, 1],
            ['DSE-KT', 'Kế toán', 'DSE', 'DSE-VP', true, 4, 2],
            ['DSE-MKT', 'Marketing', 'DSE', 'DSE-VP', true, 2, 3],
            ['DSE-DT', 'Đào tạo', 'DSE', null, false, 5, 3],
            ['DSH-VP', 'Văn phòng Health', 'DSH', null, true, 3, 1],
            ['DSH-PK', 'Phòng khám', 'DSH', null, false, 6, 2],
            ['DSH-LT', 'Lễ tân', 'DSH', 'DSH-PK', false, 2, 1],
        ];
        foreach ($teams as [$code, $name, $br, $parent, $office, $quota, $sort]) {
            $this->team[$code] = $this->upsert('teams', ['code' => $code], [
                'name' => $name, 'branch_id' => $this->branch[$br], 'parent_id' => $parent ? $this->team[$parent] : null,
                'is_office' => $office, 'is_active' => true, 'headcount_quota' => $quota, 'sort_order' => $sort, 'deleted_at' => null,
            ]);
        }
    }

    private function position(string $name): int
    {
        $p = Position::query()->where('name', $name)->first();

        return $p ? (int) $p->id : (int) Position::create(['name' => $name, 'is_active' => true])->id;
    }

    private function employeesAndUsers(): void
    {
        // code, tên, team, chức danh, loại HĐ nhân sự, joined (ngày so với hôm nay), resigned (ngày hoặc null), role, tài khoản
        $rows = [
            ['DA-GD01', 'Nguyễn Hoàng Long', 'DSE-BGD', 'Giám đốc', 'full_time', -900, null, 'director', 'da.gd01@pcrm.test'],
            ['DA-QL01', 'Lê Thị Mai', 'DSE-HCNS', 'Quản lý', 'full_time', -700, null, 'manager', 'manager_dota@pcrm.test'],
            ['DA-NS01', 'Phạm Quốc Bảo', 'DSE-HCNS', 'Nhân sự', 'full_time', -400, null, 'hr', 'hr_dota@pcrm.test'],
            ['DA-NS02', 'Võ Thu Hà', 'DSE-HCNS', 'Nhân sự', 'probation', -40, null, null, null],
            ['DA-KT01', 'Đặng Minh Tuấn', 'DSE-KT', 'Kế toán', 'full_time', -500, null, 'team_leader', 'da.kt01@pcrm.test'],
            ['DA-KT02', 'Bùi Ngọc Anh', 'DSE-KT', 'Kế toán', 'full_time', -363, null, null, null],
            ['DA-KT03', 'Trịnh Văn Đạt', 'DSE-KT', 'Kế toán', 'full_time', -300, -45, null, null],
            ['DA-MK01', 'Trần Gia Hân', 'DSE-MKT', 'Marketing', 'full_time', -359, null, 'team_leader', 'da.mk01@pcrm.test'],
            ['DA-MK02', 'Ngô Đức Thịnh', 'DSE-MKT', 'Marketing', 'full_time', -380, null, null, null],
            ['DA-MK03', 'Hoàng Yến Nhi', 'DSE-MKT', 'Marketing', 'intern', -20, null, null, null],
            ['DA-DT01', 'Lý Văn Khải', 'DSE-DT', 'Giảng viên', 'part_time', -353, null, 'staff', 'staff_dota@pcrm.test'],
            ['DA-DT02', 'Phan Thị Lan', 'DSE-DT', 'Giảng viên', 'part_time', -100, null, null, null],
            ['DA-DT03', 'Đinh Công Sơn', 'DSE-DT', 'Giảng viên', 'probation', -50, null, null, null],
            ['DA-DT04', 'Hồ Thanh Tùng', 'DSE-DT', 'Giảng viên', 'probation', -50, null, null, null],
            ['DA-DT05', 'Cao Thị Hương', 'DSE-DT', 'Giảng viên', 'part_time', -200, -10, null, null],
            ['DA-QL02', 'Đoàn Thị Quỳnh', 'DSH-VP', 'Quản lý', 'full_time', -600, null, 'manager', 'da.ql02@pcrm.test'],
            ['DA-VP02', 'Trương Nhật Minh', 'DSH-VP', 'Nhân sự', 'full_time', -120, null, null, null],
            ['DA-PK01', 'Lương Thế Vinh', 'DSH-PK', 'Điều dưỡng', 'full_time', -800, null, 'team_leader', 'da.pk01@pcrm.test'],
            ['DA-PK02', 'Dương Bảo Châu', 'DSH-PK', 'Điều dưỡng', 'full_time', -90, null, null, null],
            ['DA-PK03', 'Kiều Thu Trang', 'DSH-PK', 'Điều dưỡng', 'part_time', -15, null, null, null],
            ['DA-LT01', 'Mai Phương Thảo', 'DSH-LT', 'Lễ tân', 'part_time', -200, null, null, null],
            ['DA-LT02', 'Trần Đình Phúc', 'DSH-LT', 'Lễ tân', 'intern', -409, null, null, null],
        ];

        $branchOfTeam = DB::table('teams')->whereIn('id', array_values($this->team))->pluck('branch_id', 'id');
        $officeOfTeam = DB::table('teams')->whereIn('id', array_values($this->team))->pluck('is_office', 'id');

        $users = [];
        // Tài khoản admin không gắn nhân viên
        $users['admin_dota@pcrm.test'] = $this->user('admin_dotA', 'admin_dota@pcrm.test', 'admin');

        foreach ($rows as [$code, $name, $teamCode, $position, $type, $joined, $resigned, $role, $email]) {
            $teamId = $this->team[$teamCode];
            $userId = null;
            if ($email) {
                $userName = match ($email) {
                    'manager_dota@pcrm.test' => 'manager_dotA',
                    'hr_dota@pcrm.test' => 'hr_dotA',
                    'staff_dota@pcrm.test' => 'staff_dotA',
                    default => $name,
                };
                $userId = $this->user($userName, $email, $role);
            }
            $this->emp[$code] = $this->upsert('employees', ['code' => $code], [
                'user_id' => $userId,
                'name' => $name,
                'email' => strtolower(str_replace('-', '.', $code)).'@pcrm.test',
                'position_id' => $this->position($position),
                'employment_type' => $type,
                'is_office' => (bool) $officeOfTeam[$teamId],
                'branch_id' => $branchOfTeam[$teamId],
                'team_id' => $teamId,
                'is_active' => $resigned === null,
                'joined_at' => $this->d($joined),
                'resigned_on' => $resigned === null ? null : $this->d($resigned),
                'deleted_at' => null,
            ]);
        }
    }

    private function user(string $name, string $email, string $role): int
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $isNew = ! $user->exists;
        $user->forceFill(['name' => $name, 'status' => 'active', 'email_verified_at' => now()]);
        if ($isNew) {
            $user->forceFill(['password' => Hash::make(self::PASSWORD)]);
        }
        $user->save();
        if (! $user->hasRole($role)) {
            $user->assignRole(Role::findByName($role, 'web'));
        }

        return (int) $user->id;
    }

    private function profiles(): void
    {
        // Sinh nhật trong tháng hiện tại cho một số người, còn lại rải các tháng khác
        $month = $this->today->format('m');
        $dob = [
            'DA-GD01' => "1978-{$month}-29", 'DA-KT01' => "1992-{$month}-05", 'DA-PK03' => "2001-{$month}-".$this->today->format('d'),
            'DA-MK03' => "2003-{$month}-15", 'DA-QL01' => '1989-02-14', 'DA-NS01' => '1991-07-03', 'DA-DT01' => '1995-09-21',
            'DA-PK01' => '1985-03-30', 'DA-LT01' => '2000-12-12', 'DA-KT02' => '1994-05-18',
        ];
        foreach ($dob as $code => $date) {
            $this->upsert('employee_profiles', ['employee_id' => $this->emp[$code]], ['date_of_birth' => $date, 'gender' => 'other']);
        }
    }

    private function contracts(): void
    {
        $adminId = User::where('email', 'admin_dota@pcrm.test')->value('id');
        // code => [type, bắt đầu (ngày), kết thúc (ngày|null)]
        $contracts = [
            'DA-GD01' => ['indefinite', -900, null], 'DA-QL01' => ['indefinite', -700, null], 'DA-NS01' => ['indefinite', -400, null],
            'DA-NS02' => ['probation', -40, 50],      // thử việc 90 ngày: vượt khung 60
            'DA-KT01' => ['indefinite', -500, null],
            'DA-KT02' => ['fixed_12', -363, 2],        // sắp hết hạn 2 ngày
            'DA-MK01' => ['fixed_12', -359, 6],        // sắp hết hạn 6 ngày
            'DA-MK02' => ['fixed_12', -380, -15],      // đã hết hạn 15 ngày, chưa ký mới
            'DA-DT01' => ['part_time', -353, 12],      // sắp hết hạn 12 ngày
            'DA-DT02' => ['part_time', -100, 265],
            'DA-DT03' => ['probation', -50, -5],       // thử việc đã hết hạn
            'DA-DT04' => ['probation', -50, 10],       // thử việc sắp hết
            'DA-QL02' => ['indefinite', -600, null], 'DA-VP02' => ['fixed_12', -120, 245],
            'DA-PK01' => ['indefinite', -800, null], 'DA-PK02' => ['fixed_12', -90, 275],
            'DA-LT01' => ['part_time', -200, 165],
            'DA-LT02' => ['fixed_12', -409, -44],      // đã hết hạn 44 ngày, chưa ký mới
        ];
        $names = DB::table('employees')->whereIn('id', array_values($this->emp))->pluck('name', 'id');
        foreach ($contracts as $code => [$type, $start, $end]) {
            $id = $this->emp[$code];
            $this->upsert('employee_contracts', ['number' => 'DA-HD-'.substr($code, 3)], [
                'employee_id' => $id, 'type' => $type, 'starts_on' => $this->d($start), 'ends_on' => $end === null ? null : $this->d($end),
                'drafted_on' => $this->d($start - 3), 'signed_on' => $this->d($start),
                'position_title' => 'Nhân viên', 'base_salary' => 9000000, 'created_by' => $adminId, 'deleted_at' => null,
            ]);
        }
    }

    private function leaves(): void
    {
        // code => [nhân viên, từ (ngày), đến (ngày), loại, trạng thái, lý do]
        $leaves = [
            'DA-LV-001' => ['DA-LT01', -5, -4, 'annual', 'pending', 'Việc gia đình'],
            'DA-LV-002' => ['DA-PK02', -12, -12, 'sick', 'pending', 'Khám bệnh'],
            'DA-LV-003' => ['DA-DT02', -3, -3, 'unpaid', 'pending', 'Việc cá nhân'],
            'DA-LV-004' => ['DA-PK01', 1, 2, 'annual', 'approved', 'Nghỉ phép năm'],
            'DA-LV-005' => ['DA-NS01', -8, -7, 'annual', 'approved', 'Đi du lịch'],
            'DA-LV-006' => ['DA-KT02', -2, -2, 'sick', 'approved', 'Ốm'],
            'DA-LV-007' => ['DA-DT01', 3, 3, 'unpaid', 'approved', 'Việc riêng'],
            'DA-LV-008' => ['DA-QL02', -10, -9, 'annual', 'approved', 'Nghỉ phép năm'],
        ];
        $reviewer = User::where('email', 'admin_dota@pcrm.test')->value('id');
        foreach ($leaves as $code => [$e, $from, $to, $type, $status, $reason]) {
            $this->upsert('leave_requests', ['code' => $code], [
                'employee_id' => $this->emp[$e], 'date_from' => $this->d($from), 'date_to' => $this->d($to), 'type' => $type,
                'status' => $status, 'reason' => $reason, 'day_fraction' => ($from === $to ? 1 : 2),
                'reviewed_by' => $status === 'approved' ? $reviewer : null, 'reviewed_at' => $status === 'approved' ? now() : null,
                'deleted_at' => null,
            ]);
        }
    }

    private function holidayAndAttendance(): void
    {
        $holiday = $this->today->startOfMonth()->addDays(19); // ngày 20 trong tháng
        $this->upsert('holidays', ['date' => $holiday->toDateString()], ['name' => 'Ngày Nhà giáo Việt Nam (mẫu)', 'applies_to_all' => true, 'is_paid' => true, 'is_active' => true]);

        $workers = ['DA-GD01', 'DA-QL01', 'DA-NS01', 'DA-NS02', 'DA-KT01', 'DA-KT02', 'DA-MK01', 'DA-MK02', 'DA-MK03', 'DA-DT01', 'DA-DT02',
            'DA-DT03', 'DA-DT04', 'DA-QL02', 'DA-VP02', 'DA-PK01', 'DA-PK02', 'DA-PK03', 'DA-LT01', 'DA-LT02'];
        $lateDays = ['DA-DT02' => [3, 10, 17, 24], 'DA-MK01' => [5, 12], 'DA-KT02' => [9], 'DA-PK02' => [4, 18]];
        $otDays = ['DA-KT01' => [11, 18], 'DA-NS01' => [6], 'DA-PK01' => [13, 25], 'DA-MK02' => [16]];

        $start = $this->today->startOfMonth();
        $end = $this->today->subDay();
        $ids = array_map(fn ($c) => $this->emp[$c], $workers);
        $existing = DB::table('attendance_logs')->whereIn('employee_id', $ids)
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->get(['id', 'employee_id', 'work_date'])->mapWithKeys(fn ($r) => [$r->employee_id.'|'.substr($r->work_date, 0, 10) => $r->id]);

        $now = now();
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            if ($day->isWeekend() || $day->isSameDay($holiday)) {
                continue;
            }
            foreach ($workers as $code) {
                $id = $this->emp[$code];
                $joined = DB::table('employees')->where('id', $id)->value('joined_at');
                if ($joined && $day->lt(CarbonImmutable::parse($joined))) {
                    continue;
                }
                $late = in_array($day->day, $lateDays[$code] ?? [], true) ? 10 + ($day->day % 15) : 0;
                $ot = in_array($day->day, $otDays[$code] ?? [], true) ? 2.0 : 0.0;
                $in = $day->setTime(8, 0)->addMinutes($late);
                $out = $day->setTime(17, 0)->addMinutes((int) ($ot * 60));
                $row = [
                    'check_in_at' => $in, 'check_out_at' => $out, 'check_in_method' => 'gps', 'check_out_method' => 'gps',
                    'late_minutes' => $late, 'early_minutes' => 0, 'overtime_hours' => $ot, 'source' => 'dotA_sample',
                    'shift_start_time' => '08:00:00', 'shift_end_time' => '17:00:00', 'updated_at' => $now,
                ];
                $key = $id.'|'.$day->toDateString();
                if (isset($existing[$key])) {
                    DB::table('attendance_logs')->where('id', $existing[$key])->update($row);
                } else {
                    DB::table('attendance_logs')->insert($row + ['employee_id' => $id, 'work_date' => $day->toDateString(), 'created_at' => $now]);
                }
            }
        }
    }

    private function schedules(): void
    {
        // Chỉ xếp ca tuần này cho vài người ở team không-văn-phòng; tuần sau để trống => "Chưa xếp ca tuần sau"
        $shiftId = DB::table('shifts')->where('code', 'CA-NH-SANG-CU')->value('id') ?? DB::table('shifts')->value('id');
        if (! $shiftId) {
            return;
        }
        $monday = $this->today->startOfWeek();
        foreach (['DA-DT01', 'DA-DT02', 'DA-PK01', 'DA-LT01'] as $code) {
            $row = DB::table('employees')->where('id', $this->emp[$code])->first(['id', 'branch_id', 'team_id']);
            for ($i = 0; $i < 5; $i++) {
                $date = $monday->addDays($i)->toDateString();
                $this->upsert('shift_schedules', ['employee_id' => $row->id, 'work_date' => $date], [
                    'shift_id' => $shiftId, 'branch_id' => $row->branch_id, 'team_id' => $row->team_id,
                    'assignment_type' => 'fixed', 'status' => 'scheduled',
                ]);
            }
        }
    }

    private function documents(): void
    {
        $this->docType = DB::table('employee_document_types')->where('is_active', true)->pluck('id', 'code')->all();
        if (! $this->docType) {
            return;
        }
        $adminId = User::where('email', 'admin_dota@pcrm.test')->value('id');
        $all = array_keys($this->docType);
        // code NV => [danh sách mã giấy tờ có file, ghi đè hạn khám SK (ngày)]
        $plan = [
            'DA-GD01' => [$all, 200], 'DA-QL01' => [$all, 150], 'DA-NS01' => [$all, 300], 'DA-KT01' => [$all, 90],
            'DA-DT01' => [$all, 60],
            'DA-KT02' => [['SYLL', 'CV', 'CCCD', 'ANH34', 'DONXINVIEC'], null],
            'DA-MK01' => [array_values(array_diff($all, ['CAMKET', 'CUTRU'])), -10],   // KHAMSK hết hạn 10 ngày
            'DA-PK01' => [array_values(array_diff($all, ['BANGCAP'])), 120],
            'DA-NS02' => [['SYLL', 'CCCD'], null],
            'DA-VP02' => [['SYLL', 'CV', 'CCCD', 'BANGCAP', 'ANH34', 'DONXINVIEC', 'CUTRU'], null],
        ];
        foreach ($plan as $code => [$codes, $healthExpiry]) {
            foreach ($codes as $typeCode) {
                if (! isset($this->docType[$typeCode])) {
                    continue;
                }
                $hasExpiry = (bool) DB::table('employee_document_types')->where('id', $this->docType[$typeCode])->value('has_expiry');
                $this->upsert('employee_files', ['employee_id' => $this->emp[$code], 'document_type_id' => $this->docType[$typeCode], 'label' => "Mẫu {$typeCode}"], [
                    'file_name' => strtolower($typeCode).'-'.strtolower($code).'.pdf',
                    'file_path' => 'seed/dotA/'.strtolower($code).'/'.strtolower($typeCode).'.pdf',
                    'uploaded_by' => $adminId,
                    'expires_on' => $hasExpiry && $healthExpiry !== null ? $this->d($healthExpiry) : null,
                    'deleted_at' => null,
                ]);
            }
        }
        // Miễn giấy tờ (waiver)
        $waivers = [['DA-PK01', 'BANGCAP', 'Điều dưỡng đang chờ cấp lại bản sao bằng (mẫu)'], ['DA-MK03', 'BANGCAP', 'Thực tập sinh chưa tốt nghiệp (mẫu)']];
        foreach ($waivers as [$code, $typeCode, $reason]) {
            if (isset($this->docType[$typeCode])) {
                $this->upsert('employee_document_waivers', ['employee_id' => $this->emp[$code], 'document_type_id' => $this->docType[$typeCode]], ['reason' => $reason, 'created_by' => $adminId]);
            }
        }
    }

    private function recurringTasks(): void
    {
        $owner = User::where('email', 'hr_dota@pcrm.test')->value('id');
        $admin = User::where('email', 'admin_dota@pcrm.test')->value('id');
        $tasks = [
            ['Gửi xác nhận chấm công', 1, 'timesheet-confirmations.index'],
            ['Chốt công', 3, 'attendance-logs.index'],
            ['Chốt bảng lương', 6, null],
            ['Gửi phiếu lương', 8, null],
            ['Chi lương', 10, null],
        ];
        $ids = [];
        foreach ($tasks as $i => [$name, $day, $route]) {
            $ids[$day] = $this->upsert('hr_recurring_tasks', ['name' => $name, 'branch_id' => null], [
                'day_of_month' => $day, 'remind_before_days' => 3, 'shift_weekend' => true, 'owner_user_id' => $owner,
                'target_route' => $route, 'is_active' => true, 'sort_order' => $i + 1, 'created_by' => $admin, 'deleted_at' => null,
            ]);
        }
        // Hai việc đầu đã xử lý trong tháng để màn hình có cả việc "Đã xử lý"
        foreach ([1, 3] as $day) {
            $key = "recurring:{$ids[$day]}:{$this->today->format('Y-m')}";
            $this->upsert('hr_task_resolutions', ['task_key' => $key], [
                'task_type' => 'recurring', 'employee_id' => null, 'branch_id' => null, 'due_date' => $this->today->startOfMonth()->addDays($day - 1)->toDateString(),
                'resolved_by' => $owner, 'resolved_at' => now(), 'note' => 'Đã hoàn thành (dữ liệu mẫu)',
            ]);
        }
    }
}
