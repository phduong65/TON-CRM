<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PreserveListQueryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $role = Role::firstOrCreate(['name' => 'admin']);
        foreach (['view-branches', 'edit-branches'] as $perm) {
            $role->givePermissionTo(Permission::firstOrCreate(['name' => $perm]));
        }
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
    }

    public function test_redirect_keeps_page_query_of_referer(): void
    {
        $branch = Branch::create(['code' => 'BR-1', 'name' => 'CN 1', 'is_active' => true]);

        $response = $this->actingAs($this->admin)
            ->from(route('branches.index', ['page' => 3, 'search' => 'abc']))
            ->put(route('branches.update', $branch), ['code' => 'BR-1', 'name' => 'CN moi', 'is_active' => 1]);

        $response->assertRedirect(route('branches.index', ['page' => 3, 'search' => 'abc']));
    }

    public function test_redirect_unchanged_without_referer_query(): void
    {
        $branch = Branch::create(['code' => 'BR-1', 'name' => 'CN 1', 'is_active' => true]);

        $response = $this->actingAs($this->admin)
            ->from(route('branches.index'))
            ->put(route('branches.update', $branch), ['code' => 'BR-1', 'name' => 'CN moi', 'is_active' => 1]);

        $response->assertRedirect(route('branches.index'));
    }
}
