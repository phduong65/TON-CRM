<?php

namespace Tests\Unit;

use App\Models\AttendanceLog;
use App\Models\ShiftSchedule;
use App\Services\AttendanceStreakTreeService;
use Carbon\Carbon;
use Tests\TestCase;

class AttendanceStreakTreeServiceTest extends TestCase
{
    public function test_month_boundary_resets_points_even_when_previous_month_had_check_ins(): void
    {
        $tree = $this->service()->fromSchedules(collect([
            $this->schedule('2026-11-02', 0),
            $this->schedule('2026-10-31', 0),
            $this->schedule('2026-10-30', 0),
        ]), Carbon::parse('2026-11-02 14:00:00'));

        $this->assertSame(1, $tree['points']);
        $this->assertSame('sprout', $tree['stage']);
        $this->assertSame(33, $tree['progress_percent']);
        $this->assertSame(2, $tree['points_to_next']);
        $this->assertSame('11/2026', $tree['month']);
    }

    public function test_late_check_in_wilts_tree_and_next_on_time_day_starts_from_sprout(): void
    {
        $schedules = collect([
            $this->schedule('2026-11-02', 12),
            $this->schedule('2026-10-31', 0),
        ]);

        $wilted = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-02 14:00:00'));
        $this->assertSame(0, $wilted['count']);
        $this->assertSame('wilted', $wilted['stage']);
        $this->assertSame(12, $wilted['late_minutes']);

        $recovered = $this->service()->fromSchedules(
            $schedules->push($this->schedule('2026-11-03', 0)),
            Carbon::parse('2026-11-03 14:00:00')
        );
        $this->assertSame(1, $recovered['count']);
        $this->assertSame('sprout', $recovered['stage']);
    }

    public function test_unchecked_shifts_and_days_off_do_not_break_streak_or_earn_points(): void
    {
        $approvedOff = $this->schedule('2026-11-02');
        $approvedOff->status = 'cancelled';

        $preserved = $this->service()->fromSchedules(collect([
            $this->schedule('2026-11-01', 0),
            $approvedOff,
            $this->schedule('2026-11-03'),
            $this->schedule('2026-11-04', 0),
        ]), Carbon::parse('2026-11-04 14:00:00'));

        $this->assertSame(2, $preserved['count']);
        $this->assertSame('sprout', $preserved['stage']);
        $this->assertSame('2026-11-04', $preserved['last_date']);

        $onLeaveToday = $this->service()->fromSchedules(collect([
            $this->schedule('2026-11-01', 0),
            $approvedOff,
        ]), Carbon::parse('2026-11-02 14:00:00'));
        $this->assertSame(1, $onLeaveToday['count']);
        $this->assertSame('sprout', $onLeaveToday['stage']);
    }

    public function test_penguin_grows_at_point_milestones_and_uses_penguin_images(): void
    {
        $schedules = collect();
        for ($day = 1; $day <= 21; $day++) {
            $schedules->push($this->schedule(sprintf('2026-11-%02d', $day), 0));
        }

        $seven = $this->service()->fromSchedules(
            $schedules->filter(fn (ShiftSchedule $schedule) => $schedule->work_date->day <= 7),
            Carbon::parse('2026-11-07 14:00:00'),
            'penguin'
        );
        $this->assertSame(7, $seven['points']);
        $this->assertSame('bud', $seven['stage']);
        $this->assertSame('assets/images/streak-characters/penguin/scarf.png', $seven['image']);
        $this->assertSame(14, $seven['next_milestone']);

        $mature = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-21 14:00:00'), 'penguin');
        $this->assertSame(21, $mature['points']);
        $this->assertSame('mature', $mature['stage']);
        $this->assertNull($mature['next_milestone']);

        $newMonth = $this->service()->fromSchedules($schedules, Carbon::parse('2026-12-01 08:00:00'), 'penguin');
        $this->assertSame(0, $newMonth['points']);
        $this->assertSame('seed', $newMonth['stage']);
    }

    public function test_attendance_rank_uses_lifetime_points_independently_of_monthly_streak(): void
    {
        $expected = [
            0 => ['Tân binh đúng giờ', 'rookie', 150],
            150 => ['Dân chuyên cần', 'regular', 150],
            300 => ['Cao thủ báo thức', 'pro', 300],
            600 => ['Siêu nhân đúng giờ', 'master', 300],
            900 => ['Huyền thoại chấm công', 'legend', 0],
        ];

        foreach ($expected as $points => [$name, $image, $remaining]) {
            $rank = $this->service()->fromSchedules(collect(), Carbon::parse('2026-11-01 14:00:00'), rankPoints: $points);
            $this->assertSame(0, $rank['count']);
            $this->assertSame($points, $rank['rank_points']);
            $this->assertSame($name, $rank['rank_name']);
            $this->assertSame('assets/images/attendance-ranks/' . $image . '.png', $rank['rank_image']);
            $this->assertSame($remaining, $rank['rank_points_to_next']);
            $this->assertSame($points === 900 ? null : $points + $remaining, $rank['rank_target_points']);
            $this->assertSame($points === 900 ? 100 : (int) round($points / ($points + $remaining) * 100), $rank['rank_progress_percent']);
        }

        $late = $this->service()->fromSchedules(
            collect([$this->schedule('2026-11-02', 12)]),
            Carbon::parse('2026-11-02 14:00:00'),
            rankPoints: 290
        );
        $this->assertSame('wilted', $late['stage']);
        $this->assertSame(0, $late['count']);
        $this->assertSame('Dân chuyên cần', $late['rank_name']);
        $this->assertSame(290, $late['rank_points']);
        $this->assertSame(10, $late['rank_points_to_next']);
    }

    public function test_red_helmet_rabbit_has_distinct_images_for_growth_stages(): void
    {
        $schedules = collect();
        for ($day = 1; $day <= 21; $day++) {
            $schedules->push($this->schedule(sprintf('2026-11-%02d', $day), 0));
        }

        $first = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-01 14:00:00'), 'rabbit');
        $seven = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-07 14:00:00'), 'rabbit');
        $mature = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-21 14:00:00'), 'rabbit');

        $this->assertSame('Thỏ mũ đỏ', $seven['character_name']);
        $this->assertSame('assets/images/streak-characters/rabbit/sprout.png', $first['image']);
        $this->assertSame('assets/images/streak-characters/rabbit/bud.png', $seven['image']);
        $this->assertSame('assets/images/streak-characters/rabbit/mature.png', $mature['image']);
        $this->assertSame(21, $mature['points']);
    }

    public function test_fluffy_and_duck_have_their_own_growth_assets(): void
    {
        $schedules = collect();
        for ($day = 1; $day <= 7; $day++) {
            $schedules->push($this->schedule(sprintf('2026-11-%02d', $day), 0));
        }

        foreach (['fluffy', 'duck'] as $character) {
            $result = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-07 14:00:00'), $character);
            $this->assertSame(7, $result['points']);
            $this->assertSame('assets/images/streak-characters/' . $character . '/bud.png', $result['image']);
        }
    }

    public function test_new_mascots_use_dedicated_lost_streak_images(): void
    {
        $schedules = collect([$this->schedule('2026-11-02', 12)]);

        foreach (['rabbit', 'fluffy', 'duck'] as $character) {
            $result = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-02 14:00:00'), $character);
            $this->assertSame('wilted', $result['stage']);
            $this->assertSame('assets/images/streak-characters/' . $character . '/wilted.png', $result['image']);
            $this->assertSame(0, $result['progress_percent']);
            $this->assertNotEmpty($result['quote']);
        }
    }

    public function test_shin_has_growth_and_angry_lost_streak_states(): void
    {
        $onTime = $this->service()->fromSchedules(
            collect([$this->schedule('2026-11-01', 0)]),
            Carbon::parse('2026-11-01 14:00:00'),
            'shin'
        );
        $this->assertSame('Shin', $onTime['character_name']);
        $this->assertSame('assets/images/streak-characters/shin/sprout.png', $onTime['image']);
        $this->assertSame(33, $onTime['progress_percent']);

        $late = $this->service()->fromSchedules(
            collect([$this->schedule('2026-11-02', 10)]),
            Carbon::parse('2026-11-02 14:00:00'),
            'shin'
        );
        $this->assertSame('wilted', $late['stage']);
        $this->assertSame('assets/images/streak-characters/shin/wilted.png', $late['image']);
        $this->assertStringContainsString('đang dỗi', $late['quote']);
    }

    public function test_original_animal_mascots_have_dedicated_lost_streak_images(): void
    {
        $schedules = collect([$this->schedule('2026-11-02', 12)]);

        foreach (['dog', 'cat', 'penguin'] as $character) {
            $result = $this->service()->fromSchedules($schedules, Carbon::parse('2026-11-02 14:00:00'), $character);
            $this->assertSame('wilted', $result['stage']);
            $this->assertSame('assets/images/streak-characters/' . $character . '/wilted.png', $result['image']);
            $this->assertSame(0, $result['progress_percent']);
        }
    }

    public function test_seven_color_rabbit_advances_and_sulks_when_streak_breaks(): void
    {
        $onTimeSchedules = collect();
        for ($day = 1; $day <= 7; $day++) {
            $onTimeSchedules->push($this->schedule(sprintf('2026-11-%02d', $day), 0));
        }

        $onTime = $this->service()->fromSchedules($onTimeSchedules, Carbon::parse('2026-11-07 14:00:00'), 'seven_color_rabbit');
        $this->assertSame('Thỏ Bảy Màu', $onTime['character_name']);
        $this->assertSame('assets/images/streak-characters/seven_color_rabbit/bud.png', $onTime['image']);
        $this->assertSame(14, $onTime['next_milestone']);

        $late = $this->service()->fromSchedules(collect([$this->schedule('2026-11-08', 10)]), Carbon::parse('2026-11-08 14:00:00'), 'seven_color_rabbit');
        $this->assertSame('wilted', $late['stage']);
        $this->assertSame('assets/images/streak-characters/seven_color_rabbit/wilted.png', $late['image']);
        $this->assertSame(0, $late['progress_percent']);
        $this->assertStringContainsString('dỗi', $late['quote']);
    }

    private function service(): AttendanceStreakTreeService
    {
        return new AttendanceStreakTreeService();
    }

    private function schedule(string $date, ?int $lateMinutes = null): ShiftSchedule
    {
        $schedule = new ShiftSchedule(['work_date' => $date, 'status' => 'scheduled']);
        $schedule->setRelation('attendanceLog', $lateMinutes === null ? null : new AttendanceLog([
            'check_in_at' => $date . ' 09:00:00',
            'late_minutes' => $lateMinutes,
        ]));

        return $schedule;
    }
}
