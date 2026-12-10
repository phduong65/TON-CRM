<?php

namespace App\Services\Hr\Payroll;

use App\Services\Hr\Payroll\Calculation\PayrollInput;

/** Dữ liệu chấm công của một nhân viên trong kỳ đã quy về chuỗi thập phân (không dùng float trong tính lương). */
final class AttendanceSummary
{
    /** @param array<string, string> $values khoá theo PayrollInput::ATTENDANCE_KEYS */
    public function __construct(
        public readonly array $values,
        public readonly string $standardDays,
        public readonly bool $standardDaysAssumed,
        public readonly int $holidayBonus,
    ) {}

    /** @return array<string, string> */
    public function toInputArray(): array
    {
        return array_replace(array_fill_keys(PayrollInput::ATTENDANCE_KEYS, '0.00'), $this->values);
    }

    /** Dạng lưu snapshot. */
    public function toArray(): array
    {
        return ['values' => $this->toInputArray(), 'standard_days' => $this->standardDays, 'standard_days_assumed' => $this->standardDaysAssumed, 'holiday_bonus' => $this->holidayBonus];
    }

    public static function empty(string $standardDays = '0'): self
    {
        return new self([], $standardDays, true, 0);
    }
}
