<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BranchTableSortTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::firstOrCreate(['name' => 'view-branches']));
        $this->grantHrAccess($user);

        return $user;
    }

    public function test_branches_sort_by_column_both_directions_and_ignore_unknown_columns(): void
    {
        Branch::create(['code' => 'B', 'name' => 'Beta', 'is_active' => true]);
        Branch::create(['code' => 'A', 'name' => 'Zulu', 'is_active' => true]);
        Branch::create(['code' => 'C', 'name' => 'Alpha', 'is_active' => true]);
        $user = $this->user();

        $names = fn (string $q) => $this->actingAs($user)->get(route('branches.index').$q)->assertOk()->viewData('branches')->pluck('name')->all();

        $this->assertSame(['Zulu', 'Beta', 'Alpha'], $names('?sort=code&dir=asc'));
        $this->assertSame(['Zulu', 'Beta', 'Alpha'], $names('?sort=name&dir=desc'));
        $this->assertSame(['Alpha', 'Beta', 'Zulu'], $names(''), 'mặc định theo tên');
        $this->assertSame(['Alpha', 'Beta', 'Zulu'], $names('?sort=id;drop table x&dir=sideways'), 'khoá lạ bị bỏ qua');
    }

    public function test_sort_header_links_keep_filters_and_flip_direction(): void
    {
        Branch::create(['code' => 'A', 'name' => 'Alpha', 'is_active' => true]);
        Branch::create(['code' => 'B', 'name' => 'Beta', 'is_active' => false]);
        $html = $this->actingAs($this->user())->get(route('branches.index', ['search' => 'a', 'sort' => 'name', 'dir' => 'asc']))->assertOk()->getContent();

        $this->assertStringContainsString('aria-sort="ascending"', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*search=a[^"]*sort=name[^"]*dir=desc/', html_entity_decode($html));
    }
}
