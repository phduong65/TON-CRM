<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Một dòng nhân viên trong cơ cấu tháng: ảnh chụp (snapshot) hợp đồng tại thời điểm lập. */
class PayrollStaffingLine extends Model
{
    public const PAY_BASES = ['monthly' => 'Lương tháng', 'hourly' => 'Lương giờ'];

    public const PIT_METHODS = ['progressive' => 'Luỹ tiến từng phần', 'flat' => 'Khấu trừ một lần', 'none' => 'Không khấu trừ'];

    /** Cảnh báo chặn duyệt. */
    public const BLOCKING_WARNINGS = ['missing_contract', 'base_salary_zero', 'hourly_rate_missing'];

    /** Cảnh báo sinh từ dữ liệu hợp đồng lúc lập, không tính lại khi HR sửa tay. */
    public const STRUCTURAL_WARNINGS = ['missing_contract', 'contract_changed_mid_month', 'unmapped_allowance'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2', 'performance_salary' => 'decimal:2', 'hourly_rate' => 'decimal:2', 'insured_salary' => 'decimal:2',
            'estimated_gross' => 'decimal:2', 'estimated_employer_cost' => 'decimal:2',
            'is_insured' => 'boolean', 'has_commitment_08' => 'boolean', 'is_manual_edited' => 'boolean', 'dependents_count' => 'integer',
            'allowances' => 'array', 'warnings' => 'array',
        ];
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(PayrollStaffingSheet::class, 'sheet_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(EmployeeContract::class, 'contract_id')->withTrashed();
    }

    /** Mã cảnh báo (phần trước dấu hai chấm). */
    public static function warningCode(string $warning): string
    {
        return explode(':', $warning, 2)[0];
    }

    /** Nội dung hiển thị của một mã cảnh báo (không chứa số tiền). */
    public static function warningLabel(string $warning): string
    {
        [$code, $detail] = array_pad(explode(':', $warning, 2), 2, '');

        return match ($code) {
            'missing_contract' => 'Chưa có hợp đồng hiệu lực trong tháng',
            'contract_changed_mid_month' => 'Có nhiều hợp đồng trong tháng, chỉ lấy một; HR cần kiểm tra và chỉnh tay',
            'unmapped_allowance' => 'Phụ cấp "'.$detail.'" chưa khớp khoản lương nào, tạm xếp vào Khoản khác (chịu thuế)',
            'base_salary_zero' => 'Lương cơ bản bằng 0',
            'hourly_rate_missing' => 'Thiếu đơn giá lương giờ',
            'insured_below_minimum' => 'Lương đóng bảo hiểm thấp hơn lương tối thiểu vùng',
            'wage_region_missing' => 'Chi nhánh chưa chọn vùng lương nên chưa ước tính được bảo hiểm',
            'region_wage_missing' => 'Chưa có lương tối thiểu của '.($detail !== '' ? 'vùng '.$detail : 'vùng').' trong tham số',
            'missing_parameter' => 'Chưa có tham số "'.(config('payroll.parameters', [])[$detail]['label'] ?? $detail).'" tại ngày đầu kỳ',
            'standard_days_assumed' => 'Chi nhánh chưa cố định số ngày công chuẩn; tạm ước tính theo số ngày thứ Hai đến thứ Sáu',
            'standard_hours_missing' => 'Chi nhánh chưa cài đặt số giờ làm chuẩn mỗi ngày nên chưa ước tính được lương giờ',
            'amount_out_of_range' => 'Số tiền vượt giới hạn tính toán',
            default => $warning,
        };
    }

    public function hasWarning(string $code): bool
    {
        foreach ($this->warnings ?? [] as $warning) {
            if (self::warningCode($warning) === $code) {
                return true;
            }
        }

        return false;
    }

    public function blockingWarnings(): array
    {
        return array_values(array_filter($this->warnings ?? [], fn ($w) => in_array(self::warningCode($w), self::BLOCKING_WARNINGS, true)));
    }
}
