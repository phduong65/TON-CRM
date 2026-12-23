<?php

namespace Database\Seeders;

use App\Models\Shift;
use Illuminate\Database\Seeder;

/**
 * 12 mẫu ca cho đợt vận hành mới của nhà hàng (Bếp / Bar / Sảnh / Tạp vụ).
 *
 * Chạy: php artisan db:seed --class=RestaurantOperationShiftsSeeder
 * Idempotent: khớp theo `code`, chạy lại sẽ cập nhật chứ không tạo trùng.
 *
 * Seeder CHỈ tạo mẫu ca — việc gán ca cho nhân viên do HR tự xếp ở "Xếp ca".
 * Ghi chú "ai dùng ca nào, thứ mấy" nằm ngay dưới và trong docs/features/mau-ca-van-hanh-moi.md.
 *
 * Giả định (sửa lại ở trang Mẫu ca nếu khác thực tế):
 * - branch_id = null (áp dụng mọi chi nhánh) — gắn chi nhánh cụ thể ở trang Mẫu ca nếu cần.
 * - Ân hạn trễ/sớm 10 phút, không trừ giờ nghỉ ăn (break_minutes = 0), trừ ca gãy.
 * - standard_work_hours = số giờ làm thực của ca (1 ca = 1 công). Nếu công chuẩn là 10h cho mọi
 *   ca thì chỉnh lại các ca ngắn (TOI-1800, PT-1823...) để ca đó không tính tròn 1 công.
 * - Đã tick "qua đêm" cho các ca kết thúc sau 00:00 (is_overnight), khớp với cách model tự suy ra.
 */
class RestaurantOperationShiftsSeeder extends Seeder
{
    public function run(): void
    {
        $shifts = [
            // ── Ca sáng (vàng) ───────────────────────────────────────────────
            [
                // Bảo Châu (Phụ bếp · hỗ trợ bếp lạnh) — T5, T6, CN (nghỉ T7)
                'code' => 'SANG-1100', 'name' => 'Ca sáng sớm 11:00–21:00',
                'start_time' => '11:00', 'end_time' => '21:00', 'standard_work_hours' => 10,
                'color' => '#f59e0b',
            ],
            [
                // Loan (Phụ bếp kiêm rửa chén ca sáng) — T5–CN
                'code' => 'SANG-1130', 'name' => 'Ca sáng 11:30–20:30 · Phụ bếp kiêm rửa chén',
                'start_time' => '11:30', 'end_time' => '20:30', 'standard_work_hours' => 9,
                'color' => '#f59e0b',
            ],
            [
                // Vy (Host kiêm Server) — T5–CN
                'code' => 'SANG-1145', 'name' => 'Ca sáng 11:45–21:45 · Host kiêm Server',
                'start_time' => '11:45', 'end_time' => '21:45', 'standard_work_hours' => 10,
                'color' => '#f59e0b',
            ],
            [
                // Ca sáng chung Bếp/Bar/Sảnh:
                //  Mr Lê, Nhật           — T5, T7
                //  Mr Đông, Thịnh, Hiển  — T6, CN
                //  Triều                 — T6, CN
                'code' => 'SANG-1200', 'name' => 'Ca sáng 12:00–22:00',
                'start_time' => '12:00', 'end_time' => '22:00', 'standard_work_hours' => 10,
                'color' => '#f59e0b',
            ],

            // ── Ca tối (xanh dương, qua đêm) ─────────────────────────────────
            [
                //  Mr Lê, Nhật           — T6, CN
                //  Mr Đông, Thịnh, Hiển  — T5, T7
                'code' => 'TOI-1400', 'name' => 'Ca tối 14:00–00:00 (qua đêm)',
                'start_time' => '14:00', 'end_time' => '00:00', 'is_overnight' => true, 'standard_work_hours' => 10,
                'color' => '#2563eb',
            ],
            [
                // Triều — T7
                'code' => 'TOI-1500', 'name' => 'Ca tối 15:00–01:00 (qua đêm)',
                'start_time' => '15:00', 'end_time' => '01:00', 'is_overnight' => true, 'standard_work_hours' => 10,
                'color' => '#2563eb',
            ],
            [
                //  Trâm      — T5–CN
                //  Minh Anh  — T6, T7, CN
                //  Vũ        — CN
                'code' => 'TOI-1800', 'name' => 'Ca tối 18:00–00:00 (qua đêm)',
                'start_time' => '18:00', 'end_time' => '00:00', 'is_overnight' => true, 'standard_work_hours' => 6,
                'color' => '#2563eb',
            ],

            // ── Part-time (xanh ngọc) ────────────────────────────────────────
            [
                // Lộc (Server part-time) — T5
                'code' => 'PT-1823', 'name' => 'Part-time tối 18:00–23:00',
                'start_time' => '18:00', 'end_time' => '23:00', 'standard_work_hours' => 5,
                'shift_type' => 'parttime', 'color' => '#0d9488',
            ],

            // ── Ca gãy (tím) ─────────────────────────────────────────────────
            [
                // Vui (Tạp vụ · rửa chén tối) — T5–CN. Làm 10–15 và 17–22, nghỉ 15:00–17:00.
                'code' => 'CANGAY-1022', 'name' => 'Ca gãy 10:00–22:00 (nghỉ 15:00–17:00)',
                'start_time' => '10:00', 'end_time' => '22:00',
                'break_minutes' => 120, 'break_start_time' => '15:00', 'standard_work_hours' => 10,
                'color' => '#7c3aed',
            ],

            // ── Ca gãy tách 2 ca nhỏ: 12–16 & 18–00 (tím) ────────────────────
            // Xếp CẢ HAI ca nhỏ cho cùng 1 nhân viên cùng ngày (2 lượt chấm công/ngày).
            // standard_work_hours = 10 (tổng giờ công cả ngày) cho CẢ HAI ca: 4/10 + 6/10 = 1 công/ngày.
            // Nếu để mỗi ca = giờ thực của nó (4 và 6) thì ngày đó bị tính 2 công.
            [
                'code' => 'CANGAY-1216', 'name' => 'Ca gãy nhỏ 12:00–16:00 (buổi 1)',
                'start_time' => '12:00', 'end_time' => '16:00', 'standard_work_hours' => 10,
                'color' => '#7c3aed',
            ],
            [
                'code' => 'CANGAY-1800', 'name' => 'Ca gãy nhỏ 18:00–00:00 (buổi 2, qua đêm)',
                'start_time' => '18:00', 'end_time' => '00:00', 'is_overnight' => true, 'standard_work_hours' => 10,
                'color' => '#7c3aed',
            ],

            // ── Cả ngày (xanh lá) ────────────────────────────────────────────
            [
                // Lộc — CN ("Cả ca sáng + tối"). GIỜ 12:00–23:00 LÀ GIẢ ĐỊNH — sửa lại ở trang Mẫu ca nếu khác.
                'code' => 'NGAY-1223', 'name' => 'Cả ngày 12:00–23:00 (sáng + tối)',
                'start_time' => '12:00', 'end_time' => '23:00', 'standard_work_hours' => 11,
                'color' => '#16a34a',
            ],
        ];

        foreach ($shifts as $data) {
            Shift::updateOrCreate(
                ['code' => $data['code']],
                $data + [
                    'branch_id'           => null,
                    'is_overnight'        => false,
                    'break_minutes'       => 0,
                    'break_start_time'    => null,
                    'grace_late_minutes'  => 10,
                    'grace_early_minutes' => 10,
                    'shift_type'          => 'fulltime',
                    'work_mode'           => 'onsite',
                    'is_active'           => true,
                ]
            );
        }
    }
}
