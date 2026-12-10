<?php

use Database\Seeders\ContractTemplateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Nâng 5 mẫu gốc còn nguyên nội dung text cũ lên HTML (Đợt 1). Mẫu gốc đã bị sửa giữ nguyên;
 * người dùng có thể bấm "Khôi phục 5 mẫu gốc" để lấy bản HTML. Không hoàn tác (down rỗng):
 * mẫu text cũ vẫn mở được trong trình soạn nhờ ContractTextToHtml.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ContractTemplateSeeder)->upgradeLegacy();
    }

    public function down(): void {}
};
