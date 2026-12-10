<?php

namespace Database\Seeders;

use App\Models\EmployeeDocumentType;
use Illuminate\Database\Seeder;

class EmployeeDocumentTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['SYLL', 'Sơ yếu lý lịch', false],
            ['CV', 'CV', false],
            ['CCCD', 'Bản sao CCCD', false],
            ['BANGCAP', 'Bằng cấp/chứng chỉ', false],
            ['KHAMSK', 'Giấy khám sức khỏe', true],
            ['ANH34', 'Ảnh 3×4', false],
            ['DONXINVIEC', 'Đơn xin việc', false],
            ['CUTRU', 'Xác nhận thông tin cư trú', false],
            ['CAMKET', 'Cam kết bảo mật/nội quy', false],
        ];

        foreach ($types as $i => [$code, $name, $hasExpiry]) {
            EmployeeDocumentType::withTrashed()->firstOrCreate(['code' => $code], [
                'name' => $name, 'is_required' => true, 'has_expiry' => $hasExpiry, 'sort_order' => ($i + 1) * 10, 'is_active' => true,
            ]);
        }
    }
}
