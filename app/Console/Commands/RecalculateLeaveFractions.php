<?php

namespace App\Console\Commands;

use App\Models\LeaveRequest;
use App\Models\ShiftSchedule;
use App\Services\LeaveFractionCalculator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecalculateLeaveFractions extends Command
{
    protected $signature = 'leave:recalculate-fractions {--apply : Ghi thay đổi vào DB (mặc định chỉ báo cáo)}';

    protected $description = 'Tính lại day_fraction của đơn "Nghỉ theo ca cụ thể" theo giờ công chuẩn của từng ca (mỗi ngày tối đa 1)';

    public function handle(LeaveFractionCalculator $calculator): int
    {
        $apply   = (bool) $this->option('apply');
        $changed = 0;
        $rows    = [];

        LeaveRequest::with(['employee:id,name', 'shiftSchedules.shift'])
            ->where('is_partial_day', true)
            ->whereHas('shiftSchedules')
            ->orderBy('id')
            ->chunkById(200, function ($leaves) use ($calculator, $apply, &$changed, &$rows) {
                foreach ($leaves as $leave) {
                    $selectedIds = $leave->shiftSchedules->pluck('id');
                    $resolved    = $calculator->resolve(
                        $leave->shiftSchedules,
                        ShiftSchedule::with('shift')
                            ->where('employee_id', $leave->employee_id)
                            ->whereIn('work_date', $leave->shiftSchedules->map(fn($s) => $s->work_date->toDateString())->unique())
                            ->where('status', 'scheduled')
                            ->whereNotIn('id', $selectedIds)
                            ->get()
                    );
                    // Chỉ cập nhật tỉ lệ của các ca ĐÃ nằm trong đơn; ca trùng giờ chưa nghỉ kèm (đơn cũ)
                    // chỉ được báo cáo, không tự gắn thêm/huỷ.
                    $unlinkedSiblings = $resolved['siblings']->count();
                    $fractions        = array_intersect_key($resolved['fractions'], $selectedIds->flip()->all());
                    $newTotal         = round(array_sum($fractions), 2);
                    $oldTotal  = round((float) $leave->day_fraction, 2);

                    $pivotChanged = $leave->shiftSchedules->contains(
                        fn($s) => round((float) $s->pivot->day_fraction, 2) !== ($fractions[$s->id] ?? 0.0)
                    );

                    if (!$pivotChanged && $newTotal === $oldTotal) {
                        continue;
                    }

                    $changed++;
                    $rows[] = [
                        $leave->code,
                        $leave->employee?->name ?? '—',
                        $leave->type . '/' . $leave->status,
                        $oldTotal,
                        $newTotal,
                        $leave->type === 'annual' && $leave->status === 'approved'
                            ? sprintf('%+.2f ngày phép', $newTotal - $oldTotal)
                            : '',
                        $unlinkedSiblings ?: '',
                    ];

                    if ($apply) {
                        DB::transaction(function () use ($leave, $fractions, $newTotal) {
                            foreach ($fractions as $scheduleId => $fraction) {
                                $leave->shiftSchedules()->updateExistingPivot($scheduleId, ['day_fraction' => $fraction]);
                            }
                            $leave->update(['day_fraction' => $newTotal]);
                        });
                    }
                }
            });

        if ($rows) {
            $this->table(['Mã đơn', 'Nhân viên', 'Loại/Trạng thái', 'Cũ', 'Mới', 'Ảnh hưởng quỹ phép', 'Ca trùng giờ chưa nghỉ kèm'], $rows);
        }

        $this->info(($apply ? 'Đã cập nhật ' : 'Cần cập nhật ') . "{$changed} đơn." . ($apply || !$changed ? '' : ' Chạy lại với --apply để ghi.'));

        return self::SUCCESS;
    }
}
