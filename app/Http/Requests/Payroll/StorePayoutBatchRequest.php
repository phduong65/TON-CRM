<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollLine;
use App\Models\PayrollPayoutBatch;
use App\Models\PayrollPeriod;
use App\Services\Hr\HrAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Lập bảng chi lương: kỳ đã duyệt, hình thức, các dòng lương thuộc kỳ. Chi nhánh ngoài phạm vi là 403. */
class StorePayoutBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $period = PayrollPeriod::query()->find((int) $this->input('period_id'));

        return $this->user() !== null && ($period === null || app(HrAccess::class)->manages($this->user(), (int) $period->branch_id, 'create-payouts'));
    }

    public function rules(): array
    {
        return [
            'period_id' => ['required', 'integer', 'exists:payroll_periods,id'],
            'type' => ['required', Rule::in(array_keys(PayrollPayoutBatch::TYPES))],
            'line_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'line_ids.*' => ['integer', 'distinct'],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $period = PayrollPeriod::query()->find((int) $this->input('period_id'));
            if (! $period->isApproved()) {
                $validator->errors()->add('period_id', 'Chỉ lập bảng chi lương khi bảng lương đã được duyệt.');

                return;
            }
            $ids = array_map('intval', $this->input('line_ids'));
            if (PayrollLine::query()->where('period_id', $period->id)->whereIn('id', $ids)->count() !== count($ids)) {
                $validator->errors()->add('line_ids', 'Có dòng lương không thuộc kỳ đã chọn.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['period_id' => 'kỳ lương', 'type' => 'hình thức chi', 'line_ids' => 'danh sách nhân viên'];
    }
}
