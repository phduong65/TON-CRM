<?php

namespace App\Http\Requests;

use App\Models\PayrollParameter;
use App\Services\Hr\HrAccess;
use App\Services\Hr\Payroll\ParameterSchema;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayrollParameterRequest extends FormRequest
{
    /** Giá trị đã chuẩn hoá theo kiểu của khoá (điền sau khi validate). */
    private mixed $normalized = null;

    private bool $hasNormalized = false;

    private function current(): ?PayrollParameter
    {
        $parameter = $this->route('parameter');

        return $parameter instanceof PayrollParameter ? $parameter : null;
    }

    private function key(): string
    {
        return (string) ($this->current()?->key ?? $this->input('key'));
    }

    private function branchId(): ?int
    {
        $current = $this->current();
        if ($current) {
            return $current->branch_id ? (int) $current->branch_id : null;
        }

        return $this->filled('branch_id') ? (int) $this->input('branch_id') : null;
    }

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user) {
            return false;
        }
        $schema = app(ParameterSchema::class);
        $permission = 'edit-payroll-settings';
        // Tham số bảo hiểm cũng được sửa bởi người giữ quyền riêng của nhóm bảo hiểm (nếu quyền đó tồn tại).
        if (! $user->can($permission) && $schema->isInsurance($this->key()) && $user->can('edit-insurance-settings')) {
            $permission = 'edit-insurance-settings';
        }

        return app(HrAccess::class)->manages($user, $this->branchId(), $permission);
    }

    public function rules(): array
    {
        $isUpdate = $this->current() !== null;
        $scalar = function (string $attribute, mixed $value, \Closure $fail) {
            if (! is_scalar($value) || strlen((string) $value) > 100) {
                $fail('Giá trị không hợp lệ.');
            }
        };

        return [
            'key' => [$isUpdate ? 'prohibited' : 'required', Rule::in(array_keys(config('payroll.parameters', [])))],
            'branch_id' => [$isUpdate ? 'prohibited' : 'nullable', 'integer', 'exists:branches,id,deleted_at,NULL'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'legal_basis' => ['required', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:2000'],
            'value' => ['nullable', $scalar],
            'value_map' => ['nullable', 'array'],
            'value_map.*' => ['nullable', $scalar],
            'value_text' => ['nullable', 'string', 'max:3000'],
            '_modal' => ['nullable', 'string', 'max:100'],
            '_parameter_id' => ['nullable', 'integer'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || ! app(ParameterSchema::class)->has($this->key())) {
                return;
            }
            try {
                $this->normalized = app(ParameterSchema::class)->normalize($this->key(), $this->only(['value', 'value_map', 'value_text']));
                $this->hasNormalized = true;
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($field, $message);
                    }
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'legal_basis.required' => 'Hãy ghi căn cứ pháp lý (số văn bản, điều khoản) cho giá trị này.',
            'effective_from.required' => 'Hãy chọn ngày bắt đầu hiệu lực.',
        ];
    }

    public function attributes(): array
    {
        return ['effective_from' => 'ngày hiệu lực', 'legal_basis' => 'căn cứ', 'note' => 'ghi chú', 'key' => 'khoá tham số', 'value' => 'giá trị'];
    }

    /** @return array{key: string, branch_id: ?int, value: mixed, effective_from: string, legal_basis: string, note: ?string} */
    public function payload(): array
    {
        $this->validated();
        if (! $this->hasNormalized) {
            throw new \LogicException('Giá trị chưa được chuẩn hoá.');
        }

        return [
            'key' => $this->key(), 'branch_id' => $this->branchId(), 'value' => $this->normalized,
            'effective_from' => (string) $this->input('effective_from'), 'legal_basis' => trim((string) $this->input('legal_basis')),
            'note' => $this->filled('note') ? trim((string) $this->input('note')) : null,
        ];
    }
}
