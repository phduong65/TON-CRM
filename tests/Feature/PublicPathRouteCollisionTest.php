<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Route GET nào có segment đầu trùng tên file/thư mục trong public/ sẽ bị web server chặn 404 trước khi tới Laravel. */
class PublicPathRouteCollisionTest extends TestCase
{
    public function test_no_get_route_first_segment_collides_with_a_public_entry(): void
    {
        $reserved = collect(scandir(public_path()))->reject(fn ($f) => in_array($f, ['.', '..', 'index.php'], true))
            ->map(fn ($f) => strtolower(pathinfo($f, PATHINFO_FILENAME) === '' ? $f : $f))->all();

        $collisions = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || $route->getName() === 'storage.local') { // route đĩa local của framework (có chủ đích)
                continue;
            }
            $first = explode('/', trim($route->uri(), '/'))[0];
            if ($first !== '' && in_array(strtolower($first), $reserved, true)) {
                $collisions[] = $route->uri();
            }
        }

        $this->assertSame([], $collisions, 'Route trùng tên mục trong public/: '.implode(', ', $collisions));
    }
}
