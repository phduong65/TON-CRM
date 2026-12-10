<?php

namespace App\Services\Hr;

final class ContractFieldCatalog
{
    public const COMPANY = 'company';

    public const EMPLOYEE = 'employee';

    public const CONTRACT = 'contract';

    public const GROUPS = [self::COMPANY => 'Công ty', self::EMPLOYEE => 'Người lao động', self::CONTRACT => 'Hợp đồng'];

    /** key => [group, label, aliases, sensitive, empty]. empty: dots | date_words */
    private static function definitions(): array
    {
        $f = fn (string $group, string $label, array $aliases = [], bool $sensitive = false, string $empty = 'dots') => compact('group', 'label', 'aliases', 'sensitive', 'empty');
        $c = self::COMPANY;
        $e = self::EMPLOYEE;
        $h = self::CONTRACT;

        return [
            'ten_cong_ty' => $f($c, 'Tên công ty', ['company_name']),
            'dia_chi_tru_so' => $f($c, 'Địa chỉ trụ sở', ['company_address']),
            'ma_so_thue' => $f($c, 'Mã số thuế', ['company_tax_number']),
            'dien_thoai' => $f($c, 'Điện thoại'),
            'nguoi_dai_dien' => $f($c, 'Người đại diện', ['representative']),
            'chuc_vu_dai_dien' => $f($c, 'Chức vụ người đại diện', ['representative_title']),
            'dia_diem_lam_viec' => $f($c, 'Địa điểm làm việc'),
            'ngay_tra_luong' => $f($c, 'Ngày trả lương hằng tháng'),

            'ho_ten' => $f($e, 'Họ và tên', ['employee_name']),
            'ma_nv' => $f($e, 'Mã NV', ['employee_code']),
            'gioi_tinh' => $f($e, 'Giới tính'),
            'ngay_sinh' => $f($e, 'Ngày sinh', ['date_of_birth']),
            'so_cccd' => $f($e, 'Số CCCD', ['identity_number'], true),
            'ngay_cap_cccd' => $f($e, 'Ngày cấp CCCD', [], true),
            'dia_chi_thuong_tru' => $f($e, 'Địa chỉ thường trú', ['employee_address']),
            'dien_thoai_nv' => $f($e, 'Điện thoại NV'),
            'email' => $f($e, 'Email'),
            'trinh_do' => $f($e, 'Trình độ'),
            'ngan_hang' => $f($e, 'Ngân hàng', [], true),
            'so_tai_khoan' => $f($e, 'Số tài khoản', [], true),

            'so_hop_dong' => $f($h, 'Số hợp đồng', ['contract_number']),
            'loai_hop_dong' => $f($h, 'Loại hợp đồng', ['contract_type']),
            'ngay_lap' => $f($h, 'Ngày lập dd/mm/yyyy', ['drafted_on']),
            'ngay_ky' => $f($h, 'Ngày ký dd/mm/yyyy', ['signed_on']),
            'ngay_ky_chu' => $f($h, 'Ngày ký (ngày … tháng … năm …)', [], false, 'date_words'),
            'ngay_hieu_luc' => $f($h, 'Ngày hiệu lực dd/mm/yyyy', ['starts_on']),
            'ngay_hieu_luc_chu' => $f($h, 'Ngày hiệu lực (chữ)', [], false, 'date_words'),
            'ngay_het_han' => $f($h, 'Ngày hết hạn dd/mm/yyyy', ['ends_on']),
            'ngay_het_han_chu' => $f($h, 'Ngày hết hạn (chữ)', [], false, 'date_words'),
            'thoi_han' => $f($h, 'Thời hạn (từ … đến … / không xác định)'),
            'so_ngay_thu_viec' => $f($h, 'Số ngày (thử việc)'),
            'chuc_danh' => $f($h, 'Chức danh', ['position_title']),
            'phong_ban' => $f($h, 'Phòng ban', ['department']),
            'muc_luong' => $f($h, 'Mức lương (… đồng)', ['base_salary']),
            'luong_hieu_suat' => $f($h, 'Lương hiệu suất mục tiêu', ['performance_salary']),
            'luong_hieu_suat_neu_co' => $f($h, 'Lương hiệu suất mục tiêu (trống nếu 0)'),
            'luong_dong_bhxh' => $f($h, 'Lương căn cứ đóng BHXH', ['insurance_salary']),
            'phu_cap' => $f($h, 'Phụ cấp, khoản bổ sung khác (theo HĐ)', ['allowances']),
            'phu_cap_chuc_vu' => $f($h, 'Phụ cấp chức vụ (trống nếu 0)'),
            'phu_cap_khac' => $f($h, 'Phụ cấp khác (nối bằng "; ")'),
            'tong_thu_nhap' => $f($h, 'Tổng thu nhập thỏa thuận', ['monthly_total']),
            'tong_thu_nhap_neu_co' => $f($h, 'Tổng thu nhập (trống nếu chỉ có lương cơ bản)'),
            'thoi_gian_lam_viec' => $f($h, 'Thời giờ làm việc'),
        ];
    }

    public static function all(): array
    {
        return self::definitions();
    }

    public static function resolve(string $key): ?string
    {
        $key = strtolower(trim($key));
        $all = self::definitions();
        if (isset($all[$key])) {
            return $key;
        }
        foreach ($all as $canonical => $def) {
            if (in_array($key, $def['aliases'], true)) {
                return $canonical;
            }
        }

        return null;
    }

    public static function has(string $key): bool
    {
        return self::resolve($key) !== null;
    }

    public static function get(string $key): ?array
    {
        $canonical = self::resolve($key);

        return $canonical ? self::definitions()[$canonical] : null;
    }

    public static function isSensitive(string $key): bool
    {
        return (self::get($key)['sensitive'] ?? false) === true;
    }

    /** group => list of [key,label,sensitive] for the editor's field panel. */
    public static function grouped(): array
    {
        $out = [];
        foreach (self::definitions() as $key => $def) {
            $out[$def['group']][] = ['key' => $key, 'label' => $def['label'], 'sensitive' => $def['sensitive']];
        }

        return $out;
    }

    /**
     * Danh mục phẳng cho trình soạn (JSON): nhóm + từng trường theo đúng thứ tự khai báo.
     *
     * @return array{groups: array<string,string>, fields: list<array{key:string,label:string,group:string,aliases:list<string>,sensitive:bool}>}
     */
    public static function forEditor(): array
    {
        $fields = [];
        foreach (self::definitions() as $key => $def) {
            $fields[] = ['key' => $key, 'label' => $def['label'], 'group' => $def['group'], 'aliases' => array_values($def['aliases']), 'sensitive' => $def['sensitive']];
        }

        return ['groups' => self::GROUPS, 'fields' => $fields];
    }
}
