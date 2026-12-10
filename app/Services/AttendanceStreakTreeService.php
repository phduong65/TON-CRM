<?php

namespace App\Services;

use App\Models\ShiftSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AttendanceStreakTreeService
{
    public const CHARACTERS = [
        'tree' => 'Cây xanh',
        'penguin' => 'Chim cánh cụt',
        'dog' => 'Chó con',
        'cat' => 'Mèo con',
        'rabbit' => 'Thỏ mũ đỏ',
        'fluffy' => 'Bé Bông',
        'duck' => 'Vịt ủng vàng',
        'shin' => 'Shin',
        'seven_color_rabbit' => 'Thỏ Bảy Màu',
    ];

    private const MILESTONES = [1, 3, 7, 14, 21];

    public const RANKS = [
        0 => ['name' => 'Tân binh đúng giờ', 'image' => 'rookie', 'days' => 0],
        150 => ['name' => 'Dân chuyên cần', 'image' => 'regular', 'days' => 15],
        300 => ['name' => 'Cao thủ báo thức', 'image' => 'pro', 'days' => 30],
        600 => ['name' => 'Siêu nhân đúng giờ', 'image' => 'master', 'days' => 60],
        900 => ['name' => 'Huyền thoại chấm công', 'image' => 'legend', 'days' => 90],
    ];

    /**
     * Award one point per scheduled day with an on-time check-in this month.
     * Days without check-in, including approved leave, earn no point but do not break the streak.
     * Only an actual late check-in breaks it.
     */
    public function forEmployee(int $employeeId, ?Carbon $asOf = null, string $character = 'tree'): array
    {
        $asOf ??= Carbon::now('Asia/Ho_Chi_Minh');

        $schedules = ShiftSchedule::query()
            ->where('employee_id', $employeeId)
            ->where('status', 'scheduled')
            ->whereBetween('work_date', [$asOf->copy()->startOfMonth()->toDateString(), $asOf->toDateString()])
            ->with('attendanceLog')
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->get();

        $rankPoints = app(AttendanceRankService::class)->pointsForEmployee($employeeId, $asOf);

        return $this->fromSchedules($schedules, $asOf, $character, $rankPoints);
    }

    /** @param Collection<int, ShiftSchedule> $schedules */
    public function fromSchedules(Collection $schedules, Carbon $asOf, string $character = 'tree', int $rankPoints = 0): array
    {
        $today = $asOf->toDateString();
        $firstDay = $asOf->copy()->startOfMonth()->toDateString();
        $streak = 0;
        $latestDate = null;

        foreach ($schedules->groupBy(fn (ShiftSchedule $schedule) => $schedule->work_date->toDateString())->sortKeysDesc() as $date => $daySchedules) {
            if ($date > $today || $date < $firstDay) {
                continue;
            }

            $workingSchedules = $daySchedules->reject(fn (ShiftSchedule $schedule) =>
                $schedule->status !== 'scheduled' || ($schedule->attendanceLog?->isHoliday() ?? false)
            );
            if ($workingSchedules->isEmpty()) {
                continue;
            }

            $lateLog = $workingSchedules->first(fn (ShiftSchedule $schedule) =>
                $schedule->attendanceLog?->check_in_at && ($schedule->attendanceLog->late_minutes ?? 0) > 0
            )?->attendanceLog;

            if ($lateLog) {
                if ($streak === 0) {
                    return $this->result(0, 'wilted', $date, $asOf, $character, (int) $lateLog->late_minutes, $rankPoints);
                }

                break;
            }

            $hasCheckedIn = $workingSchedules->contains(fn (ShiftSchedule $schedule) =>
                (bool) $schedule->attendanceLog?->check_in_at
            );

            if (!$hasCheckedIn) {
                continue;
            }

            $streak++;
            $latestDate ??= $date;
        }

        return $this->result($streak, $this->stageFor($streak), $latestDate, $asOf, $character, 0, $rankPoints);
    }

    private function stageFor(int $streak): string
    {
        return match (true) {
            $streak >= 21 => 'mature',
            $streak >= 14 => 'young',
            $streak >= 7 => 'bud',
            $streak >= 3 => 'sapling',
            $streak >= 1 => 'sprout',
            default => 'seed',
        };
    }

    private function result(int $streak, string $stage, ?string $latestDate, Carbon $asOf, string $character, int $lateMinutes = 0, int $rankPoints = 0): array
    {
        $character = array_key_exists($character, self::CHARACTERS) ? $character : 'tree';
        $treeImages = [
            'seed' => 'seed', 'sprout' => 'sprout', 'sapling' => 'sapling',
            'bud' => 'young-tree', 'young' => 'mature-tree', 'mature' => 'mature-tree', 'wilted' => 'wilted',
        ];
        $penguinImages = [
            'seed' => 'egg', 'sprout' => 'hatchling', 'sapling' => 'chick',
            'bud' => 'scarf', 'young' => 'explorer', 'mature' => 'crowned', 'wilted' => 'wilted',
        ];
        $image = match ($character) {
            'penguin' => 'assets/images/streak-characters/penguin/' . $penguinImages[$stage] . '.png',
            'dog', 'cat', 'rabbit', 'fluffy', 'duck', 'shin', 'seven_color_rabbit' => 'assets/images/streak-characters/' . $character . '/' . $stage . '.png',
            default => 'assets/images/streak-tree/' . $treeImages[$stage] . '.png',
        };
        $stageLabels = [
            'tree' => ['seed' => 'Hạt mầm', 'sprout' => 'Mầm non', 'sapling' => 'Cây non', 'bud' => 'Nụ mới', 'young' => 'Cây đang lớn', 'mature' => 'Cây trưởng thành', 'wilted' => 'Cây đang héo'],
            'penguin' => ['seed' => 'Trứng nhỏ', 'sprout' => 'Vừa nở', 'sapling' => 'Chim non', 'bud' => 'Nụ vui', 'young' => 'Nhà thám hiểm', 'mature' => 'Chim trưởng thành', 'wilted' => 'Chim đang khóc'],
            'dog' => ['seed' => 'Chó con', 'sprout' => 'Bước đầu', 'sapling' => 'Chó nhỏ', 'bud' => 'Nụ vui', 'young' => 'Nhà thám hiểm', 'mature' => 'Trưởng thành', 'wilted' => 'Cún buồn xỉu'],
            'cat' => ['seed' => 'Mèo con', 'sprout' => 'Bước đầu', 'sapling' => 'Mèo nhỏ', 'bud' => 'Nụ vui', 'young' => 'Nhà thám hiểm', 'mature' => 'Trưởng thành', 'wilted' => 'Mèo đang dỗi'],
            'rabbit' => ['seed' => 'Ngủ nướng', 'sprout' => 'Bật dậy', 'sapling' => 'Điệu bước', 'bud' => 'Selfie nào', 'young' => 'Lướt ván', 'mature' => 'Quẩy chiến thắng', 'wilted' => 'Xịt streak rồi'],
            'fluffy' => ['seed' => 'Ôm quả mọng', 'sprout' => 'Vươn vai', 'sapling' => 'Lộn nhào', 'bud' => 'Lén lút', 'young' => 'Nhảy dây', 'mature' => 'DJ Bông', 'wilted' => 'Rớt quả mọng'],
            'duck' => ['seed' => 'Ngủ gật', 'sprout' => 'Tập đi', 'sapling' => 'Mê mì', 'bud' => 'Đeo kính ngầu', 'young' => 'Lướt ván', 'mature' => 'Sân khấu của Vịt', 'wilted' => 'Đội mưa xịt streak'],
            'shin' => ['seed' => 'Ngủ nướng', 'sprout' => 'Bật dậy', 'sapling' => 'Điệu nhảy tếu', 'bud' => 'Hóa ếch', 'young' => 'Tặng hoa', 'mature' => 'Ăn mừng', 'wilted' => 'Shin đang dỗi'],
            'seven_color_rabbit' => ['seed' => 'Nằm lướt điện thoại', 'sprout' => 'Ngơ ngác chào đời', 'sapling' => 'Núp sau thùng', 'bud' => 'Lạc vào cầu vồng', 'young' => 'Lén nhìn qua hàng rào', 'mature' => 'Quẩy xích đu', 'wilted' => 'Thỏ tức rớt nước mắt'],
        ];
        $nextMilestone = collect(self::MILESTONES)->first(fn (int $milestone) => $milestone > $streak);
        $pointsToNext = $nextMilestone === null ? 0 : $nextMilestone - $streak;
        $progressPercent = $nextMilestone === null ? 100 : (int) round($streak / $nextMilestone * 100);
        $quotes = [
            'tree' => ['start' => 'Cho cây một lần đúng giờ, cây sẽ bật mầm liền!', 'grow' => 'Thêm %d ngày đúng giờ nữa là cây lên dáng mới. Tưới bằng sự đúng giờ nha!', 'mature' => 'Cây đã lớn hết cỡ rồi. Giữ streak cho xanh mãi nhé!', 'wilted' => 'Cây đang dỗi vì đi trễ rồi. Lần tới đúng giờ để cây vui lại nha!'],
            'penguin' => ['start' => 'Chim đang chờ cú check-in đầu tiên đó!', 'grow' => 'Còn %d ngày đúng giờ nữa để chim đổi diện mạo. Lên lịch thôi!', 'mature' => 'Chim đạt đỉnh tháng này rồi. Giữ phong độ nha!', 'wilted' => 'Chim đang giận dỗi đó. Lần tới đúng giờ dỗ chim nha!'],
            'dog' => ['start' => 'Cún đang ngóng bạn check-in đúng giờ nè!', 'grow' => 'Thêm %d ngày đúng giờ nữa, cún mở khóa dáng mới. Gâu gâu!', 'mature' => 'Cún max level tháng này rồi. Đỉnh quá trời!', 'wilted' => 'Cún xụ mặt rồi. Mai đúng giờ cho cún vẫy đuôi lại nha!'],
            'cat' => ['start' => 'Mèo giả vờ không chờ, nhưng có chờ nha!', 'grow' => 'Còn %d ngày đúng giờ nữa là mèo chịu khoe dáng mới đó!', 'mature' => 'Mèo đã max level. Xin một tràng pháo tay nào!', 'wilted' => 'Mèo giận thật rồi đó. Check-in đúng giờ để làm hòa nha!'],
            'rabbit' => ['start' => 'Thỏ đã đội mũ sẵn rồi. Check-in đúng giờ thôi!', 'grow' => 'Còn %d ngày đúng giờ nữa, Thỏ mở khóa trò mới. Quẩy lên!', 'mature' => 'Thỏ max level và đang quẩy banh nóc!', 'wilted' => 'Ủa alo, streak đâu rồi? Thỏ đang dỗi! Lần tới đúng giờ để làm hòa nha.'],
            'fluffy' => ['start' => 'Bông ôm quả mọng chờ bạn mở streak nè!', 'grow' => 'Thêm %d ngày đúng giờ nữa, Bông bật mode tinh nghịch mới!', 'mature' => 'DJ Bông lên sóng rồi. Streak này quá cháy!', 'wilted' => 'Bông khóc rớt cả quả mọng rồi. Lần tới đúng giờ dỗ Bông nha!'],
            'duck' => ['start' => 'Vịt mang ủng rồi, còn chờ bạn check-in thôi!', 'grow' => 'Còn %d ngày đúng giờ nữa, Vịt lên level mới. Quạc quạc!', 'mature' => 'Vịt lên sân khấu rồi. Bạn là fan cứng số một!', 'wilted' => 'Quạc! Vịt giận dỗi đội mưa luôn. Lần tới đúng giờ chuộc lỗi nha!'],
            'shin' => ['start' => 'Shin đang ngủ nướng. Check-in đúng giờ gọi dậy nào!', 'grow' => 'Thêm %d ngày đúng giờ nữa, Shin lại bày trò mới. Nhanh lên nha!', 'mature' => 'Shin ăn mừng banh nóc rồi. Bạn đỉnh thật đó!', 'wilted' => 'Hứ! Shin đang dỗi vì xịt streak. Lần tới đúng giờ làm hòa nha!'],
            'seven_color_rabbit' => ['start' => 'Thỏ còn nằm lướt điện thoại nè. Check-in đúng giờ gọi dậy nào!', 'grow' => 'Còn %d ngày đúng giờ nữa Thỏ lại bày trò lầy mới. Cố lên nha!', 'mature' => 'Thỏ quẩy xích đu hết cỡ rồi. Streak này đỉnh chóp!', 'wilted' => 'Ủa rồi streak đâu? Thỏ dỗi đến rớt nước mắt luôn! Lần tới đúng giờ dỗ Thỏ nha.'],
        ];
        $quote = match (true) {
            $stage === 'wilted' => $quotes[$character]['wilted'],
            $streak === 0 => $quotes[$character]['start'],
            $nextMilestone === null => $quotes[$character]['mature'],
            default => sprintf($quotes[$character]['grow'], $pointsToNext),
        };
        $rankPoints = max(0, $rankPoints);
        $rankMilestone = collect(array_keys(self::RANKS))->last(fn (int $milestone) => $rankPoints >= $milestone);
        $rank = self::RANKS[$rankMilestone];
        $nextRankMilestone = collect(array_keys(self::RANKS))->first(fn (int $milestone) => $milestone > $rankPoints);

        return [
            'count' => $streak,
            'points' => $streak,
            'stage' => $stage,
            'stage_label' => $stageLabels[$character][$stage],
            'character' => $character,
            'character_name' => self::CHARACTERS[$character],
            'image' => $image,
            'last_date' => $latestDate,
            'late_minutes' => $lateMinutes,
            'month' => $asOf->format('m/Y'),
            'next_milestone' => $nextMilestone,
            'points_to_next' => $pointsToNext,
            'progress_percent' => $progressPercent,
            'quote' => $quote,
            'rank_points' => $rankPoints,
            'rank_points_to_next' => $nextRankMilestone === null ? 0 : $nextRankMilestone - $rankPoints,
            'rank_target_points' => $nextRankMilestone,
            'rank_progress_percent' => $nextRankMilestone === null ? 100 : (int) round(min(100, $rankPoints / $nextRankMilestone * 100)),
            'rank_name' => $rank['name'],
            'rank_key' => $rank['image'],
            'rank_image' => 'assets/images/attendance-ranks/' . $rank['image'] . '.png',
            'next_rank_name' => $nextRankMilestone === null ? null : self::RANKS[$nextRankMilestone]['name'],
            'milestones' => self::MILESTONES,
        ];
    }
}
