<?php

namespace App\Http\Requests\Insurance;

use App\Models\InsuranceChangeReport;
use App\Services\Hr\HrAccess;
use Illuminate\Foundation\Http\FormRequest;

/** Đánh dấu một biến động đã báo cơ quan BHXH (số tham chiếu, ghi chú). Quyền kiểm theo chi nhánh của biến động. */
class InsuranceChangeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $change = $this->route('change');
        $user = $this->user();

        return $user !== null && $change instanceof InsuranceChangeReport
            && app(HrAccess::class)->manages($user, $change->branch_id ? (int) $change->branch_id : null, 'manage-insurance');
    }

    public function rules(): array
    {
        return [
            'reference_no' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            '_modal' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['reference_no' => 'số tham chiếu', 'note' => 'ghi chú'];
    }
}
