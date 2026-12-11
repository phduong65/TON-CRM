<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminHolidaysPositionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_grants_holidays_and_positions_permissions_to_admin_only(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $other = Role::firstOrCreate(['name' => 'some-other-role', 'guard_name' => 'web']);

        $migration = require database_path('migrations/2026_12_17_000001_grant_holidays_positions_permissions_to_admin.php');
        $migration->up();
        $migration->up(); // idempotent

        $admin->refresh();
        foreach (['view-holidays', 'delete-holidays', 'view-positions', 'edit-positions'] as $perm) {
            $this->assertTrue($admin->hasPermissionTo($perm), $perm);
        }
        $this->assertFalse($other->refresh()->hasPermissionTo('view-holidays'));
    }
}
