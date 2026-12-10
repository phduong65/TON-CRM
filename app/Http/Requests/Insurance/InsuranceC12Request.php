<?php

namespace App\Http\Requests\Insurance;

use App\Models\InsuranceC12Record;
use App\Services\Hr\HrAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Nhập/sửa số liệu mẫu C12 kèm file (pdf/jpg/png tối đa 10MB, kiểm loại thật theo nội dung file). */
class InsuranceC12Request extends FormRequest
{
    private const MONEY_FIELDS = ['insured_salary_fund', 'amount_due', 'amount_paid', 'prior_balance', 'late_interest'];

    private function record(): ?InsuranceC12Record
    {
        $record = $this->route('record');

        return $record instanceof InsuranceC12Record ? $record : null;
    }

    private function branchId(): ?int
    {
        return $this->record() ? (int) $this->record()->branch_id : ($this->filled('branch_id') ? (int) $this->input('branch_id') : null);
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(HrAccess::class)->manages($user, $this->branchId(), 'upload-c12');
    }

    /** Cho phép gõ "1.234.567" hoặc có khoảng trắng; dấu thập phân không hỗ trợ (số tiền là đồng chẵn). */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (self::MONEY_FIELDS as $field) {
            $value = $this->input($field);
            if (is_string($value)) {
                $text = trim($value);
                $merge[$field] = preg_match('/^-?\d{1,3}([. ]\d{3})+$/', $text) ? str_replace(['.', ' '], '', $text) : $text;
            }
        }
        if (is_string($this->input('headcount'))) {
            $merge['headcount'] = trim($this->input('headcount'));
        }
        $this->merge($merge);
    }

    public function rules(): array
    {
        $create = $this->record() === null;
        $money = ['numeric', 'between:0,999999999999'];

        return [
            // Chi nhánh và tháng chỉ chọn lúc tạo; khi sửa bị cấm đổi.
            'branch_id' => $create ? ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')] : ['prohibited'],
            'month' => $create ? ['required', 'date_format:Y-m'] : ['prohibited'],
            'unit_code' => ['nullable', 'string', 'max:50'],
            'headcount' => ['required', 'integer', 'min:0', 'max:1000000'],
            'insured_salary_fund' => ['required', ...$money],
            'amount_due' => ['required', ...$money],
            'amount_paid' => ['nullable', ...$money],
            // Số dư kỳ trước: âm là nợ.
            'prior_balance' => ['required', 'numeric', 'between:-999999999999,999999999999'],
            'late_interest' => ['required', ...$money],
            'note' => ['nullable', 'string', 'max:2000'],
            'file' => [$create ? 'required' : 'nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png'],
            '_modal' => ['nullable', 'string', 'max:100'],
            '_record_id' => ['nullable', 'integer'],
        ];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'chi nhánh', 'month' => 'tháng', 'headcount' => 'số lao động', 'insured_salary_fund' => 'quỹ lương đóng bảo hiểm', 'amount_due' => 'số phải đóng',
            'amount_paid' => 'số đã nộp', 'prior_balance' => 'số dư kỳ trước', 'late_interest' => 'tiền chậm đóng', 'file' => 'file C12', 'unit_code' => 'mã đơn vị', 'note' => 'ghi chú'];
    }

    public function messages(): array
    {
        return ['file.mimes' => 'File C12 chỉ nhận PDF, JPG hoặc PNG.', 'file.mimetypes' => 'File C12 chỉ nhận PDF, JPG hoặc PNG.', 'file.max' => 'File C12 tối đa 10MB.',
            'file.required' => 'Hãy đính kèm file C12.'];
    }
}
