<?php

namespace App\Http\Requests\Insurance;

use App\Models\Branch;
use App\Models\InsuranceUnitSetting;
use App\Services\Hr\HrAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Cấu hình đơn vị tham gia BHXH của chi nhánh. Quyền kiểm theo chi nhánh. */
class InsuranceUnitSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $branch = $this->route('branch');
        $user = $this->user();

        return $user !== null && $branch instanceof Branch && app(HrAccess::class)->manages($user, (int) $branch->id, 'edit-insurance-settings');
    }

    public function rules(): array
    {
        return [
            'unit_code' => ['nullable', 'string', 'max:50'],
            'agency_name' => ['nullable', 'string', 'max:200'],
            'pay_in_lieu_mode' => ['required', Rule::in(array_keys(InsuranceUnitSetting::PAY_IN_LIEU_MODES))],
            'payment_due_day' => ['nullable', 'integer', 'between:1,31'],
            'note' => ['nullable', 'string', 'max:1000'],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['unit_code' => 'mã đơn vị', 'agency_name' => 'cơ quan BHXH', 'pay_in_lieu_mode' => 'cách chi trả thay BHXH', 'payment_due_day' => 'ngày hạn nộp', 'note' => 'ghi chú'];
    }
}
