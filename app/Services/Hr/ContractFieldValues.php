<?php

namespace App\Services\Hr;

use App\Models\ContractCompanySetting;
use App\Models\Employee;
use App\Models\EmployeeContract;

final class ContractFieldValues
{
    private const GENDERS = ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'];

    /**
     * Callers must eager-load the relations first (`$employee->load(['hrProfile', 'branch'])`):
     * this class never lazy-loads, an unloaded relation is treated as null.
     *
     * @return array<string,?string> canonical key => value, always containing every catalog key
     */
    public function for(?EmployeeContract $contract, ?Employee $employee, ?ContractCompanySetting $company): array
    {
        $values = array_fill_keys(array_keys(ContractFieldCatalog::all()), null);
        $money = fn ($v) => number_format((float) $v, 0, ',', '.');
        $date = fn ($d) => $d?->format('d/m/Y');
        $words = fn ($d) => $d ? sprintf('ngày %02d tháng %02d năm %d', $d->day, $d->month, $d->year) : null;
        $text = fn ($v) => ($v === null || $v === '') ? null : (string) $v;

        $profile = $employee?->relationLoaded('hrProfile') ? $employee->hrProfile : null;
        $branch = $employee?->relationLoaded('branch') ? $employee->branch : null;
        $values = array_replace($values, [
            'ten_cong_ty' => $text($company?->company_name ?? $branch?->name),
            'dia_chi_tru_so' => $text($company?->address),
            'ma_so_thue' => $text($company?->tax_number),
            'dien_thoai' => $text($company?->phone),
            'nguoi_dai_dien' => $text($company?->representative),
            'chuc_vu_dai_dien' => $text($company?->representative_title),
            'dia_diem_lam_viec' => $text($company?->work_location),
            'ngay_tra_luong' => $text($company?->pay_day),
            'ho_ten' => $text($employee?->name),
            'ma_nv' => $text($employee?->code),
            'gioi_tinh' => $text(self::GENDERS[$profile?->gender] ?? $profile?->gender),
            'ngay_sinh' => $date($profile?->date_of_birth),
            'so_cccd' => $text($profile?->identity_number),
            'ngay_cap_cccd' => $date($profile?->identity_issued_on),
            'dia_chi_thuong_tru' => $text($profile?->address),
            'dien_thoai_nv' => $text($employee?->phone),
            'email' => $text($employee?->email),
            'trinh_do' => $text($profile?->education_level),
            'ngan_hang' => $text($profile?->bank_name),
            'so_tai_khoan' => $text($profile?->bank_account),
        ]);
        if (! $contract) {
            return $values;
        }

        $allowances = collect($contract->allowances ?? []);
        $isPosition = fn ($a) => ($a['code'] ?? null) === 'position' || in_array($a['name'] ?? '', ['Phụ cấp chức vụ', 'Chức vụ'], true);
        $unit = fn ($a) => ($a['unit'] ?? 'monthly') === 'monthly' ? 'tháng' : 'ngày làm việc';
        $position = $allowances->first($isPosition);
        $others = $allowances->reject($isPosition)->filter(fn ($a) => (float) ($a['amount'] ?? 0) > 0);
        $performance = (float) $contract->performance_salary;
        $total = $contract->monthlyTotal();

        return array_replace($values, [
            'so_hop_dong' => $text($contract->number),
            'loai_hop_dong' => $contract->typeLabel(),
            'ngay_lap' => $date($contract->drafted_on),
            'ngay_ky' => $date($contract->signed_on),
            'ngay_ky_chu' => $words($contract->signed_on),
            'ngay_hieu_luc' => $date($contract->starts_on),
            'ngay_hieu_luc_chu' => $words($contract->starts_on),
            'ngay_het_han' => $contract->ends_on ? $date($contract->ends_on) : 'Không thời hạn',
            'ngay_het_han_chu' => $words($contract->ends_on),
            'thoi_han' => $contract->starts_on
                ? ($contract->ends_on ? 'từ '.$date($contract->starts_on).' đến '.$date($contract->ends_on) : 'không xác định thời hạn')
                : null,
            'so_ngay_thu_viec' => $contract->probation_days
                ? (string) $contract->probation_days
                : ($contract->type === 'probation' && $contract->starts_on && $contract->ends_on
                    ? (string) ((int) $contract->starts_on->diffInDays($contract->ends_on) + 1)
                    : null),
            'chuc_danh' => $text($contract->position_title),
            'phong_ban' => $text($contract->department),
            'muc_luong' => $money($contract->base_salary),
            'luong_hieu_suat' => $money($performance),
            'luong_hieu_suat_neu_co' => $performance > 0 ? $money($performance) : null,
            'luong_dong_bhxh' => $money($contract->insuranceSalary()),
            'phu_cap' => $text($allowances->map(fn ($a) => ($a['name'] ?? '').': '.$money($a['amount'] ?? 0).' đồng/'.$unit($a).(! empty($a['insured']) ? ' · chọn đóng BHXH' : ''))->implode("\n")),
            'phu_cap_chuc_vu' => $position && (float) ($position['amount'] ?? 0) > 0 ? $money($position['amount'] ?? 0) : null,
            'phu_cap_khac' => $text($others->map(fn ($a) => ($a['name'] ?? '').': '.$money($a['amount'] ?? 0).' đồng/'.$unit($a))->implode('; ')),
            'tong_thu_nhap' => $money($total),
            'tong_thu_nhap_neu_co' => $total > (float) $contract->base_salary ? $money($total) : null,
            'thoi_gian_lam_viec' => $text($contract->working_hours ?: $company?->working_hours),
        ]);
    }
}
