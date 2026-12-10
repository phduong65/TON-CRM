<?php

namespace App\Http\Requests;

use App\Rules\ContractFileType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HrContractRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $normalize = fn ($value) => is_string($value) && preg_match('/^\d{1,3}(\.\d{3})+$/', $value) ? str_replace('.', '', $value) : $value;
        $data = [];
        foreach (['base_salary', 'performance_salary'] as $field) {
            if ($this->has($field)) {
                $data[$field] = $normalize($this->input($field));
            }
        }
        if (is_array($this->input('allowances'))) {
            $data['allowances'] = array_map(function ($item) use ($normalize) {
                if (is_array($item) && array_key_exists('amount', $item)) {
                    $item['amount'] = $normalize($item['amount']);
                }

                return $item;
            }, $this->input('allowances'));
        }
        $this->merge($data);
    }

    public function authorize(): bool
    {
        return $this->user()?->can('manage-employee-contracts') ?? false;
    }

    public function rules(): array
    {
        return [
            'employee_id' => 'required|integer|exists:employees,id,deleted_at,NULL',
            'number' => ['required', 'string', 'max:100', Rule::unique('employee_contracts')->ignore($this->route('contract'))],
            'type' => 'required|string|max:100', 'starts_on' => 'required|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,docx,xlsx,xls', 'extensions:pdf,jpg,jpeg,png,docx,xlsx,xls', 'max:10240', new ContractFileType],
            'files' => 'nullable|array|max:10',
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,docx,xlsx,xls', 'extensions:pdf,jpg,jpeg,png,docx,xlsx,xls', 'max:10240', new ContractFileType],
            'drafted_on' => 'nullable|date', 'signed_on' => 'nullable|date',
            'position_title' => 'nullable|string|max:255', 'department' => 'nullable|string|max:255',
            'base_salary' => 'nullable|numeric|min:0|max:999999999999',
            'performance_salary' => 'nullable|numeric|min:0|max:999999999999',
            'template_id' => 'nullable|integer|exists:contract_templates,id,deleted_at,NULL',
            'allowances' => 'nullable|array|max:30',
            'allowances.*' => 'array:name,amount,unit,insured,prorated',
            'allowances.*.name' => 'required|string|max:100',
            'allowances.*.amount' => 'required|numeric|min:0|max:999999999999',
            'allowances.*.unit' => 'required|in:monthly,workday',
            'allowances.*.insured' => 'required|boolean',
            'allowances.*.prorated' => 'required|boolean',
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            $files = collect($this->file('files', []));
            if ($this->hasFile('file')) {
                $files->push($this->file('file'));
            }
            if ($files->filter()->sum(fn ($file) => $file->getSize() ?: 0) > 50 * 1024 * 1024) {
                $validator->errors()->add('files', 'Tổng dung lượng mỗi lần tải lên không được vượt quá 50 MB.');
            }
            foreach ((array) $this->input('allowances', []) as $index => $allowance) {
                if (is_array($allowance) && ! empty($allowance['insured']) && ($allowance['unit'] ?? '') !== 'monthly') {
                    $validator->errors()->add("allowances.$index.insured", 'Khoản đóng BHXH phải là khoản theo tháng.');
                }
            }
        }];
    }
}
