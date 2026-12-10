<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = ['key', 'value', 'description'];

    public $timestamps = true;

    protected static function booted(): void
    {
        // Cache ReviewSettings (tích hợp đánh giá khách) phải xoá mỗi khi ghi/xoá key review_* / integration_*.
        $flush = function (Setting $setting) {
            $key = (string) $setting->key;
            if (str_starts_with($key, 'review_') || str_starts_with($key, 'integration_')) {
                \App\Services\Reviews\ReviewSettings::forget();
                // Xoá lần nữa sau commit: request khác có thể nạp lại giá trị cũ trong lúc giao dịch ghi còn mở.
                \Illuminate\Support\Facades\DB::afterCommit(fn () => \App\Services\Reviews\ReviewSettings::forget());
            }
        };
        static::saved($flush);
        static::deleted($flush);
    }

    /**
     * Get a setting value by key with a default fallback.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::where('key', $key)->first();
        return $setting ? $setting->value : $default;
    }

    /**
     * Set a setting value by key.
     */
    public static function setValue(string $key, mixed $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }
}
