<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeProfile;
use App\Models\InsuranceC12Record;
use App\Models\InsuranceChangeReport;
use App\Models\InsuranceMonthlyLine;
use App\Models\InsuranceUnitSetting;
use App\Models\PayrollBranchSetting;
use App\Models\PayrollParameter;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\TimesheetConfirmation;
use App\Models\User;
use App\Services\Hr\Insurance\C12ReconciliationService;
use App\Services\Hr\Insurance\InsuranceListService;
use App\Services\Hr\Payroll\PayoutService;
use App\Services\Hr\Payroll\PayrollPeriodService;
use App\Services\Hr\Payroll\StaffingSheetService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu mẫu Đợt C: M6b (Cơ cấu nhân sự tháng = bảng lương dự kiến).
 *
 * Yêu cầu đã chạy HrDotASampleSeeder (chi nhánh DSE, hợp đồng DA-HD-*). KHÔNG chạy trên MySQL local; chỉ dùng cho
 * môi trường dev/test. Chỉ THÊM, idempotent theo khoá tự nhiên: chỉ bổ sung lương/phụ cấp cho hợp đồng mẫu còn lương
 * cơ bản bằng 0 hoặc chưa có phụ cấp, mỗi (chi nhánh, tháng) chỉ tạo cơ cấu khi chưa có. Số tiền mẫu KHÔNG phải số pháp lý.
 */
class HrDotCSampleSeeder extends Seeder
{
    private const SAMPLE_BASE = 8500000;

    /** Dấu nhận diện hồ sơ ngân hàng giả do seeder tạo. */
    private const BANK_MARK = '[MẪU-M6D]';

    public function run(): void
    {
        $branch = Branch::query()->where('code', 'DSE')->first();
        $admin = User::query()->where('email', 'admin_dota@pcrm.test')->first();
        if (! $branch || ! $admin) {
            $this->command?->warn('HrDotCSampleSeeder: chạy HrDotASampleSeeder trước (cần chi nhánh DSE và tài khoản admin_dota).');

            return;
        }

        $this->call(PayrollStaffingPermissionsSeeder::class);
        $this->call(PayrollComponentSeeder::class);
        if (PayrollParameter::query()->count() === 0) {
            $this->call(PayrollParameterDefaultsSeeder::class);
        }

        $this->contracts();
        PayrollBranchSetting::query()->firstOrCreate(['branch_id' => $branch->id], ['wage_region' => 'I', 'staffing_due_day' => 5] + PayrollBranchSetting::defaults());

        $service = app(StaffingSheetService::class);
        $thisMonth = CarbonImmutable::today()->startOfMonth();
        $previous = $thisMonth->subMonthNoOverflow();

        $prevSheet = $this->sheet($branch->id, $previous);
        if (! $prevSheet) {
            $prevSheet = $service->create($branch, $previous, 'contracts', $admin);
            $prevSheet->update(['status' => 'approved', 'approved_by' => $admin->id, 'approved_at' => now()]);
        }
        if (! $this->sheet($branch->id, $thisMonth)) {
            $service->create($branch, $thisMonth, $prevSheet->isApproved() ? 'previous' : 'contracts', $admin);
        }

        $this->payroll($branch, $admin, $previous, $prevSheet);
        $this->payouts($branch, $admin, $previous);
        $this->insurance($branch, $previous);
    }

    /**
     * M7: thông tin đơn vị BHXH mẫu và, nếu kỳ lương mẫu đã chốt, danh sách đóng BHXH + một mẫu C12 CỐ Ý lệch số lao động + một biến động chưa báo.
     * Kỳ lương mẫu còn mở (tham số mẫu chưa xác nhận nên chưa chốt được) thì bỏ qua phần dòng bảo hiểm và ghi cảnh báo, không lỗi.
     */
    private function insurance(Branch $branch, CarbonImmutable $previous): void
    {
        $this->call(InsurancePermissionsSeeder::class);
        InsuranceUnitSetting::query()->firstOrCreate(['branch_id' => $branch->id], ['unit_code' => 'MAU-DSE-001', 'agency_name' => 'Cơ quan BHXH mẫu', 'pay_in_lieu_mode' => 'none',
            'payment_due_day' => 5, 'note' => '[MẪU-M7] Số liệu mẫu, không phải thông tin thật.']);

        $period = PayrollPeriod::query()->where('branch_id', $branch->id)->whereDate('period_start', $previous->toDateString())->first();
        if (! $period || ! $period->isFrozen()) {
            $this->command?->warn('HrDotCSampleSeeder: bỏ qua danh sách đóng BHXH mẫu (kỳ lương mẫu chưa được chốt).');

            return;
        }
        try {
            if (! InsuranceMonthlyLine::query()->where('period_id', $period->id)->exists()) {
                app(InsuranceListService::class)->materialize($period);
            }
            $line = InsuranceMonthlyLine::query()->where('period_id', $period->id)->where('is_insured', true)->orderBy('id')->first();
            if (! $line) {
                $this->command?->warn('HrDotCSampleSeeder: kỳ lương mẫu không có ai đóng bảo hiểm nên bỏ qua C12 và biến động mẫu.');

                return;
            }
            $totals = app(InsuranceListService::class)->fundTotals(InsuranceMonthlyLine::query()->where('period_id', $period->id));
            if (! InsuranceC12Record::query()->where('branch_id', $branch->id)->whereDate('period_start', $previous->toDateString())->exists()) {
                $record = InsuranceC12Record::query()->create(['branch_id' => $branch->id, 'period_start' => $previous->toDateString(), 'unit_code' => 'MAU-DSE-001',
                    'headcount' => $totals['headcount'] + 1, 'insured_salary_fund' => $totals['insured_salary_fund'], 'amount_due' => $totals['total'], 'prior_balance' => 0,
                    'late_interest' => 0, 'note' => '[MẪU-M7] Cố ý lệch số lao động để minh hoạ đối soát; không có file đính kèm.']);
                app(C12ReconciliationService::class)->reconcile($record);
            }
            InsuranceChangeReport::query()->firstOrCreate(['employee_id' => $line->employee_id, 'period_start' => $previous->toDateString(), 'change_type' => 'new'],
                ['branch_id' => $branch->id, 'from_salary' => null, 'to_salary' => $line->insured_salary, 'note' => '[MẪU-M7] Biến động mẫu chưa báo.']);
        } catch (\Throwable $e) {
            $this->command?->warn('HrDotCSampleSeeder: bỏ qua dữ liệu BHXH mẫu ('.$e->getMessage().').');
        }
    }

    /**
     * M6d: hồ sơ ngân hàng GIẢ cho vài nhân viên DA-* (tên ngân hàng có MARK để nhận diện, một người chọn tiền mặt) và, nếu kỳ lương mẫu đã duyệt,
     * một bảng chi chuyển khoản nháp + một bảng chi tiền mặt nháp. Kỳ mẫu thường chưa duyệt (tham số mẫu chưa xác nhận) nên bước lập bảng chi bị bỏ qua kèm cảnh báo.
     */
    private function payouts(Branch $branch, User $admin, CarbonImmutable $previous): void
    {
        $this->call(PayoutPermissionsSeeder::class);
        $employees = Employee::query()->where('branch_id', $branch->id)->where('code', 'like', 'DA-%')->orderBy('code')->get(['id', 'code', 'name']);
        foreach ($employees->take(6) as $i => $employee) {
            $profile = EmployeeProfile::query()->firstOrNew(['employee_id' => $employee->id]);
            if (str_contains((string) $profile->bank_name, self::BANK_MARK)) {
                continue;
            }
            if ($i === 5) {
                $profile->forceFill(['salary_payment_method' => 'cash']);
            } else {
                $profile->forceFill(['bank_name' => 'Ngân hàng mẫu '.self::BANK_MARK, 'bank_account' => '9704'.str_pad((string) $employee->id, 8, '0', STR_PAD_LEFT),
                    'bank_account_holder' => mb_strtoupper($employee->name), 'bank_branch' => 'Chi nhánh mẫu', 'salary_payment_method' => 'bank']);
            }
            $profile->save();
        }

        $period = PayrollPeriod::query()->where('branch_id', $branch->id)->whereDate('period_start', $previous->toDateString())->first();
        if (! $period || ! $period->isApproved()) {
            $this->command?->warn('HrDotCSampleSeeder: bỏ qua bảng chi lương mẫu (kỳ lương mẫu chưa được duyệt do tham số chưa xác nhận).');

            return;
        }
        if (PayrollPayoutBatch::query()->where('period_id', $period->id)->exists()) {
            return;
        }
        $service = app(PayoutService::class);
        $candidates = $service->candidates($period);
        $bank = $candidates->filter(fn ($c) => $c['method'] === 'bank' && $c['has_account'])->pluck('line.id')->all();
        $cash = $candidates->filter(fn ($c) => $c['method'] === 'cash' || $c['missing_account'])->pluck('line.id')->all();
        try {
            if ($bank !== []) {
                $service->create($period, 'bank', $bank, $admin);
            }
            if ($cash !== []) {
                $service->create($period, 'cash', $cash, $admin);
            }
        } catch (\Throwable $e) {
            $this->command?->warn('HrDotCSampleSeeder: bỏ qua bảng chi lương mẫu ('.$e->getMessage().').');
        }
    }

    /**
     * M6c: bảng lương tháng trước đi qua service (tính, xác nhận công, chốt có acknowledge). Tham số mẫu CHƯA xác nhận nên kỳ dừng ở "locked":
     * minh hoạ việc chặn duyệt. Không phát phiếu lương vì phiếu chỉ phát được khi kỳ đã duyệt.
     */
    private function payroll(Branch $branch, User $admin, CarbonImmutable $previous, PayrollStaffingSheet $prevSheet): void
    {
        if (! $prevSheet->isApproved() || PayrollPeriod::query()->where('branch_id', $branch->id)->whereDate('period_start', $previous->toDateString())->exists()) {
            return;
        }
        $this->call(PayrollPermissionsSeeder::class);
        $periods = app(PayrollPeriodService::class);
        try {
            $period = $periods->create($branch, $previous, $admin);
            $periods->calculate($period, $admin);
            foreach ($period->lines()->pluck('employee_id') as $employeeId) {
                TimesheetConfirmation::query()->firstOrCreate(
                    ['employee_id' => $employeeId, 'month' => (int) $previous->format('n'), 'year' => (int) $previous->format('Y')],
                    ['status' => 'confirmed', 'confirmed_by' => $admin->id, 'confirmed_at' => now(), 'is_proxy_confirmed' => true],
                );
            }
            $periods->lock($period->refresh(), $admin, true);
        } catch (\Throwable $e) {
            $this->command?->warn('HrDotCSampleSeeder: bỏ qua bảng lương mẫu ('.$e->getMessage().').');
        }
    }

    private function sheet(int $branchId, CarbonImmutable $month): ?PayrollStaffingSheet
    {
        return PayrollStaffingSheet::query()->where('branch_id', $branchId)->whereDate('period_start', $month->toDateString())->first();
    }

    private function contracts(): void
    {
        $rows = DB::table('employee_contracts')->where('number', 'like', 'DA-HD-%')->whereNull('deleted_at')->get(['id', 'base_salary', 'allowances', 'position_title']);
        foreach ($rows as $row) {
            $update = [];
            if ((float) $row->base_salary === 0.0) {
                $update['base_salary'] = self::SAMPLE_BASE;
            }
            if ($row->allowances === null || $row->allowances === '' || $row->allowances === '[]') {
                $update['allowances'] = json_encode([
                    ['name' => 'Ăn ca', 'amount' => 30000, 'unit' => 'workday', 'insured' => false, 'prorated' => true],
                    ['name' => 'Điện thoại', 'amount' => 300000, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
                    ['name' => 'Phụ cấp chức vụ', 'amount' => 500000, 'unit' => 'monthly', 'insured' => true, 'prorated' => false],
                ], JSON_UNESCAPED_UNICODE);
            }
            if ($update !== []) {
                DB::table('employee_contracts')->where('id', $row->id)->update($update + ['updated_at' => now()]);
            }
        }
    }
}
