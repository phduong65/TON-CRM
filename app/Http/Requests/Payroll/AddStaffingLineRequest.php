<?php

namespace App\Http\Requests\Payroll;

use App\Services\Hr\HrAccess;
use Illuminate\Foundation\Http\FormRequest;

class AddStaffingLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sheet = $this->route('sheet');

        return (bool) ($this->user()?->can('edit-payroll-staffing') && $sheet
            && app(HrAccess::class)->manages($this->user(), (int) $sheet->branch_id, 'edit-payroll-staffing'));
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', 'exists:employees,id,deleted_at,NULL'],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['employee_id' => 'nhân viên'];
    }
}
