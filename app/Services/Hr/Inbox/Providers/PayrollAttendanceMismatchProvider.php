<?php

namespace App\Services\Hr\Inbox\Providers;

use App\Models\PayrollBranchSetting;
use App\Models\PayrollPeriod;
use App\Services\Hr\Inbox\HrInboxContext;
use Illuminate\Support\Facades\DB;

/**
 * Bảng lương lệch chấm công: (1) kỳ đã chốt/duyệt có chấm công hoặc xác nhận công đổi sau khi chốt;
 * (2) kỳ đang mở còn bảng công chưa xác nhận khi gần ngày trả lương. Chỉ người có quyền xem bảng lương thấy.
 * Mô tả không chứa số tiền. Số query cố định (gộp theo kỳ, không theo nhân viên).
 */
class PayrollAttendanceMismatchProvider extends AbstractProvider
{
    protected string $type = 'payroll_attendance_mismatch';

    protected string $label = 'Bảng lương lệch chấm công';

    protected string $category = 'payroll';

    protected array $params = ['days' => 3];

    protected array $rules = ['days' => ['label' => 'Nhắc trước ngày trả lương khi còn bảng công chưa xác nhận (ngày)', 'rules' => 'integer|min:0|max:30']];

    public function collect(HrInboxContext $ctx): iterable
    {
        if (! $ctx->user->can('view-payroll')) {
            return;
        }
        $periods = PayrollPeriod::query()->with('branch:id,name')->whereIn('status', ['open', 'locked', 'approved'])
            ->whereDate('period_start', '>=', $ctx->today->subMonths(3)->startOfMonth()->toDateString())
            ->when($ctx->branchIds !== null, fn ($q) => $q->whereIn('branch_id', $ctx->branchIds))
            ->get(['id', 'branch_id', 'period_start', 'period_end', 'status', 'locked_at']);
        if ($periods->isEmpty()) {
            return;
        }
        $frozenIds = $periods->where('status', '!=', 'open')->pluck('id')->all();
        $openIds = $periods->where('status', 'open')->pluck('id')->all();

        $changed = $frozenIds === [] ? collect() : $this->changedAfterLock($frozenIds);
        $unconfirmed = $openIds === [] ? collect() : $this->unconfirmed($openIds);
        $payDays = PayrollBranchSetting::query()->whereIn('branch_id', $periods->pluck('branch_id'))->pluck('pay_day', 'branch_id');
        $horizon = $ctx->today->addDays((int) $ctx->param('days', 3));

        foreach ($periods as $p) {
            $label = $p->period_start->format('m/Y');
            $name = $p->branch?->name ?? 'Chi nhánh';
            if ($changed->has($p->id)) {
                yield $this->task("payroll_mismatch:{$p->id}", 'urgent', "{$name}: chấm công tháng {$label} thay đổi sau khi chốt lương",
                    'Có dữ liệu chấm công hoặc xác nhận công được cập nhật sau lúc chốt. Số liệu đã chốt không đổi; hãy đối chiếu và mở lại nếu cần.',
                    'Chốt lúc '.$p->locked_at?->format('d/m/Y H:i'), null, null,
                    ['payroll.reconcile', ['period' => $p->id], 'Đối chiếu', 'view-payroll'], null, null, (int) $p->branch_id, $name);

                continue;
            }
            $count = (int) ($unconfirmed[$p->id] ?? 0);
            $payDay = $payDays->get($p->branch_id);
            if ($count > 0 && $payDay) {
                $next = $p->period_start->copy()->addMonthNoOverflow();
                $due = $next->copy()->day(min((int) $payDay, $next->daysInMonth));
                if ($due->toDateString() <= $horizon->toDateString()) {
                    yield $this->task("payroll_mismatch:{$p->id}", 'urgent', "{$name}: còn nhân viên chưa xác nhận bảng công tháng {$label}",
                        "Còn {$count} nhân viên chưa xác nhận bảng công, sắp đến ngày trả lương {$due->format('d/m/Y')}.",
                        'Hạn trả lương '.$due->format('d/m/Y'), null, $this->day($due->toDateString()),
                        ['payroll.reconcile', ['period' => $p->id], 'Đối chiếu', 'view-payroll'], null, null, (int) $p->branch_id, $name);
                }
            }
        }
    }

    /** @return \Illuminate\Support\Collection<int, int> id kỳ => 1 */
    private function changedAfterLock(array $periodIds)
    {
        $logs = DB::table('attendance_logs as al')->join('payroll_lines as pl', 'pl.employee_id', '=', 'al.employee_id')
            ->join('payroll_periods as pp', 'pp.id', '=', 'pl.period_id')->whereIn('pp.id', $periodIds)
            ->whereColumn('al.work_date', '>=', 'pp.period_start')->whereColumn('al.work_date', '<=', 'pp.period_end')
            ->whereColumn('al.updated_at', '>', 'pp.locked_at')->select('pp.id')->distinct()->pluck('id');
        $ids = $logs->mapWithKeys(fn ($id) => [$id => 1]);

        // Xác nhận công đổi sau chốt: lọc đúng tháng/năm của kỳ trong PHP để không phụ thuộc hàm ngày riêng từng CSDL.
        $conf = DB::table('timesheet_confirmations as tc')->join('payroll_lines as pl', 'pl.employee_id', '=', 'tc.employee_id')
            ->join('payroll_periods as pp', 'pp.id', '=', 'pl.period_id')->whereIn('pp.id', $periodIds)
            ->whereColumn('tc.updated_at', '>', 'pp.locked_at')->select('pp.id', 'tc.month', 'tc.year', 'pp.period_start')->distinct()->get();
        foreach ($conf as $row) {
            if ((int) $row->month === (int) substr((string) $row->period_start, 5, 2) && (int) $row->year === (int) substr((string) $row->period_start, 0, 4)) {
                $ids->put($row->id, 1);
            }
        }

        return $ids;
    }

    /** @return \Illuminate\Support\Collection<int, int> id kỳ => số dòng chưa xác nhận công (2 query, không phụ thuộc số nhân viên) */
    private function unconfirmed(array $periodIds)
    {
        $lines = DB::table('payroll_lines as pl')->join('payroll_periods as pp', 'pp.id', '=', 'pl.period_id')->whereIn('pp.id', $periodIds)
            ->select('pl.employee_id', 'pp.id as period_id', 'pp.period_start')->get();
        $confirmed = DB::table('timesheet_confirmations')->where('status', 'confirmed')->whereIn('employee_id', $lines->pluck('employee_id')->unique())->get(['employee_id', 'month', 'year']);
        $set = $confirmed->mapWithKeys(fn ($c) => [$c->employee_id.'|'.(int) $c->year.'|'.(int) $c->month => true]);

        $out = [];
        foreach ($lines as $l) {
            $key = $l->employee_id.'|'.(int) substr((string) $l->period_start, 0, 4).'|'.(int) substr((string) $l->period_start, 5, 2);
            if (! $set->has($key)) {
                $out[$l->period_id] = ($out[$l->period_id] ?? 0) + 1;
            }
        }

        return collect($out);
    }
}
