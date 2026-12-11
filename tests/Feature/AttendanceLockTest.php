<?php

namespace Tests\Feature;

use App\Models\AttendanceAlert;
use App\Models\AttendanceLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use App\Models\User;
use App\Services\AttendanceAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AttendanceLockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Employee $employee;
    private Branch $branch;
    private Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::today()->setTime(9, 0));
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'staff']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'checkin-attendance']));

        $this->user = User::factory()->create();
        $this->user->assignRole('staff');
        $this->branch = Branch::create(['code' => 'BR-1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $this->employee = Employee::create([
            'code' => 'EMP-01', 'name' => 'Nguyễn Văn A', 'user_id' => $this->user->id,
            'branch_id' => $this->branch->id, 'is_active' => true,
        ]);
        $this->shift = Shift::create([
            'code' => 'CA-HC', 'name' => 'Ca hành chính',
            'start_time' => '08:00', 'end_time' => '17:00', 'work_mode' => 'wfh',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function schedule(string $date): ShiftSchedule
    {
        return ShiftSchedule::create([
            'employee_id' => $this->employee->id, 'shift_id' => $this->shift->id,
            'branch_id' => $this->branch->id, 'work_date' => $date,
            'assignment_type' => 'rotation', 'status' => 'scheduled',
        ]);
    }

    private function forgottenCheckoutYesterday(): AttendanceAlert
    {
        $yesterday = now()->subDay();
        $schedule  = $this->schedule($yesterday->toDateString());
        AttendanceLog::create([
            'employee_id' => $this->employee->id, 'shift_schedule_id' => $schedule->id,
            'work_date' => $yesterday->toDateString(),
            'check_in_at' => $yesterday->copy()->setTime(8, 0), 'check_in_method' => 'wfh',
        ]);
        $this->schedule(now()->toDateString());

        app(AttendanceAlertService::class)->scanAlerts($this->employee->id, 7);

        return AttendanceAlert::where('employee_id', $this->employee->id)->firstOrFail();
    }

    public function test_forgotten_checkout_yesterday_locks_checkin_today(): void
    {
        $this->forgottenCheckoutYesterday();

        $response = $this->actingAs($this->user)->postJson(route('attendance.check-in'));

        $response->assertStatus(423)->assertJson(['success' => false, 'locked' => true]);
        $this->assertStringContainsString('khoá chấm công', $response->json('message'));
        $this->assertDatabaseMissing('attendance_logs', [
            'employee_id' => $this->employee->id, 'work_date' => now()->toDateString(),
        ]);
    }

    public function test_admin_excuse_unlocks_checkin(): void
    {
        $alert = $this->forgottenCheckoutYesterday();
        $alert->excuse($this->user->id, 'Admin xác nhận');

        $this->actingAs($this->user)->postJson(route('attendance.check-in'))->assertOk();
    }

    public function test_dismissing_alert_does_not_unlock(): void
    {
        $alert = $this->forgottenCheckoutYesterday();
        $alert->markSeen();

        $this->actingAs($this->user)->postJson(route('attendance.check-in'))->assertStatus(423);
    }

    public function test_no_lock_when_previous_day_complete(): void
    {
        $yesterday = now()->subDay();
        $schedule  = $this->schedule($yesterday->toDateString());
        AttendanceLog::create([
            'employee_id' => $this->employee->id, 'shift_schedule_id' => $schedule->id,
            'work_date' => $yesterday->toDateString(),
            'check_in_at' => $yesterday->copy()->setTime(8, 0),
            'check_out_at' => $yesterday->copy()->setTime(17, 0), 'check_in_method' => 'wfh',
        ]);
        $this->schedule(now()->toDateString());

        $this->actingAs($this->user)->postJson(route('attendance.check-in'))->assertOk();
    }

    public function test_inactive_employee_gets_no_alerts(): void
    {
        $this->schedule(now()->subDay()->toDateString());
        $this->employee->forceFill(['is_active' => false])->saveQuietly();

        app(AttendanceAlertService::class)->scanAlerts($this->employee->id, 7);

        $this->assertSame(0, AttendanceAlert::count());
    }

    public function test_excuse_all_unlocks_and_requires_permission(): void
    {
        $this->forgottenCheckoutYesterday();
        Permission::firstOrCreate(['name' => 'manage-attendance-alerts']);
        $admin = $this->grantHrAccess(User::factory()->create());

        $this->actingAs($admin)->post(route('attendance-alerts.excuse-all'), ['resolution_note' => 'x'])->assertStatus(403);

        $admin->givePermissionTo('manage-attendance-alerts');
        $this->actingAs($admin)->post(route('attendance-alerts.excuse-all'), ['resolution_note' => 'Admin xác nhận'])
            ->assertRedirect();

        $this->assertDatabaseHas('attendance_alerts', ['status' => 'excused', 'resolution_note' => 'Admin xác nhận']);
        $this->actingAs($this->user)->postJson(route('attendance.check-in'))->assertOk();
    }
}
