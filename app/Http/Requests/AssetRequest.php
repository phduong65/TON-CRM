<?php

namespace App\Http\Requests;

use App\Models\AssetCategory;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssetRequest extends FormRequest
{
    public const MONEY_FIELDS = ['original_value', 'renewal_cost'];

    /** Loại nhóm đã chọn (nguồn sự thật cho `type`). */
    private ?string $categoryType = null;

    public static function normalizeMoney(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^\d{1,3}(\.\d{3})+$/', $value) ? str_replace('.', '', $value) : $value;
    }

    protected function prepareForValidation(): void
    {
        $data = [];
        foreach (self::MONEY_FIELDS as $field) {
            if ($this->has($field)) {
                $data[$field] = self::normalizeMoney($this->input($field));
            }
        }
        $category = $this->filled('asset_category_id') ? AssetCategory::query()->find($this->input('asset_category_id')) : null;
        $this->categoryType = $category?->type;
        if ($this->categoryType) {
            $data['_submitted_type'] = $this->input('type');
            $data['type'] = $this->categoryType;
        }
        $this->merge($data);
    }

    public function authorize(): bool
    {
        $permission = $this->isMethod('POST') ? 'create-assets' : 'edit-assets';

        return $this->user()?->can($permission) ?? false;
    }

    public function rules(): array
    {
        return self::rulesFor((string) $this->input('type'), $this->route('asset')?->id);
    }

    /** Dùng chung cho form và nhập file. */
    public static function rulesFor(string $type, ?int $ignoreId = null): array
    {
        $digital = $type === 'digital';

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('assets', 'code')->ignore($ignoreId)],
            'name' => 'required|string|max:150',
            'asset_category_id' => 'required|integer|exists:asset_categories,id,deleted_at,NULL',
            'type' => 'required|in:physical,digital',
            'branch_id' => 'required|integer|exists:branches,id,deleted_at,NULL',
            'purchase_date' => 'nullable|date',
            'original_value' => 'nullable|numeric|min:0|max:9999999999999',
            'useful_life_months' => 'nullable|integer|min:1|max:600',
            'status' => 'nullable|in:stock,in_use,repair,lost,disposed',
            'disposed_on' => 'nullable|date',
            'condition' => 'nullable|string|max:50',
            'serial_no' => 'nullable|string|max:100',
            'vendor' => 'nullable|string|max:150',
            'plan_name' => [$digital ? 'required' : 'nullable', 'string', 'max:150'],
            'seats' => [$digital ? 'required' : 'nullable', 'integer', 'min:1', 'max:65535'],
            'renewal_date' => 'nullable|date',
            'renewal_cycle_months' => 'nullable|integer|min:1|max:120',
            'renewal_cost' => 'nullable|numeric|min:0|max:9999999999999',
            'account_ref' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:2000',
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $submitted = $this->input('_submitted_type');
            if ($this->categoryType && $submitted && $submitted !== $this->categoryType) {
                $validator->errors()->add('type', 'Loại tài sản không khớp với nhóm đã chọn.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['code' => 'mã tài sản', 'name' => 'tên tài sản', 'asset_category_id' => 'nhóm', 'branch_id' => 'chi nhánh',
            'purchase_date' => 'ngày mua', 'original_value' => 'nguyên giá', 'useful_life_months' => 'thời gian sử dụng',
            'plan_name' => 'gói dịch vụ', 'seats' => 'số lượt cấp', 'renewal_date' => 'ngày gia hạn', 'renewal_cycle_months' => 'chu kỳ gia hạn',
            'renewal_cost' => 'chi phí gia hạn', 'account_ref' => 'tài khoản'];
    }

    public function messages(): array
    {
        return ['code.unique' => 'Mã tài sản đã tồn tại (kể cả tài sản đã xoá).', 'code.regex' => 'Mã chỉ gồm chữ, số và các ký tự . _ - /'];
    }

    /** Dữ liệu sẵn sàng ghi DB. */
    public function payload(): array
    {
        return self::cleanPayload(collect($this->validated())->except(['_modal'])->all());
    }

    /** Chuẩn hoá dữ liệu đã kiểm tra: bỏ trường tài sản số với thiết bị vật lý, đồng bộ ngày thanh lý. */
    public static function cleanPayload(array $data): array
    {
        $data['original_value'] = $data['original_value'] ?? 0;
        $data['status'] = $data['status'] ?? 'stock';
        $data['disposed_on'] = $data['status'] === 'disposed' ? ($data['disposed_on'] ?? today()->toDateString()) : null;
        if (($data['type'] ?? null) !== 'digital') {
            $data = array_merge($data, ['plan_name' => null, 'seats' => 1, 'renewal_date' => null, 'renewal_cycle_months' => null, 'renewal_cost' => null, 'account_ref' => null]);
        }

        return $data;
    }
}
