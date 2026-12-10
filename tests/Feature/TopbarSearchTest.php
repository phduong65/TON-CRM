<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TopbarSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_items_are_json_encodable_with_expected_shape(): void
    {
        $items = SidebarMenu::searchItems(User::factory()->create());

        $decoded = json_decode(json_encode($items, JSON_UNESCAPED_UNICODE), true);
        $this->assertIsArray($decoded);
        $this->assertNotEmpty($decoded);
        foreach ($decoded as $item) {
            $this->assertArrayHasKey('label', $item);
            $this->assertArrayHasKey('url', $item);
        }
    }

    public function test_search_data_only_includes_items_the_user_has_permission_for(): void
    {
        $labels = SidebarMenu::searchItems(User::factory()->create())->pluck('label');

        $this->assertTrue($labels->contains('Bảng điều khiển'));
        $this->assertFalse($labels->contains('Nhân viên'));
        $this->assertFalse($labels->contains('Báo cáo chấm công'));
        $this->assertFalse($labels->contains('Cài đặt'));
    }

    public function test_search_data_includes_permitted_items_for_admin(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $role = Role::firstOrCreate(['name' => 'admin']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'view-shift-schedules']));
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'view-attendance']));

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $items = SidebarMenu::searchItems($admin)->keyBy('label');

        $this->assertTrue($items->has('Xếp ca'));
        $this->assertEquals(route('shift-schedules.index'), $items['Xếp ca']['url']);
        $this->assertTrue($items->has('Báo cáo chấm công'));
        $this->assertEquals(route('attendance-logs.index'), $items['Báo cáo chấm công']['url']);
    }
}
