<?php

namespace App\Services\Hr\Payroll\Calculation;

/**
 * Đầu vào thuần của bộ tính lương: mọi giá trị đã nạp sẵn (không truy cập DB). Chuyển được sang/từ mảng để
 * lưu ảnh chụp (snapshot) và tính lại khi sửa tay.
 *
 * attendance: bản đồ chuỗi thập phân 2 chữ số với các khoá {@see self::ATTENDANCE_KEYS}; có thể kèm
 * override_paid_days / override_worked_days.
 * items: danh sách cấu hình khoản, xem {@see PayrollCalculator::normalizeItem()}.
 */
final class PayrollInput
{
    public const ATTENDANCE_KEYS = ['actual_workdays', 'holiday_workdays', 'ot_workdays_normal', 'ot_workdays_rest', 'ot_workdays_holiday', 'paid_leave_days',
        'holiday_applicable_days', 'unpaid_leave_days', 'leave_sick', 'ot_hours_normal', 'ot_hours_rest', 'ot_hours_holiday', 'holiday_worked_hours', 'night_hours', 'worked_hours'];

    /** @param array<string, string> $attendance
     * @param array<int, array<string, mixed>> $items
     * @param array<string, mixed> $params */
    public function __construct(
        public readonly int $branchId,
        public readonly string $periodStart,
        public readonly string $payBasis,
        public readonly int $baseSalary,
        public readonly int $hourlyRate,
        public readonly int $performanceSalary,
        public readonly int $insuredSalary,
        public readonly bool $isInsured,
        public readonly string $pitMethod,
        public readonly bool $hasCommitment08,
        public readonly int $dependentsCount,
        public readonly ?string $wageRegion,
        public readonly string $standardDays,
        public readonly string $standardHours,
        public readonly int $employmentDays,
        public readonly int $calendarDays,
        public readonly bool $nightPremiumEnabled,
        public readonly string $kpiPct,
        public readonly array $attendance,
        public readonly array $items,
        public readonly array $params,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'branch_id' => $this->branchId, 'period_start' => $this->periodStart, 'pay_basis' => $this->payBasis, 'base_salary' => $this->baseSalary,
            'hourly_rate' => $this->hourlyRate, 'performance_salary' => $this->performanceSalary, 'insured_salary' => $this->insuredSalary,
            'is_insured' => $this->isInsured, 'pit_method' => $this->pitMethod, 'has_commitment_08' => $this->hasCommitment08,
            'dependents_count' => $this->dependentsCount, 'wage_region' => $this->wageRegion, 'standard_days' => $this->standardDays,
            'standard_hours' => $this->standardHours, 'employment_days' => $this->employmentDays, 'calendar_days' => $this->calendarDays,
            'night_premium_enabled' => $this->nightPremiumEnabled, 'kpi_pct' => $this->kpiPct, 'attendance' => $this->attendance,
            'items' => $this->items, 'params' => $this->params,
        ];
    }

    /** @param array<string, mixed> $d */
    public static function fromArray(array $d): self
    {
        return new self(
            (int) $d['branch_id'], (string) $d['period_start'], (string) $d['pay_basis'], (int) $d['base_salary'], (int) $d['hourly_rate'],
            (int) $d['performance_salary'], (int) $d['insured_salary'], (bool) $d['is_insured'], (string) $d['pit_method'], (bool) $d['has_commitment_08'],
            (int) $d['dependents_count'], $d['wage_region'] ?? null, (string) $d['standard_days'], (string) $d['standard_hours'],
            (int) $d['employment_days'], (int) $d['calendar_days'], (bool) $d['night_premium_enabled'], (string) $d['kpi_pct'],
            (array) $d['attendance'], (array) $d['items'], (array) $d['params'],
        );
    }

    /** Bản sao với một số trường thay đổi (khoá theo {@see self::toArray()}). */
    public function with(array $changes): self
    {
        return self::fromArray($changes + $this->toArray());
    }
}
