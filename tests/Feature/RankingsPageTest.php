<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RankingsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Role::firstOrCreate(['name' => 'manager']);
    }

    public function test_guest_redirected_to_login(): void
    {
        $this->get(route('rankings.index'))->assertRedirect(route('login'));
    }

    public function test_renders_podium_and_list_with_many_employees(): void
    {
        $branch = Branch::create(['code' => 'BR-1', 'name' => 'Chi nhánh 1', 'is_active' => true]);
        foreach (range(1, 6) as $i) {
            Employee::create([
                'code' => "EMP-0$i", 'name' => "Nhân viên $i", 'branch_id' => $branch->id, 'is_active' => true,
            ]);
        }
        $manager = User::factory()->create();
        $manager->assignRole('manager');

        $response = $this->actingAs($manager)->get(route('rankings.index'));

        $response->assertOk();
        $response->assertSee('rk-podium', false);
        $response->assertSee('rk-list', false);
        $response->assertSee('Nhân viên 6');
    }

    public function test_renders_empty_state_without_employees(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('rankings.index'))
            ->assertOk()
            ->assertSee('Chưa có dữ liệu xếp hạng');
    }
}
