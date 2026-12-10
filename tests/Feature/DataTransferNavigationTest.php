<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DataTransferNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_user_can_open_transfer_hub_upload_and_rule_pages(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'import-attendance', 'guard_name' => 'web']));

        $this->actingAs($user)->get(route('attendance-import.index'))->assertOk()
            ->assertSee('Nhập vi phạm chấm công')->assertDontSee('Mở bảng lương');
        $this->actingAs($user)->get(route('attendance-import.upload'))->assertOk()
            ->assertSee('Tải lên file chấm công')->assertSee('Thiết lập ngưỡng phạt');
        $this->actingAs($user)->get(route('attendance-import.rules.index'))->assertOk()
            ->assertSee('Ngưỡng phạt tự động');
    }

    public function test_user_without_import_permission_cannot_open_upload_or_rules(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'view-employee-contracts', 'guard_name' => 'web']));

        $this->actingAs($user)->get(route('attendance-import.index'))->assertOk()->assertSee('Hợp đồng nhân sự');
        $this->actingAs($user)->get(route('attendance-import.upload'))->assertForbidden();
        $this->actingAs($user)->get(route('attendance-import.rules.index'))->assertForbidden();
    }
}
