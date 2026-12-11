<?php

namespace Tests\Feature\TableSort;

use App\Models\AttendanceAlert;
use App\Models\AttendanceLocation;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\ShiftCoverageRequirement;
use App\Models\ShiftSchedule;
use App\Models\ShiftSwapRequest;
use App\Models\StaffRequest;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ChamCongSortTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Employee $emp;
    private Employee $emp2;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->user = User::factory()->create();
        foreach ([
            'view-attendance-alerts', 'view-attendance-locations', 'view-attendance', 'view-own-attendance',
            'view-shifts', 'view-shift-coverage', 'view-shift-swaps', 'view-leave-requests', 'view-holidays',
            'view-timesheet-confirmations', 'view-staff-requests',
            'approve-leave-requests', 'approve-staff-requests', 'approve-shift-swaps',
        ] as $name) {
            $this->user->givePermissionTo(Permission::firstOrCreate(['name' => $name]));
        }
        $this->grantHrAccess($this->user);

        Setting::setValue('timesheet_confirmation_enabled', '1');

        $branch = Branch::create(['code' => 'B1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $team = Team::create(['branch_id' => $branch->id, 'code' => 'T1', 'name' => 'Bar', 'type' => 'Bar', 'is_active' => true]);
        $this->emp = Employee::create(['code' => 'E1', 'name' => 'Bình', 'user_id' => $this->user->id, 'branch_id' => $branch->id, 'team_id' => $team->id, 'is_active' => true]);
        $this->emp2 = Employee::create(['code' => 'E2', 'name' => 'An', 'branch_id' => $branch->id, 'team_id' => $team->id, 'is_active' => true]);

        $shift = Shift::create(['code' => 'CA1', 'name' => 'Ca sáng', 'start_time' => '08:00', 'end_time' => '17:00', 'work_mode' => 'onsite', 'branch_id' => $branch->id]);
        $sch = ShiftSchedule::create(['employee_id' => $this->emp->id, 'shift_id' => $shift->id, 'branch_id' => $branch->id, 'work_date' => now()->toDateString(), 'assignment_type' => 'rotation', 'status' => 'scheduled']);
        $sch2 = ShiftSchedule::create(['employee_id' => $this->emp2->id, 'shift_id' => $shift->id, 'branch_id' => $branch->id, 'work_date' => now()->addDay()->toDateString(), 'assignment_type' => 'rotation', 'status' => 'scheduled']);

        AttendanceLog::create(['employee_id' => $this->emp->id, 'shift_schedule_id' => $sch->id, 'work_date' => now()->toDateString(), 'check_in_at' => now()]);
        AttendanceLog::create(['employee_id' => $this->emp2->id, 'work_date' => now()->subDay()->toDateString(), 'check_in_at' => now()->subDay()]);

        AttendanceAlert::create(['employee_id' => $this->emp->id, 'shift_schedule_id' => $sch->id, 'alert_type' => 'missing_check_out', 'status' => 'open', 'triggered_at' => now()]);
        AttendanceLocation::create(['branch_id' => $branch->id, 'name' => 'VP', 'latitude' => 10.1, 'longitude' => 106.1, 'radius_meters' => 100, 'allowed_ips' => ['1.1.1.1'], 'is_active' => true]);
        ShiftCoverageRequirement::create(['branch_id' => $branch->id, 'team_id' => $team->id, 'name' => 'Khung 1', 'days_of_week' => [1, 2], 'start_time' => '08:00', 'end_time' => '12:00', 'minimum_staff' => 2, 'effective_from' => now()->toDateString(), 'is_active' => true]);
        ShiftSwapRequest::create(['code' => 'SW-1', 'requester_employee_id' => $this->emp->id, 'requester_schedule_id' => $sch->id, 'target_employee_id' => $this->emp2->id, 'target_schedule_id' => $sch2->id, 'reason' => 'x', 'status' => 'pending']);
        LeaveRequest::create(['code' => 'LR-1', 'employee_id' => $this->emp->id, 'date_from' => now()->toDateString(), 'date_to' => now()->toDateString(), 'type' => 'annual', 'reason' => 'Việc nhà', 'status' => 'pending']);
        StaffRequest::create(['code' => 'SR-1', 'employee_id' => $this->emp->id, 'type' => 'late_early', 'work_date' => now()->toDateString(), 'payload' => [], 'reason' => 'x', 'status' => 'pending']);
        Holiday::create(['date' => '2026-01-01', 'name' => 'Tết dương', 'is_paid' => true]);
        Holiday::create(['date' => '2026-04-30', 'name' => 'Giải phóng', 'is_paid' => true]);
    }

    public static function pages(): array
    {
        return [
            'attendance-alerts' => ['attendance-alerts.index', ['status' => 'all'], ['employee', 'shift', 'alert', 'status']],
            'attendance-locations' => ['attendance-locations.index', [], ['name', 'branch', 'latitude', 'radius', 'status']],
            'attendance-logs' => ['attendance-logs.index', ['all' => 1], ['date', 'employee', 'shift', 'check_in', 'check_out', 'overtime', 'late', 'method']],
            'my-attendance-logs' => ['my-attendance-logs.index', [], ['date', 'shift', 'check_in', 'check_out', 'overtime', 'late', 'method']],
            'shifts' => ['shifts.index', [], ['code', 'name', 'branch', 'time', 'grace', 'mode', 'status']],
            'shift-coverage' => ['shift-coverage-requirements.index', [], ['name', 'team', 'time', 'minimum', 'target', 'effective', 'status']],
            'shift-swaps' => ['shift-swap-requests.index', [], ['code', 'requester', 'requester_shift', 'target', 'target_shift', 'status']],
            'leave-requests' => ['leave-requests.index', [], ['code', 'employee', 'type', 'period', 'reason', 'status']],
            'holidays' => ['holidays.index', [], ['date', 'name', 'is_paid', 'bonus', 'status']],
            'timesheet-confirmations' => ['timesheet-confirmations.index', [], ['name', 'branch', 'team', 'status']],
            'staff-requests' => ['staff-requests.index', [], ['code', 'employee', 'type', 'status']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pages')]
    public function test_every_sort_key_works_both_directions_and_unknown_key_is_ignored(string $route, array $base, array $keys): void
    {
        $this->actingAs($this->user);

        foreach ($keys as $key) {
            foreach (['asc', 'desc'] as $dir) {
                $this->get(route($route, $base + ['sort' => $key, 'dir' => $dir]))->assertOk();
            }
        }
        $this->get(route($route, $base + ['sort' => 'zzz', 'dir' => 'sideways']))->assertOk();
    }

    public function test_holidays_sort_order_is_applied(): void
    {
        $names = fn (string $q) => $this->actingAs($this->user)->get(route('holidays.index').$q)->assertOk()->viewData('holidays')->pluck('name')->all();

        $this->assertSame(['Giải phóng', 'Tết dương'], $names(''), 'mặc định ngày giảm dần');
        $this->assertSame(['Tết dương', 'Giải phóng'], $names('?sort=date&dir=asc'));
        $this->assertSame(['Giải phóng', 'Tết dương'], $names('?sort=name&dir=asc'));
    }

    public function test_attendance_logs_and_timesheet_sort_by_employee_name(): void
    {
        $logs = $this->actingAs($this->user)->get(route('attendance-logs.index', ['all' => 1, 'sort' => 'employee', 'dir' => 'asc']))
            ->assertOk()->viewData('logs')->pluck('employee_id')->all();
        $this->assertSame([$this->emp2->id, $this->emp->id], $logs);

        $emps = $this->actingAs($this->user)->get(route('timesheet-confirmations.index', ['sort' => 'name', 'dir' => 'desc']))
            ->assertOk()->viewData('employees')->pluck('name')->all();
        $this->assertSame(['Bình', 'An'], $emps);
    }

    public function test_staff_requests_header_link_keeps_filters(): void
    {
        $html = $this->actingAs($this->user)->get(route('staff-requests.index', ['status' => 'pending', 'sort' => 'code', 'dir' => 'asc']))
            ->assertOk()->getContent();

        $this->assertStringContainsString('aria-sort="ascending"', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*status=pending[^"]*sort=code[^"]*dir=desc/', html_entity_decode($html));
    }
}
