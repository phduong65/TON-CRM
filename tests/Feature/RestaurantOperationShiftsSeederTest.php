<?php

namespace Tests\Feature;

use App\Models\Shift;
use Database\Seeders\RestaurantOperationShiftsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RestaurantOperationShiftsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_twelve_shifts_and_is_idempotent(): void
    {
        $this->seed(RestaurantOperationShiftsSeeder::class);
        $this->seed(RestaurantOperationShiftsSeeder::class);

        $this->assertSame(12, Shift::count());
    }

    public function test_small_split_shifts_sum_to_one_workday(): void
    {
        $this->seed(RestaurantOperationShiftsSeeder::class);

        $a = Shift::where('code', 'CANGAY-1216')->firstOrFail();
        $b = Shift::where('code', 'CANGAY-1800')->firstOrFail();

        $this->assertSame(240, $a->durationMinutes());
        $this->assertSame(360, $b->durationMinutes());
        $this->assertTrue($b->is_overnight);
        // Hai ca nhỏ cộng lại đúng 1 công (4/10 + 6/10), không phải 2 công.
        $this->assertEqualsWithDelta(1.0, $a->durationMinutes() / 60 / $a->standardWorkHours() + $b->durationMinutes() / 60 / $b->standardWorkHours(), 0.001);
    }

    public function test_overnight_flags_split_break_and_part_time(): void
    {
        $this->seed(RestaurantOperationShiftsSeeder::class);

        foreach (['TOI-1400', 'TOI-1500', 'TOI-1800'] as $code) {
            $this->assertTrue(Shift::where('code', $code)->firstOrFail()->is_overnight, $code);
        }
        $this->assertFalse(Shift::where('code', 'SANG-1200')->firstOrFail()->is_overnight);

        // Ca tối 18:00–00:00 = 6 giờ (không bị tính âm/0 do qua nửa đêm).
        $this->assertSame(360, Shift::where('code', 'TOI-1800')->firstOrFail()->durationMinutes());

        // Ca gãy: 12h trừ nghỉ 2h = 10h, nghỉ bắt đầu 15:00.
        $gay = Shift::where('code', 'CANGAY-1022')->firstOrFail();
        $this->assertSame(600, $gay->durationMinutes());
        $this->assertSame('15:00', $gay->breakStart());

        $this->assertSame('parttime', Shift::where('code', 'PT-1823')->firstOrFail()->shift_type);
    }
}
