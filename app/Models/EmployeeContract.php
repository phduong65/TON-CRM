<?php

namespace App\Models;

use App\Casts\HrDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeContract extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $hidden = ['file_path', 'document_content', 'company_snapshot'];

    public const TYPES = [
        'indefinite' => 'HĐLĐ không xác định thời hạn',
        'fixed_12' => 'HĐLĐ xác định thời hạn 12 tháng',
        'fixed_24' => 'HĐLĐ xác định thời hạn 24 tháng',
        'fixed_36' => 'HĐLĐ xác định thời hạn 36 tháng',
        'probation' => 'Hợp đồng thử việc',
        'part_time_fixed_12' => 'HĐLĐ bán thời gian xác định thời hạn 12 tháng',
        'part_time_indefinite' => 'HĐLĐ bán thời gian không xác định thời hạn',
        'part_time' => 'HĐLĐ bán thời gian',
        'collaborator' => 'Hợp đồng cộng tác viên',
    ];

    /** Mọi loại HĐLĐ bán thời gian (gồm loại cũ 'part_time'). */
    public const PART_TIME_TYPES = ['part_time_fixed_12', 'part_time_indefinite', 'part_time'];

    /** Loại cũ: vẫn hợp lệ cho dữ liệu đã có; trình soạn mẫu chỉ hiện khi mẫu đang dùng. */
    public const LEGACY_TYPES = ['part_time'];

    public static function isPartTime(?string $type): bool
    {
        return in_array($type, self::PART_TIME_TYPES, true);
    }

    public const DEFAULT_ALLOWANCES = [
        ['name' => 'Phụ cấp chức vụ', 'amount' => 0, 'unit' => 'monthly', 'insured' => true, 'prorated' => false],
        ['name' => 'Ăn ca', 'amount' => 0, 'unit' => 'workday', 'insured' => false, 'prorated' => true],
        ['name' => 'Điện thoại', 'amount' => 0, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
        ['name' => 'Trang phục', 'amount' => 0, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
        ['name' => 'Xăng xe, đi lại', 'amount' => 0, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
        ['name' => 'Chuyên cần', 'amount' => 0, 'unit' => 'monthly', 'insured' => false, 'prorated' => true],
    ];

    protected function casts(): array
    {
        return ['starts_on' => HrDate::class, 'ends_on' => HrDate::class, 'drafted_on' => HrDate::class,
            'signed_on' => HrDate::class, 'terminated_on' => HrDate::class, 'allowances' => 'array',
            'base_salary' => 'decimal:2', 'performance_salary' => 'decimal:2',
            'document_content' => 'encrypted', 'company_snapshot' => 'encrypted:array'];
    }

    public function files()
    {
        return $this->hasMany(EmployeeContractFile::class);
    }

    public function template()
    {
        return $this->belongsTo(ContractTemplate::class)->withTrashed();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusKey(): string
    {
        if ($this->terminated_on) {
            return 'terminated';
        }
        if ($this->ends_on?->lt(today())) {
            return 'expired';
        }
        if ($this->starts_on->gt(today())) {
            return 'scheduled';
        }
        if ($this->ends_on && today()->diffInDays($this->ends_on) <= 30) {
            return 'expiring';
        }

        return 'active';
    }

    public function statusLabel(): string
    {
        return match ($this->statusKey()) {
            'terminated' => 'Đã chấm dứt', 'expired' => 'Đã hết hạn', 'scheduled' => 'Chưa hiệu lực',
            'expiring' => 'Đang hiệu lực · còn '.(int) today()->diffInDays($this->ends_on).' ngày',
            default => 'Đang hiệu lực',
        };
    }

    public function monthlyTotal(): float
    {
        return (float) $this->base_salary + (float) $this->performance_salary + collect($this->allowances ?? [])
            ->where('unit', 'monthly')->sum('amount');
    }

    public function insuranceSalary(): float
    {
        return (float) $this->base_salary + collect($this->allowances ?? [])->where('unit', 'monthly')->where('insured', true)->sum('amount');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
