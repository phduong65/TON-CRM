<?php

namespace App\Http\Controllers;

use App\Http\Requests\Insurance\InsuranceChangeReportRequest;
use App\Models\InsuranceChangeReport;
use Illuminate\Support\Facades\DB;

/** Đánh dấu biến động BHXH đã báo cơ quan. Bấm lần hai không đổi gì (giữ thời điểm báo đầu tiên). */
class InsuranceChangesController extends Controller
{
    public function report(InsuranceChangeReportRequest $request, InsuranceChangeReport $change)
    {
        $marked = DB::transaction(function () use ($request, $change) {
            $row = InsuranceChangeReport::query()->lockForUpdate()->findOrFail($change->id);
            if ($row->isReported()) {
                return false;
            }
            // Báo lại bản ghi đã mở lại: ghi chú mới NỐI vào ghi chú cũ; số tham chiếu chỉ đổi khi người dùng nhập (số cũ nằm ở previous_reference_no).
            $note = trim((string) $request->input('note'));
            $row->update([
                'reported_at' => now(), 'reported_by' => $request->user()->id, 'resubmit_required' => false,
                // Biến động "không còn đúng" đã được HR xử lý thì ghi nhận đã xử lý để lần tính lại sau không đánh dấu lại.
                'resubmit_reason' => $row->resubmit_reason === 'invalid' ? 'invalid_resolved' : null,
                'reference_no' => $request->filled('reference_no') ? trim((string) $request->input('reference_no')) : $row->reference_no,
                'note' => $note === '' ? $row->note : mb_substr(trim(($row->note ? $row->note.' | ' : '').$note), 0, 2000),
            ]);
            // Nhật ký không ghi số tiền; số tham chiếu và ghi chú không đưa vào mô tả.
            activity()->useLog('insurance')->performedOn($row)->causedBy($request->user())
                ->withProperties(['branch_id' => $row->branch_id, 'employee_id' => $row->employee_id, 'period_start' => $row->period_start->toDateString(), 'change_type' => $row->change_type])
                ->log('reported_insurance_change');

            return true;
        });

        return redirect()->route('insurance.index', ['branch' => $change->branch_id, 'month' => $change->period_start->format('Y-m'), 'tab' => 'changes'])
            ->with('success', $marked ? 'Đã đánh dấu đã báo cơ quan BHXH.' : 'Biến động này đã được đánh dấu đã báo trước đó.');
    }
}
