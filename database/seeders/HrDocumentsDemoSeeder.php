<?php

namespace Database\Seeders;

use App\Models\Document;
use App\Models\DocumentCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class HrDocumentsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $samples = [
            ['DEMO-HRDOC-001', 'Nội quy', 'Quy định đồng phục và tác phong', 'Nhân viên mặc đồng phục đúng quy định, đeo bảng tên và giữ trang phục gọn gàng trong suốt ca làm việc. Quản lý ca kiểm tra trước giờ phục vụ.'],
            ['DEMO-HRDOC-002', 'Nội quy', 'Quy định đi làm và bàn giao ca', 'Nhân viên có mặt đúng giờ, kiểm tra lịch làm việc và bàn giao công việc cùng dụng cụ cho ca tiếp theo theo hướng dẫn của quản lý.'],
            ['DEMO-HRDOC-003', 'Quy trình', 'Quy trình mở ca phục vụ', 'Kiểm tra khu vực làm việc, vệ sinh bàn ghế và chuẩn bị dụng cụ. Báo quản lý ca nếu phát hiện thiếu vật tư hoặc thiết bị chưa sẵn sàng.'],
            ['DEMO-HRDOC-004', 'Quy trình', 'Quy trình tiếp nhận phản hồi khách hàng', 'Lắng nghe phản hồi, ghi nhận thông tin cần thiết và chuyển cho quản lý phụ trách. Không tự cam kết phương án xử lý vượt thẩm quyền.'],
            ['DEMO-HRDOC-005', 'Biểu mẫu', 'Mẫu bàn giao dụng cụ làm việc', 'Thông tin mẫu: họ tên nhân viên, bộ phận, tên dụng cụ, số lượng, tình trạng và thời điểm bàn giao. Người giao và người nhận cùng xác nhận.'],
            ['DEMO-HRDOC-006', 'Biểu mẫu', 'Mẫu đề nghị nghỉ phép', 'Thông tin mẫu: nhân viên, ngày bắt đầu, ngày kết thúc, số ngày nghỉ và người phụ trách tiếp nhận công việc trong thời gian vắng mặt.'],
        ];

        DB::transaction(function () use ($samples) {
            foreach ($samples as [$code, $categoryName, $title, $content]) {
                if (Document::withTrashed()->where('code', $code)->exists()) {
                    continue;
                }
                $category = DocumentCategory::firstOrCreate(['name' => '[MẪU] '.$categoryName]);
                $document = Document::create(['code' => $code, 'category_id' => $category->id]);
                $document->versions()->create([
                    'number' => 1,
                    'title' => '[Dữ liệu mẫu] '.$title,
                    'content' => $content,
                    'effective_from' => today()->toDateString(),
                    'audience' => ['target' => 'all', 'target_ids' => []],
                    'requires_acknowledgement' => false,
                ]);
            }
        });
    }
}
