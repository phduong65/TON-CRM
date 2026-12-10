<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Thông tin đơn vị tham gia BHXH của một chi nhánh (mã đơn vị, cơ quan BHXH, ngày hạn nộp...). */
class InsuranceUnitSetting extends Model
{
    public const PAY_IN_LIEU_MODES = ['none' => 'Không chi trả thay BHXH', 'add_to_salary' => 'Cộng vào lương thay cho BHXH'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payment_due_day' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }
}
