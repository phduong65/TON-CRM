<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\AssetRequest;
use App\Models\PayrollStaffingLine;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\Money;
use App\Services\Hr\Payroll\PayrollComponentCatalog;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStaffingLineRequest extends FormRequest
{
    private const MONEY = ['base_salary', 'performance_salary', 'hourly_rate', 'insured_salary'];

    public function authorize(): bool
    {
        $line = $this->route('line');

        return (bool) ($this->user()?->can('edit-payroll-staffing') && $line
            && app(HrAccess::class)->manages($this->user(), (int) $line->sheet->branch_id, 'edit-payroll-staffing'));
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (self::MONEY as $field) {
            if ($this->has($field)) {
                $data[$field] = AssetRequest::normalizeMoney($this->input($field));
            }
        }
        if (is_array($this->input('allowances'))) {
            $data['allowances'] = array_map(fn ($v) => AssetRequest::normalizeMoney($v), $this->input('allowances'));
        }
        $this->merge($data);
    }

    public function rules(): array
    {
        $money = ['numeric', 'regex:/^\d{1,12}(\.\d{1,4})?$/', 'min:0', 'max:'.Money::MAX];

        return [
            'pay_basis' => ['required', Rule::in(array_keys(PayrollStaffingLine::PAY_BASES))],
            'base_salary' => ['required', ...$money],
            'performance_salary' => ['required', ...$money],
            'hourly_rate' => ['nullable', 'required_if:pay_basis,hourly', ...$money],
            'insured_salary' => ['required', ...$money],
            'is_insured' => ['nullable', 'boolean'],
            'pit_method' => ['required', Rule::in(array_keys(PayrollStaffingLine::PIT_METHODS))],
            'has_commitment_08' => ['nullable', 'boolean'],
            'dependents_count' => ['required', 'integer', 'min:0', 'max:20'],
            'note' => ['nullable', 'string', 'max:500'],
            'allowances' => ['nullable', 'array', 'max:100'],
            'allowances.*' => ['nullable', ...$money],
            '_modal' => ['nullable', 'string', 'max:100'],
            '_line_id' => ['nullable', 'integer'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $line = $this->route('line');
            if (! $line || ! is_array($this->input('allowances'))) {
                return;
            }
            // Chỉ nhận khoản phụ cấp đang hoạt động của chi nhánh.
            $codes = app(PayrollComponentCatalog::class)->forBranch((int) $line->sheet->branch_id)->where('group', 'allowance')->keys()->all();
            foreach (array_keys($this->input('allowances')) as $code) {
                if (! in_array((string) $code, $codes, true)) {
                    $validator->errors()->add('allowances.'.$code, 'Khoản phụ cấp "'.$code.'" không tồn tại hoặc đã ngừng sử dụng.');
                }
            }
        }];
    }

    public function attributes(): array
    {
        return ['base_salary' => 'lương cơ bản', 'performance_salary' => 'lương hiệu quả', 'hourly_rate' => 'đơn giá lương giờ',
            'insured_salary' => 'lương đóng bảo hiểm', 'pit_method' => 'cách khấu trừ thuế', 'pay_basis' => 'hình thức trả lương',
            'dependents_count' => 'số người phụ thuộc', 'note' => 'ghi chú'];
    }

    /** @return array<string, mixed> số tiền quy về số nguyên đồng */
    public function payload(): array
    {
        $data = collect($this->validated())->only(['pay_basis', 'pit_method', 'dependents_count', 'note'])->all();
        foreach (['base_salary', 'performance_salary', 'insured_salary'] as $field) {
            $data[$field] = Money::fromDecimal((string) $this->input($field));
        }
        $data['hourly_rate'] = $this->filled('hourly_rate') ? Money::fromDecimal((string) $this->input('hourly_rate')) : null;
        $data['is_insured'] = $this->boolean('is_insured');
        $data['has_commitment_08'] = $this->boolean('has_commitment_08');
        $data['dependents_count'] = (int) $data['dependents_count'];
        $data['note'] = isset($data['note']) && trim($data['note']) !== '' ? trim($data['note']) : null;
        if (is_array($this->input('allowances'))) {
            $data['allowances'] = collect($this->input('allowances'))->map(fn ($v) => $v === null || $v === '' ? 0 : Money::fromDecimal((string) $v))->all();
        }

        return $data;
    }
}
