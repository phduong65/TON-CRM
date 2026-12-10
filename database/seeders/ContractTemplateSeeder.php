<?php

namespace Database\Seeders;

use App\Models\ContractTemplate;
use App\Services\Hr\ContractFieldCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class ContractTemplateSeeder extends Seeder
{
    /** Nội dung text của 5 mẫu gốc trước Đợt 1 — chỉ dùng để nhận ra mẫu gốc chưa bị sửa khi nâng cấp. */
    public const LEGACY_CONTENT = "{{contract_type}}\nSố: {{contract_number}}\n\nBÊN A: {{company_name}}\nĐịa chỉ: {{company_address}}\nMã số thuế: {{company_tax_number}}\nĐại diện: {{representative}} · {{representative_title}}\n\nBÊN B: {{employee_name}}\nMã nhân viên: {{employee_code}}\nNgày sinh: {{date_of_birth}}\nCCCD: {{identity_number}}\nĐịa chỉ: {{employee_address}}\n\n1. CÔNG VIỆC VÀ THỜI HẠN\nChức danh: {{position_title}}\nPhòng ban: {{department}}\nNgày lập: {{drafted_on}} · Ngày ký: {{signed_on}}\nHiệu lực: {{starts_on}} · Hết hạn: {{ends_on}}\n\n2. THU NHẬP THỎA THUẬN\nLương hợp đồng: {{base_salary}} đồng/tháng\nLương hiệu suất mục tiêu: {{performance_salary}} đồng/tháng\n{{allowances}}\nTổng các khoản theo tháng: {{monthly_total}} đồng/tháng\nLương làm căn cứ BHXH theo các khoản được chọn: {{insurance_salary}} đồng/tháng\nCác khoản theo ngày công được tính riêng.\n\n3. ĐIỀU KHOẢN BỔ SUNG\n[Điền nội dung đã được công ty phê duyệt trước khi sử dụng.]\n\nĐẠI DIỆN CÔNG TY                                      NGƯỜI LAO ĐỘNG";

    private const LEGACY_TYPES = ['part_time' => ['part_time']];

    public function run(): void
    {
        $rich = Schema::hasColumn('contract_templates', 'content_format');
        foreach ($this->definitions() as $key => $definition) {
            $attributes = ['deleted_at' => null, 'branch_id' => null, 'team_ids' => [], 'position_ids' => [],
                'name' => $definition['name'], 'employment_group' => $definition['group']];
            // Migration 2026_11_23_000005 gọi seeder khi bảng chưa có cột content_format: giữ đúng dữ liệu cũ,
            // migration 2026_12_14_000002 sẽ nâng cấp sau khi cột đã có.
            $attributes += $rich
                ? ['type_codes' => $definition['types'], 'content' => $definition['content'], 'content_format' => 'html']
                : ['type_codes' => self::LEGACY_TYPES[$key] ?? $definition['types'], 'content' => self::LEGACY_CONTENT];
            // unguarded: migration cũ gọi seeder trước khi có cột content_format; nếu để Eloquent cache danh sách cột lúc đó
            // thì content_format bị bỏ qua ở mọi lần mass-assign sau trong cùng tiến trình.
            ContractTemplate::unguarded(fn () => ContractTemplate::withTrashed()->updateOrCreate(['source_key' => 'default-'.$key], $attributes));
        }
    }

    /** Nâng 5 mẫu gốc còn nguyên nội dung text cũ lên HTML; mẫu gốc đã bị sửa thì giữ nguyên. Trả về số mẫu đã nâng. */
    public function upgradeLegacy(): int
    {
        $count = 0;
        foreach ($this->definitions() as $key => $definition) {
            $template = ContractTemplate::withTrashed()->where('source_key', 'default-'.$key)->first();
            if (! $template || $template->content_format !== 'text' || $template->content !== self::LEGACY_CONTENT) {
                continue;
            }
            $template->forceFill(['content' => $definition['content'], 'content_format' => 'html', 'type_codes' => $definition['types']])->save();
            $count++;
        }

        return $count;
    }

    /** @return array<string, array{name:string, group:string, types:array<int,string>, content:string}> */
    public function definitions(): array
    {
        $employment = ['indefinite', 'fixed_12', 'fixed_24', 'fixed_36'];

        return [
            'office' => ['name' => 'HĐLĐ – khối văn phòng (mẫu gốc)', 'group' => 'office', 'types' => $employment, 'content' => $this->laborContract('office')],
            'operations' => ['name' => 'HĐLĐ – khối sản xuất, vận hành (mẫu gốc)', 'group' => 'operations', 'types' => $employment, 'content' => $this->laborContract('operations')],
            'probation' => ['name' => 'Hợp đồng thử việc (mẫu gốc)', 'group' => 'all', 'types' => ['probation'], 'content' => $this->probationContract()],
            'part_time' => ['name' => 'HĐLĐ bán thời gian (mẫu gốc)', 'group' => 'all', 'types' => ['part_time', 'part_time_fixed_12', 'part_time_indefinite'], 'content' => $this->laborContract('part_time')],
            'collaborator' => ['name' => 'Hợp đồng cộng tác viên (mẫu gốc)', 'group' => 'all', 'types' => ['collaborator'], 'content' => $this->collaboratorContract()],
        ];
    }

    private function laborContract(string $variant): string
    {
        $title = $variant === 'part_time' ? 'HỢP ĐỒNG LAO ĐỘNG BÁN THỜI GIAN' : 'HỢP ĐỒNG LAO ĐỘNG';
        $work = [
            'office' => '- Công việc phải làm: thực hiện nhiệm vụ theo mô tả công việc của chức danh và sự phân công của người quản lý trực tiếp tại văn phòng.',
            'operations' => '- Công việc phải làm: thực hiện nhiệm vụ vận hành, phục vụ theo ca được phân công, tuân thủ quy trình an toàn và vệ sinh tại nơi làm việc.',
            'part_time' => '- Công việc phải làm: thực hiện nhiệm vụ theo mô tả công việc của chức danh trong khung thời giờ làm việc bán thời gian đã thỏa thuận.',
        ][$variant];
        $hours = [
            'office' => '- Nghỉ hằng tuần, nghỉ lễ, tết, nghỉ hằng năm và các chế độ nghỉ khác theo Bộ luật Lao động và nội quy lao động của Bên A.',
            'operations' => '- Bên B làm việc theo ca do Bên A phân công; thời giờ làm việc bình thường không quá 48 giờ trong một tuần; làm thêm giờ chỉ khi có sự đồng ý của Bên B và theo quy định của pháp luật.',
            'part_time' => '- Thời giờ làm việc ít hơn thời giờ làm việc bình thường theo ngày, theo tuần hoặc theo tháng theo Điều 32 Bộ luật Lao động; Bên B được hưởng lương và các quyền lợi tương ứng với thời gian làm việc thực tế.',
        ][$variant];

        return $this->document([
            ...$this->header($title),
            '- Căn cứ Bộ luật Lao động số 45/2019/QH14 ngày 20 tháng 11 năm 2019 và các văn bản hướng dẫn thi hành;',
            '- Căn cứ nội quy lao động và nhu cầu sử dụng lao động của Bên A; căn cứ năng lực và nguyện vọng của Bên B.',
            'Hôm nay, {ngay_ky_chu}, tại trụ sở Bên A, chúng tôi gồm:',
            ...$this->parties('BÊN A – NGƯỜI SỬ DỤNG LAO ĐỘNG', 'BÊN B – NGƯỜI LAO ĐỘNG'),
            'Hai bên thỏa thuận ký kết hợp đồng lao động và cam kết thực hiện đúng các điều khoản sau đây:',
            '# Điều 1. Công việc, địa điểm làm việc và thời hạn hợp đồng',
            '- Loại hợp đồng: {loai_hop_dong}; thời hạn: {thoi_han}.',
            '- Thời điểm bắt đầu làm việc: {ngay_hieu_luc_chu}.',
            '- Chức danh chuyên môn: {chuc_danh}; bộ phận: {phong_ban}.',
            '- Địa điểm làm việc: {dia_diem_lam_viec}.',
            $work,
            '# Điều 2. Thời giờ làm việc, thời giờ nghỉ ngơi',
            '- Thời giờ làm việc: {thoi_gian_lam_viec}.',
            $hours,
            '# Điều 3. Tiền lương, phụ cấp và các khoản bổ sung khác',
            '- Mức lương theo công việc hoặc chức danh: {muc_luong} đồng/tháng.',
            '? - Phụ cấp chức vụ: {phu_cap_chuc_vu} đồng/tháng.',
            '? - Các khoản bổ sung khác: {phu_cap_khac}.',
            '? - Lương hiệu suất mục tiêu: {luong_hieu_suat_neu_co} đồng/tháng, chi trả theo kết quả đánh giá công việc.',
            '? - Tổng thu nhập thỏa thuận: {tong_thu_nhap_neu_co} đồng/tháng.',
            '- Hình thức trả lương: chuyển khoản vào tài khoản của Bên B; thời hạn trả lương: ngày {ngay_tra_luong} hằng tháng.',
            '- Lương làm căn cứ đóng bảo hiểm xã hội: {luong_dong_bhxh} đồng/tháng.',
            '# Điều 4. Quyền và nghĩa vụ của người lao động',
            '- Được trả lương đầy đủ, đúng hạn; được hưởng chế độ bảo hiểm xã hội, bảo hiểm y tế, bảo hiểm thất nghiệp và các chế độ khác theo quy định.',
            '- Được bố trí công việc phù hợp, được trang bị phương tiện và bảo hộ lao động cần thiết cho công việc.',
            '- Hoàn thành công việc đã cam kết; chấp hành nội quy lao động, kỷ luật lao động và sự điều hành hợp pháp của Bên A.',
            '- Giữ bí mật thông tin kinh doanh của Bên A; bồi thường thiệt hại do mình gây ra theo nội quy và quy định của pháp luật.',
            '# Điều 5. Quyền và nghĩa vụ của người sử dụng lao động',
            '- Bảo đảm việc làm, điều kiện làm việc và trả lương đầy đủ, đúng hạn cho Bên B theo hợp đồng.',
            '- Tham gia bảo hiểm xã hội, bảo hiểm y tế, bảo hiểm thất nghiệp cho Bên B theo quy định.',
            '- Có quyền điều hành, phân công công việc, khen thưởng và xử lý kỷ luật lao động theo nội quy lao động.',
            '# Điều 6. Bảo hiểm và các chế độ khác',
            '- Hai bên đóng bảo hiểm xã hội bắt buộc, bảo hiểm y tế, bảo hiểm thất nghiệp theo tỷ lệ pháp luật quy định trên mức lương đóng bảo hiểm tại Điều 3.',
            '- Các chế độ phúc lợi, khen thưởng khác thực hiện theo quy chế của Bên A.',
            '# Điều 7. Điều khoản thi hành',
            '- Những vấn đề về lao động không ghi trong hợp đồng này thì áp dụng theo nội quy lao động, thỏa ước lao động tập thể (nếu có) và pháp luật lao động.',
            '- Hợp đồng được lập thành 02 bản có giá trị pháp lý như nhau, mỗi bên giữ 01 bản và có hiệu lực từ {ngay_hieu_luc_chu}.',
            '',
        ]).$this->signatures('NGƯỜI LAO ĐỘNG', 'ho_ten', 'NGƯỜI SỬ DỤNG LAO ĐỘNG', 'nguoi_dai_dien');
    }

    private function probationContract(): string
    {
        return $this->document([
            ...$this->header('HỢP ĐỒNG THỬ VIỆC'),
            '- Căn cứ các Điều 24, 25, 26 và 27 Bộ luật Lao động số 45/2019/QH14 ngày 20 tháng 11 năm 2019;',
            '- Căn cứ nhu cầu tuyển dụng của Bên A và nguyện vọng của Bên B.',
            'Hôm nay, {ngay_ky_chu}, tại trụ sở Bên A, chúng tôi gồm:',
            ...$this->parties('BÊN A – NGƯỜI SỬ DỤNG LAO ĐỘNG', 'BÊN B – NGƯỜI THỬ VIỆC'),
            'Hai bên thỏa thuận ký kết hợp đồng thử việc với các điều khoản sau đây:',
            '# Điều 1. Công việc và thời gian thử việc',
            '- Chức danh thử việc: {chuc_danh}; bộ phận: {phong_ban}.',
            '- Thời gian thử việc: {so_ngay_thu_viec} ngày, {thoi_han}.',
            '- Địa điểm làm việc: {dia_diem_lam_viec}.',
            '# Điều 2. Thời giờ làm việc, thời giờ nghỉ ngơi',
            '- Thời giờ làm việc: {thoi_gian_lam_viec}.',
            '- Nghỉ hằng tuần, nghỉ lễ, tết theo Bộ luật Lao động và nội quy lao động của Bên A.',
            '# Điều 3. Tiền lương thử việc',
            '- Mức lương thử việc: {muc_luong} đồng/tháng, không thấp hơn 85% mức lương của chức danh sau thử việc.',
            '? - Các khoản bổ sung khác: {phu_cap_khac}.',
            '- Thời hạn trả lương: ngày {ngay_tra_luong} hằng tháng, bằng chuyển khoản vào tài khoản của Bên B.',
            '# Điều 4. Quyền và nghĩa vụ của người thử việc',
            '- Được hướng dẫn công việc, được trả lương thử việc đầy đủ, đúng hạn.',
            '- Hoàn thành công việc được giao; chấp hành nội quy lao động và giữ bí mật thông tin của Bên A.',
            '# Điều 5. Quyền và nghĩa vụ của người sử dụng lao động',
            '- Bố trí công việc, người hướng dẫn và điều kiện làm việc cho Bên B trong thời gian thử việc.',
            '- Trả lương thử việc đầy đủ, đúng hạn; đánh giá kết quả thử việc khách quan.',
            '# Điều 6. Kết thúc thời gian thử việc',
            '- Khi kết thúc thời gian thử việc, Bên A thông báo kết quả cho Bên B. Trường hợp đạt yêu cầu, hai bên giao kết hợp đồng lao động; không đạt thì chấm dứt hợp đồng thử việc.',
            '- Trong thời gian thử việc, mỗi bên có quyền hủy bỏ hợp đồng mà không cần báo trước và không phải bồi thường.',
            '# Điều 7. Điều khoản thi hành',
            '- Hợp đồng được lập thành 02 bản có giá trị pháp lý như nhau, mỗi bên giữ 01 bản và có hiệu lực từ {ngay_hieu_luc_chu}.',
            '',
        ]).$this->signatures('NGƯỜI THỬ VIỆC', 'ho_ten', 'NGƯỜI SỬ DỤNG LAO ĐỘNG', 'nguoi_dai_dien');
    }

    private function collaboratorContract(): string
    {
        return $this->document([
            ...$this->header('HỢP ĐỒNG CỘNG TÁC VIÊN'),
            '- Căn cứ Bộ luật Dân sự số 91/2015/QH13 ngày 24 tháng 11 năm 2015;',
            '- Căn cứ nhu cầu của Bên A và khả năng cung cấp dịch vụ của Bên B.',
            'Hôm nay, {ngay_ky_chu}, tại trụ sở Bên A, chúng tôi gồm:',
            ...$this->parties('BÊN A – BÊN SỬ DỤNG DỊCH VỤ', 'BÊN B – CỘNG TÁC VIÊN'),
            'Hai bên thỏa thuận ký kết hợp đồng cộng tác viên với các điều khoản sau đây:',
            '# Điều 1. Nội dung công việc',
            '- Bên B thực hiện công việc: {chuc_danh}; bộ phận phối hợp: {phong_ban}.',
            '- Bên B tự chủ về cách thức thực hiện, bảo đảm tiến độ và chất lượng theo yêu cầu của Bên A.',
            '# Điều 2. Thời hạn và địa điểm thực hiện',
            '- Thời hạn hợp đồng: {thoi_han}, kể từ {ngay_hieu_luc_chu}.',
            '- Địa điểm thực hiện: {dia_diem_lam_viec}.',
            '# Điều 3. Thù lao và phương thức thanh toán',
            '- Thù lao: {muc_luong} đồng/tháng hoặc theo khối lượng công việc được nghiệm thu.',
            '? - Các khoản hỗ trợ khác: {phu_cap_khac}.',
            '- Thời hạn thanh toán: ngày {ngay_tra_luong} hằng tháng, bằng chuyển khoản vào tài khoản của Bên B; Bên A khấu trừ thuế thu nhập cá nhân theo quy định.',
            '# Điều 4. Quyền và nghĩa vụ của Bên B',
            '- Được nhận thù lao đầy đủ, đúng hạn theo kết quả công việc.',
            '- Thực hiện công việc đúng nội dung, tiến độ; giữ bí mật thông tin của Bên A.',
            '# Điều 5. Quyền và nghĩa vụ của Bên A',
            '- Cung cấp thông tin, tài liệu cần thiết để Bên B thực hiện công việc.',
            '- Nghiệm thu và thanh toán thù lao cho Bên B theo thỏa thuận.',
            '# Điều 6. Chấm dứt hợp đồng',
            '- Hợp đồng chấm dứt khi hết thời hạn, khi hai bên thỏa thuận hoặc khi một bên vi phạm nghĩa vụ và đã thông báo trước cho bên kia ít nhất 07 ngày.',
            '# Điều 7. Điều khoản thi hành',
            '- Những nội dung chưa quy định trong hợp đồng này được thực hiện theo Bộ luật Dân sự và pháp luật có liên quan.',
            '- Hợp đồng được lập thành 02 bản có giá trị pháp lý như nhau, mỗi bên giữ 01 bản.',
            '',
        ]).$this->signatures('BÊN B – CỘNG TÁC VIÊN', 'ho_ten', 'BÊN A', 'nguoi_dai_dien');
    }

    /** @return list<string> */
    private function header(string $title): array
    {
        return [
            '^ CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM',
            '^ Độc lập - Tự do - Hạnh phúc',
            '~ ———————',
            '',
            '^ '.$title,
            '~ Số: {so_hop_dong}',
            '',
        ];
    }

    /** @return list<string> */
    private function parties(string $a, string $b): array
    {
        return [
            '# '.$a.': {ten_cong_ty}',
            'Địa chỉ: {dia_chi_tru_so}',
            'Mã số thuế: {ma_so_thue}. Điện thoại: {dien_thoai}',
            'Đại diện: Ông/Bà {nguoi_dai_dien}. Chức vụ: {chuc_vu_dai_dien}',
            '# '.$b.': {ho_ten}',
            'Giới tính: {gioi_tinh}. Ngày sinh: {ngay_sinh}. Quốc tịch: Việt Nam',
            'Số CCCD: {so_cccd}. Ngày cấp: {ngay_cap_cccd}',
            'Địa chỉ thường trú: {dia_chi_thuong_tru}',
            'Điện thoại: {dien_thoai_nv}. Email: {email}',
            'Trình độ: {trinh_do}',
            'Số tài khoản: {so_tai_khoan} tại ngân hàng {ngan_hang}',
        ];
    }

    /**
     * Dòng đặc biệt: "^ " căn giữa đậm, "~ " căn giữa, "# " đậm, "? " đoạn điều kiện theo trường đầu tiên, "" dòng trống.
     * {key} là thẻ trường (key chuẩn của ContractFieldCatalog).
     */
    private function document(array $lines): string
    {
        $html = '';
        foreach ($lines as $line) {
            if ($line === '') {
                $html .= '<p><br></p>';

                continue;
            }
            $text = substr($line, 2);
            $html .= match (substr($line, 0, 2)) {
                '^ ' => '<p style="text-align:center"><strong>'.$this->inline($text).'</strong></p>',
                '~ ' => '<p style="text-align:center">'.$this->inline($text).'</p>',
                '# ' => '<p><strong>'.$this->inline($text).'</strong></p>',
                '? ' => '<p data-if="'.$this->firstField($text).'">'.$this->inline($text).'</p>',
                default => '<p style="text-align:justify">'.$this->inline($line).'</p>',
            };
        }

        return $html;
    }

    private function signatures(string $left, string $leftKey, string $right, string $rightKey): string
    {
        $cell = fn (string $title, string $key) => '<td style="width:50%"><p style="text-align:center"><strong>'.htmlspecialchars($title, ENT_NOQUOTES, 'UTF-8').'</strong></p>'
            .'<p style="text-align:center">(Ký, ghi rõ họ tên)</p><p><br></p><p><br></p><p><br></p>'
            .'<p style="text-align:center"><strong>'.$this->field($key).'</strong></p></td>';

        return '<table><tbody><tr>'.$cell($left, $leftKey).$cell($right, $rightKey).'</tr></tbody></table>';
    }

    private function inline(string $text): string
    {
        return preg_replace_callback('/\{([a-z][a-z0-9_]*)\}/', fn (array $m) => $this->field($m[1]), htmlspecialchars($text, ENT_NOQUOTES, 'UTF-8'));
    }

    private function firstField(string $text): string
    {
        preg_match('/\{([a-z][a-z0-9_]*)\}/', $text, $m);

        return $this->canonical($m[1] ?? '');
    }

    private function field(string $key): string
    {
        $key = $this->canonical($key);

        return '<span data-field="'.$key.'" contenteditable="false">'.htmlspecialchars(ContractFieldCatalog::get($key)['label'], ENT_NOQUOTES, 'UTF-8').'</span>';
    }

    private function canonical(string $key): string
    {
        if (ContractFieldCatalog::resolve($key) !== $key) {
            throw new \LogicException("Mẫu gốc dùng trường không có trong danh mục: {$key}");
        }

        return $key;
    }
}
