<?php

use App\Models\Setting;
use App\Services\Reviews\ReviewSettings;
use Illuminate\Database\Migrations\Migration;

/**
 * Tắt thưởng từ đánh giá khách (chỉ giữ phạt). Mặc định trong code vẫn là '1'; admin bật lại ở /review-settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Setting::updateOrCreate(['key' => 'review_reward_enabled'], [
            'value' => '0', 'description' => 'Tích hợp đánh giá khách: review_reward_enabled',
        ]);
        ReviewSettings::forget();
    }

    public function down(): void
    {
        // Không tự bật lại thưởng khi rollback.
    }
};
