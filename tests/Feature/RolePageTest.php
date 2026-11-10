<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolePageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'manage-roles']);
        Permission::firstOrCreate(['name' => 'view-employees']);
        Permission::firstOrCreate(['name' => 'create-employees']);

        $roleAdmin = Role::firstOrCreate(['name' => 'admin']);
        $roleAdmin->givePermissionTo(['manage-roles', 'view-employees', 'create-employees']);

        Role::firstOrCreate(['name' => 'manager'])->givePermissionTo(['view-employees']);
        Role::firstOrCreate(['name' => 'staff']);

        $this->admin = User::factory()->create(['status' => 'active']);
        $this->admin->assignRole('admin');
    }

    public function test_roles_index_renders_properly_with_new_interface(): void
    {
        $response = $this->actingAs($this->admin)->get(route('roles.index'));

        $response->assertStatus(200);
        $response->assertSee('Vai trò & Quyền hạn');
        $response->assertSee('Tổng vai trò');
        $response->assertSee('Ma trận phân quyền');
        $response->assertSee('Quyền của tôi');
        $response->assertSee('Danh sách vai trò');
    }

    public function test_can_create_new_role_with_permissions(): void
    {
        $response = $this->actingAs($this->admin)->post(route('roles.store'), [
            'name' => 'auditor',
            'permissions' => ['view-employees'],
        ]);

        $response->assertRedirect(route('roles.index'));
        $this->assertDatabaseHas('roles', ['name' => 'auditor']);
        $role = Role::findByName('auditor');
        $this->assertTrue($role->hasPermissionTo('view-employees'));
    }

    public function test_can_update_role_permissions(): void
    {
        $role = Role::findByName('manager');

        $response = $this->actingAs($this->admin)->put(route('roles.update', $role), [
            'name' => 'manager',
            'permissions' => ['view-employees', 'create-employees'],
        ]);

        $response->assertRedirect(route('roles.index'));
        $role->refresh();
        $this->assertTrue($role->hasPermissionTo('create-employees'));
    }

    public function test_cannot_delete_admin_role(): void
    {
        $adminRole = Role::findByName('admin');

        $response = $this->actingAs($this->admin)->delete(route('roles.destroy', $adminRole));

        $response->assertRedirect();
        $this->assertDatabaseHas('roles', ['name' => 'admin']);
    }
}
