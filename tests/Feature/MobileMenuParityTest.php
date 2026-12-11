<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation\SidebarMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Mọi mục sidebar desktop mà user thấy phải có link trên trang Menu mobile (/menu). */
class MobileMenuParityTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_menu_links_every_sidebar_item_the_user_can_see(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::factory()->create();

        $perms = collect(SidebarMenu::definition())->flatMap(fn ($g) => $g['items'])
            ->flatMap(fn ($i) => (array) ($i['perm'] ?? []))->filter()->unique();
        foreach ($perms as $name) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']));
        }
        $this->grantHrAccess($user);

        $html = $this->actingAs($user)->withSession(['view_mode' => 'mobile'])->get(route('menu.index'))
            ->assertOk()->getContent();

        $missing = [];
        foreach (SidebarMenu::forUser($user) as $group) {
            foreach ($group['items'] as $item) {
                $path = parse_url($item['url'], PHP_URL_PATH);
                if (! str_contains($html, 'href="'.$item['url'].'"') && ! str_contains($html, 'href="'.rtrim($item['url'], '/').'"')) {
                    $missing[] = $item['key'].' ('.$path.')';
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Mục có trên sidebar desktop nhưng thiếu trên menu mobile');
    }

    public function test_mobile_menu_has_theme_toggle(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['view_mode' => 'mobile'])->get(route('menu.index'))
            ->assertOk()->assertSee(route('theme.toggle'), false);
    }
}
