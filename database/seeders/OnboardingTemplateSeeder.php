<?php

namespace Database\Seeders;

use App\Models\OnboardingTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Kho biểu mẫu hội nhập: 2 mẫu có sẵn (Văn phòng; Ca/nhà hàng). Idempotent theo mã mẫu:
 * mẫu đã tồn tại (kể cả đã xoá mềm hoặc đã được chỉnh sửa) thì giữ nguyên, không tạo lại việc.
 * Cả hai mặc định TẮT tự chạy (auto_start = false).
 */
class OnboardingTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->templates() as $code => $def) {
            if (OnboardingTemplate::withTrashed()->where('code', $code)->exists()) {
                continue;
            }
            DB::transaction(function () use ($code, $def) {
                $template = OnboardingTemplate::create([
                    'code' => $code, 'name' => $def['name'], 'scope' => $def['scope'], 'is_active' => true, 'auto_start' => false, 'sort_order' => $def['sort'],
                ]);
                foreach ($def['tasks'] as $i => [$phase, $title, $description, $assignee, $anchor, $offset, $required, $route]) {
                    $template->tasks()->create([
                        'phase' => $phase, 'title' => $title, 'description' => $description, 'assignee_role' => $assignee, 'due_anchor' => $anchor,
                        'due_offset_days' => $offset, 'is_required' => $required, 'action_route' => $route, 'sort_order' => ($i + 1) * 10,
                    ]);
                }
            });
        }
    }

    /** @return array<string, array{name: string, sort: int, scope: ?array, tasks: array<int, array>}> */
    private function templates(): array
    {
        // [giai đoạn, tên việc, mô tả, người phụ trách, mốc hạn, số ngày so với mốc, bắt buộc, nút hành động]
        $office = [
            ['pre_boarding', 'Xác nhận ngày đi làm và báo các bên liên quan', 'Chốt ngày đi làm với ứng viên; báo trưởng bộ phận, kế toán, bộ phận thiết bị.', 'hr', 'start', -5, true, null],
            ['pre_boarding', 'Gửi thư chào mừng và danh sách giấy tờ cần mang', 'Kèm giờ, địa điểm, người đón và các giấy tờ cần nộp ngày đầu.', 'hr', 'start', -3, true, null],
            ['pre_boarding', 'Soạn bộ hồ sơ ký ngày đầu tiên', 'Hợp đồng, cam kết bảo mật, nội quy, biểu mẫu thông tin cá nhân.', 'hr', 'start', -2, true, 'hr-contracts.index'],
            ['pre_boarding', 'Chuẩn bị chỗ ngồi, thiết bị và tài khoản làm việc', 'Máy tính, email công ty, tài khoản phần mềm, thẻ ra vào.', 'it', 'start', -1, true, 'assets.index'],
            ['pre_boarding', 'Phân công người đồng hành và lịch tuần đầu', 'Chọn người đồng hành, gửi lịch làm việc tuần đầu cho cả hai.', 'manager', 'start', -2, true, 'shift-schedules.index'],
            ['day_one', 'Đón người mới và giới thiệu không gian làm việc', null, 'buddy', 'start', 0, true, null],
            ['day_one', 'Ký hồ sơ nhận việc', 'Thu giấy tờ, ký hợp đồng và các cam kết.', 'hr', 'start', 0, true, 'hr-document-matrix.index'],
            ['day_one', 'Bàn giao thiết bị, tài sản', 'Lập phiếu bàn giao và cho người mới ký nhận.', 'it', 'start', 0, true, 'assets.index'],
            ['day_one', 'Cấp tài khoản ứng dụng nội bộ', 'Tài khoản hệ thống nhân sự, chấm công, email, nhóm chat.', 'it', 'start', 0, true, null],
            ['day_one', 'Giới thiệu với phòng ban và các đồng nghiệp chính', null, 'manager', 'start', 0, true, null],
            ['day_one', 'Giao mô tả công việc và mục tiêu tuần đầu', 'Thống nhất đầu việc, tiêu chí đánh giá và người báo cáo.', 'manager', 'start', 0, true, null],
            ['day_one', 'Hỏi thăm cuối ngày đầu tiên', 'Nghe phản hồi, giải đáp thắc mắc, ghi lại điều cần hỗ trợ.', 'buddy', 'start', 0, false, null],
            ['week_one', 'Đồng hành hằng ngày trong tuần đầu', 'Giải đáp quy trình, công cụ, cách làm việc nhóm.', 'buddy', 'start', 4, true, null],
            ['week_one', 'Người mới xác nhận đã đọc nội quy và quy trình chính', null, 'self', 'start', 5, true, 'hr-documents.index'],
            ['week_one', 'Trao đổi cuối tuần đầu với trưởng bộ phận', 'Rà soát tuần đầu, điều chỉnh kế hoạch 30 ngày.', 'manager', 'start', 6, true, null],
            ['probation', 'Gặp định kỳ giữa thời gian thử việc', 'Trao đổi tiến độ, khó khăn, phản hồi hai chiều.', 'manager', 'start', 30, true, null],
            ['probation', 'Kiểm tra bộ hồ sơ giấy tờ đã đủ chưa', null, 'hr', 'start', 14, true, 'hr-document-matrix.index'],
            ['probation_end', 'Người mới tự đánh giá thử việc', 'Điền phiếu tự đánh giá về công việc, môi trường, nguyện vọng.', 'self', 'probation_end', -7, true, null],
            ['probation_end', 'Trưởng bộ phận đánh giá thử việc', 'Nhận xét, đề xuất ký hợp đồng chính thức hoặc gia hạn thử việc.', 'manager', 'probation_end', -5, true, null],
            ['probation_end', 'Họp kết quả thử việc với người mới', null, 'hr', 'probation_end', -2, true, null],
            ['official', 'Ký hợp đồng lao động chính thức', 'Lập và ký hợp đồng mới, cập nhật hồ sơ.', 'hr', 'probation_end', 1, true, 'hr-contracts.index'],
            ['official', 'Cập nhật quyền lợi, chế độ sau thử việc', 'Bảo hiểm, phép năm, phụ cấp theo hợp đồng mới.', 'hr', 'probation_end', 3, false, null],
        ];

        $floor = [
            ['pre_boarding', 'Xác nhận ngày đi làm và ca đầu tiên', 'Chốt ngày, ca và giờ có mặt với ứng viên.', 'hr', 'start', -3, true, 'shift-schedules.index'],
            ['pre_boarding', 'Gửi thư chào mừng và danh sách giấy tờ cần mang', 'Căn cước, giấy khám sức khoẻ, ảnh, thông tin tài khoản ngân hàng.', 'hr', 'start', -3, true, null],
            ['pre_boarding', 'Soạn bộ hồ sơ ký ngày đầu tiên', null, 'hr', 'start', -1, true, 'hr-contracts.index'],
            ['pre_boarding', 'Chuẩn bị đồng phục, tủ đồ và thẻ nhân viên', null, 'it', 'start', -1, true, 'assets.index'],
            ['pre_boarding', 'Xếp người đồng hành và lịch tuần đầu', 'Xếp ca học việc cùng người đồng hành.', 'manager', 'start', -2, true, 'shift-schedules.index'],
            ['day_one', 'Đón người mới và dẫn tham quan khu vực làm việc', 'Bếp, quầy, khu phục vụ, lối thoát hiểm, khu nhân viên.', 'buddy', 'start', 0, true, null],
            ['day_one', 'Ký hồ sơ nhận việc', null, 'hr', 'start', 0, true, 'hr-document-matrix.index'],
            ['day_one', 'Bàn giao đồng phục và dụng cụ cá nhân', 'Lập phiếu bàn giao và cho người mới ký nhận.', 'it', 'start', 0, true, 'assets.index'],
            ['day_one', 'Cấp tài khoản ứng dụng chấm công', 'Hướng dẫn cách chấm công và xem lịch ca.', 'it', 'start', 0, true, null],
            ['day_one', 'Phổ biến an toàn thực phẩm, vệ sinh và an toàn lao động', null, 'manager', 'start', 0, true, null],
            ['day_one', 'Giới thiệu với ca trưởng và đội nhóm', null, 'manager', 'start', 0, true, null],
            ['day_one', 'Hỏi thăm cuối ca đầu tiên', 'Nghe phản hồi, giải đáp thắc mắc.', 'buddy', 'start', 0, false, null],
            ['week_one', 'Học việc theo người đồng hành các ca đầu', 'Làm quen quy trình phục vụ/chế biến/quầy theo vị trí.', 'buddy', 'start', 6, true, null],
            ['week_one', 'Người mới xác nhận đã đọc nội quy, quy trình vận hành', null, 'self', 'start', 5, true, 'hr-documents.index'],
            ['week_one', 'Giao mục tiêu 30 ngày đầu', 'Tiêu chuẩn thao tác, tốc độ, thái độ phục vụ.', 'manager', 'start', 6, true, null],
            ['probation', 'Kiểm tra tay nghề giữa thời gian thử việc', 'Đánh giá thực hành và góp ý cải thiện.', 'manager', 'start', 30, true, null],
            ['probation', 'Rà soát chuyên cần, đi trễ, vi phạm nội quy', null, 'hr', 'start', 30, false, null],
            ['probation_end', 'Người mới tự đánh giá thử việc', null, 'self', 'probation_end', -5, true, null],
            ['probation_end', 'Ca trưởng, trưởng bộ phận đánh giá thử việc', 'Nhận xét, đề xuất ký chính thức hoặc gia hạn.', 'manager', 'probation_end', -3, true, null],
            ['official', 'Ký hợp đồng lao động chính thức', null, 'hr', 'probation_end', 1, true, 'hr-contracts.index'],
        ];

        return [
            'ONB-VANPHONG' => ['name' => 'Hội nhập nhân viên văn phòng', 'sort' => 10, 'scope' => null, 'tasks' => $office],
            'ONB-CA-NHAHANG' => ['name' => 'Hội nhập nhân viên ca / nhà hàng', 'sort' => 20, 'scope' => null, 'tasks' => $floor],
        ];
    }
}
