<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\Penalty;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private Employee $employee;
    private Violation $violation;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'manager']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'delete-penalties']));
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'manage-users']));

        $this->manager = User::factory()->create(['status' => 'active']);
        $this->manager->assignRole('manager');

        $branch = Branch::create(['code' => 'BR-1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        $this->employee = Employee::create(['code' => 'EMP-1', 'name' => 'Nhân viên 1', 'branch_id' => $branch->id, 'is_active' => true]);
        $this->violation = Violation::create(['name' => 'Đi trễ', 'points_deducted' => 10, 'money_deducted' => 0, 'is_active' => true]);
    }

    private function penalty(string $code, string $status = 'pending'): Penalty
    {
        return Penalty::create([
            'code' => $code, 'employee_id' => $this->employee->id, 'violation_id' => $this->violation->id,
            'status' => $status, 'total_points_deducted' => 10, 'total_money_deducted' => 0,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('bulk-delete', 'penalties'), ['ids' => [1]])->assertRedirect(route('login'));
    }

    public function test_user_without_permission_gets_403(): void
    {
        $user = User::factory()->create(['status' => 'active']);
        $p = $this->penalty('PNL-1');

        $this->actingAs($user)->post(route('bulk-delete', 'penalties'), ['ids' => [$p->id]])->assertStatus(403);
        $this->assertDatabaseHas('penalties', ['id' => $p->id]);
    }

    public function test_unknown_module_returns_404(): void
    {
        $this->actingAs($this->manager)->post(route('bulk-delete', 'unknown-module'), ['ids' => [1]])->assertNotFound();
    }

    public function test_deletes_multiple_pending_penalties_and_logs_activity(): void
    {
        $a = $this->penalty('PNL-A');
        $b = $this->penalty('PNL-B');

        $this->actingAs($this->manager)
            ->from(route('penalties.index'))
            ->post(route('bulk-delete', 'penalties'), ['ids' => [$a->id, $b->id]])
            ->assertRedirect(route('penalties.index'))
            ->assertSessionHas('success', 'Đã xoá 2 phiếu phạt.')
            ->assertSessionMissing('error');

        $this->assertDatabaseMissing('penalties', ['id' => $a->id]);
        $this->assertDatabaseMissing('penalties', ['id' => $b->id]);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'penalty', 'subject_id' => $a->id]);
    }

    public function test_keeps_business_rule_of_single_destroy_and_reports_failures(): void
    {
        $pending = $this->penalty('PNL-PENDING');
        $approved = $this->penalty('PNL-APPROVED', 'approved');

        $this->actingAs($this->manager)
            ->post(route('bulk-delete', 'penalties'), ['ids' => [$pending->id, $approved->id]])
            ->assertSessionHas('success', 'Đã xoá 1 phiếu phạt.')
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'PNL-APPROVED'));

        $this->assertDatabaseMissing('penalties', ['id' => $pending->id]);
        $this->assertDatabaseHas('penalties', ['id' => $approved->id]);
    }

    public function test_repeated_request_does_not_delete_twice(): void
    {
        $a = $this->penalty('PNL-A');

        $this->actingAs($this->manager)->post(route('bulk-delete', 'penalties'), ['ids' => [$a->id]])
            ->assertSessionHas('success');
        $this->actingAs($this->manager)->post(route('bulk-delete', 'penalties'), ['ids' => [$a->id]])
            ->assertSessionMissing('success')
            ->assertSessionHas('error');
    }

    public function test_cannot_bulk_delete_own_user_account(): void
    {
        $other = User::factory()->create(['status' => 'active']);

        $this->actingAs($this->manager)
            ->post(route('bulk-delete', 'users'), ['ids' => [$this->manager->id, $other->id]])
            ->assertSessionHas('success', 'Đã xoá 1 người dùng.')
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'đang đăng nhập'));

        $this->assertDatabaseHas('users', ['id' => $this->manager->id]);
        $this->assertDatabaseMissing('users', ['id' => $other->id, 'deleted_at' => null]);
    }

    public function test_every_configured_module_maps_to_a_destroy_route_with_same_permission(): void
    {
        $routes = app('router')->getRoutes();
        foreach (\App\Http\Controllers\BulkDeleteController::MODULES as $module => [$model, $controller, $permission]) {
            $route = $routes->getByAction($controller . '@destroy');
            $this->assertNotNull($route, "$module: thiếu route $controller@destroy");

            $param = collect((new \ReflectionMethod($controller, 'destroy'))->getParameters())
                ->first(fn ($p) => $p->getType() && is_a($model, $p->getType()->getName(), true));
            $this->assertNotNull($param, "$module: destroy() không nhận $model");

            $this->assertContains("can:$permission", $route->gatherMiddleware(), "$module: permission khác route destroy đơn lẻ");
        }
    }

    public function test_validates_ids(): void
    {
        $this->actingAs($this->manager)
            ->post(route('bulk-delete', 'penalties'), ['ids' => []])
            ->assertSessionHasErrors('ids');
    }
}
