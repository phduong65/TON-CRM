<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollLine;
use App\Models\PayrollLineItem;
use App\Models\PayrollPeriod;
use App\Models\PayrollStaffingSheet;
use App\Models\Payslip;
use App\Models\PayslipQuestion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Dữ liệu hư cấu để xem giao diện phiếu lương trên máy local; không phát thông báo hoặc gửi email. */
class PayslipLocalDemoSeeder extends Seeder
{
    public function run(): void
    {
        $driver = config('database.default');
        $host = (string) config("database.connections.{$driver}.host");
        if (! app()->environment('local') || ($driver !== 'sqlite' && ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true))) {
            throw new \RuntimeException('Dữ liệu mẫu chỉ được tạo trên cơ sở dữ liệu local.');
        }

        DB::transaction(function (): void {
            $branch = Branch::firstOrCreate(['code' => 'DEMO-PAYSLIP'], ['name' => '[MẪU] Chi nhánh phiếu lương', 'is_active' => true]);
            if ($branch->name !== '[MẪU] Chi nhánh phiếu lương') {
                throw new \RuntimeException('Mã chi nhánh mẫu đã tồn tại với tên khác; không thay đổi dữ liệu hiện có.');
            }

            $month = now()->startOfMonth()->subMonthNoOverflow();
            $sheet = PayrollStaffingSheet::firstOrCreate(['branch_id' => $branch->id, 'period_start' => $month->toDateString()], ['status' => 'approved', 'source' => 'manual']);
            $period = PayrollPeriod::firstOrCreate(['branch_id' => $branch->id, 'period_start' => $month->toDateString()], [
                'period_end' => $month->copy()->endOfMonth()->toDateString(), 'staffing_sheet_id' => $sheet->id,
                'status' => 'approved', 'calculated_at' => now(), 'locked_at' => now(), 'approved_at' => now(),
                'totals' => ['headcount' => 3, 'gross' => 33900000, 'insurance_employee' => 3150000, 'pit' => 0, 'net' => 30750000, 'total_cost' => 40500000],
            ]);
            if ($period->status !== 'approved' || (int) $period->staffing_sheet_id !== (int) $sheet->id) {
                throw new \RuntimeException('Kỳ mẫu đã thay đổi; không ghi đè dữ liệu hiện có.');
            }

            foreach ([
                ['DEMO-PS-01', '[MẪU] Nguyễn An', 'Kế toán', 'Kế toán viên', 10000000, 1000000],
                ['DEMO-PS-02', '[MẪU] Trần Bình', 'Nhân sự', 'Chuyên viên nhân sự', 11000000, 900000],
                ['DEMO-PS-03', '[MẪU] Lê Chi', 'Vận hành', 'Nhân viên vận hành', 9000000, 2000000],
            ] as $index => [$code, $name, $team, $position, $base, $allowance]) {
                $employee = Employee::firstOrCreate(['code' => $code], ['name' => $name, 'branch_id' => $branch->id, 'is_active' => false]);
                if ((int) $employee->branch_id !== (int) $branch->id || $employee->name !== $name) {
                    throw new \RuntimeException('Mã nhân viên mẫu đã tồn tại; không thay đổi dữ liệu hiện có.');
                }
                $insurance = 1050000;
                $gross = $base + $allowance;
                $line = PayrollLine::firstOrCreate(['period_id' => $period->id, 'employee_id' => $employee->id], [
                    'branch_id' => $branch->id, 'employee_code' => $code, 'employee_name' => $name, 'team_name' => $team,
                    'position_title' => $position, 'contract_type' => 'indefinite', 'pay_basis' => 'monthly',
                    'standard_days' => 22, 'worked_days' => 22, 'paid_days' => 22, 'base_salary' => $base, 'base_pay' => $base,
                    'allowance_total' => $allowance, 'gross' => $gross, 'insurance_employee' => $insurance,
                    'net' => $gross - $insurance, 'insurance_employer' => 2000000, 'union_fund' => 200000, 'total_cost' => $gross + 2200000,
                ]);
                PayrollLineItem::firstOrCreate(['line_id' => $line->id, 'code' => 'DEMO-ALLOWANCE'], ['name' => '[MẪU] Phụ cấp', 'group' => 'allowance', 'amount' => $allowance]);
                $slip = Payslip::firstOrCreate(['payroll_line_id' => $line->id], [
                    'period_id' => $period->id, 'employee_id' => $employee->id, 'published_at' => now(), 'version' => 1,
                    'emailed_at' => $index === 0 ? now() : null, 'first_viewed_at' => $index === 0 ? now() : null,
                    'last_viewed_at' => $index === 0 ? now() : null, 'view_count' => $index === 0 ? 1 : 0,
                    'email_error' => $index === 2 ? '[MẪU] Chưa có email' : null, 'question_deadline' => now()->addDays(7)->toDateString(),
                ]);
                if ($index === 1) {
                    PayslipQuestion::firstOrCreate(['payslip_id' => $slip->id, 'employee_id' => $employee->id, 'body' => '[MẪU] Cho tôi hỏi khoản phụ cấp trong tháng được tính như thế nào?'], ['status' => 'open']);
                }
            }
        });
        $this->command?->info('Đã tạo kỳ phiếu lương và nhân viên hư cấu [MẪU]; không gửi email hoặc thông báo.');
    }
}
