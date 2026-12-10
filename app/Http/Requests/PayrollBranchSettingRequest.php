<?php

namespace App\Http\Requests;

use App\Models\PayrollBranchSetting;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollBranchSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('edit-payroll-settings') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (['standard_days_fixed', 'standard_hours_per_day', 'attendance_mismatch_threshold_days'] as $field) {
            if (is_string($this->input($field))) {
                $data[$field] = str_replace(',', '.', trim($this->input($field)));
            }
        }
        $this->merge($data);
    }

    public function rules(): array
    {
        return [
            'wage_region' => ['required', Rule::in(array_keys(PayrollBranchSetting::REGIONS))],
            'standard_days_mode' => ['required', Rule::in(array_keys(PayrollBranchSetting::DAYS_MODES))],
            'standard_days_fixed' => ['nullable', 'numeric', 'min:1', 'max:31'],
            'standard_hours_per_day' => ['required', 'numeric', 'min:1', 'max:24'],
            'staffing_due_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'pay_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'require_timesheet_confirmation' => ['nullable', 'boolean'],
            'require_separate_approver' => ['nullable', 'boolean'],
            'night_premium_enabled' => ['nullable', 'boolean'],
            'payslip_question_days' => ['required', 'integer', 'min:0', 'max:31'],
            'attendance_mismatch_threshold_days' => ['required', 'numeric', 'min:0', 'max:31'],
            'payslip_email_include_amounts' => ['nullable', 'boolean'],
            '_modal' => ['nullable', 'string', 'max:100'],
            '_branch_id' => ['nullable', 'integer'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('standard_days_mode') === 'fixed' && ! $this->filled('standard_days_fixed')) {
                $validator->errors()->add('standard_days_fixed', 'Hãy nhập số ngày công chuẩn khi chọn chế độ số ngày cố định.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['wage_region' => 'vùng lương', 'standard_days_fixed' => 'số ngày công chuẩn', 'standard_hours_per_day' => 'số giờ chuẩn mỗi ngày',
            'staffing_due_day' => 'ngày chốt định biên', 'pay_day' => 'ngày trả lương', 'payslip_question_days' => 'số ngày được hỏi phiếu lương',
            'attendance_mismatch_threshold_days' => 'ngưỡng lệch công'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = collect($this->validated())->except(['_modal', '_branch_id'])->all();
        foreach (['require_timesheet_confirmation', 'require_separate_approver', 'night_premium_enabled', 'payslip_email_include_amounts'] as $flag) {
            $data[$flag] = $this->boolean($flag);
        }
        $data['standard_days_fixed'] = $data['standard_days_mode'] === 'fixed' ? $this->input('standard_days_fixed') : null;
        foreach (['staffing_due_day', 'pay_day'] as $day) {
            $data[$day] = $this->filled($day) ? (int) $this->input($day) : null;
        }

        return $data;
    }
}
