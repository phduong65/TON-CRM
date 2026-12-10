<?php

namespace App\Http\Requests\Payroll;

use App\Models\PayrollStaffingSheet;
use App\Services\Hr\HrAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStaffingSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->can('edit-payroll-staffing')) {
            return false;
        }

        // Chi nhánh phải nằm trong phạm vi quản lý của người tạo.
        return ! $this->filled('branch_id') || app(HrAccess::class)->manages($user, (int) $this->input('branch_id'), 'edit-payroll-staffing');
    }

    protected function prepareForValidation(): void
    {
        // Ô chọn tháng (type=month) gửi "YYYY-MM"; quy về ngày 1 của tháng.
        if (! $this->filled('period_start') && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $this->input('period_month'))) {
            $this->merge(['period_start' => $this->input('period_month').'-01']);
        }
    }

    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id,deleted_at,NULL'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'source' => ['required', Rule::in(array_keys(PayrollStaffingSheet::SOURCES))],
            '_modal' => ['nullable', 'string', 'max:100'],
            'period_month' => ['nullable', 'string', 'max:7'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $start = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('period_start'));
            if ($start === false || $start->day !== 1) {
                $validator->errors()->add('period_start', 'Kỳ lương phải bắt đầu từ ngày 1 của tháng.');

                return;
            }
            $branch = (int) $this->input('branch_id');
            if (PayrollStaffingSheet::query()->where('branch_id', $branch)->where('period_start', $start->toDateString())->exists()) {
                $validator->errors()->add('period_start', 'Chi nhánh này đã có cơ cấu nhân sự của tháng '.$start->format('m/Y').'.');

                return;
            }
            if ($this->input('source') === 'previous' && ! PayrollStaffingSheet::query()->where('branch_id', $branch)->where('status', 'approved')
                ->where('period_start', $start->subMonthNoOverflow()->toDateString())->exists()) {
                $validator->errors()->add('source', 'Chưa có cơ cấu đã duyệt của tháng trước để sao chép.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['branch_id' => 'chi nhánh', 'period_start' => 'tháng', 'source' => 'nguồn dữ liệu'];
    }
}
