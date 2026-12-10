<?php

namespace App\Http\Requests;

use App\Models\Team;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTeamRequest extends FormRequest
{
    public const MAX_DEPTH = 5;

    public function authorize(): bool
    {
        // Quyền đã được middleware can:create-teams / can:edit-teams trên route kiểm tra
        return true;
    }

    /** Team đang sửa (null khi tạo mới). */
    protected function team(): ?Team
    {
        return null;
    }

    protected function codeRule(): array
    {
        return ['required', 'string', 'max:50', Rule::unique('teams', 'code')->whereNull('deleted_at')];
    }

    public function rules(): array
    {
        return [
            'code' => $this->codeRule(),
            'name' => 'required|string|max:255',
            'branch_id' => 'required|exists:branches,id',
            'description' => 'nullable|string|max:500',
            'is_office' => 'boolean',
            'is_active' => 'boolean',
            'parent_id' => ['nullable', 'integer', Rule::exists('teams', 'id')->whereNull('deleted_at')],
            'sort_order' => 'nullable|integer|min:0|max:9999',
        ];
    }

    public function attributes(): array
    {
        return ['parent_id' => 'phòng ban cha', 'sort_order' => 'thứ tự'];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $parentId = $this->input('parent_id');
            if ($validator->errors()->isNotEmpty() || ! $parentId) {
                return;
            }
            $parentId = (int) $parentId;
            $branchId = (int) $this->input('branch_id');
            $team = $this->team();

            $parent = Team::find($parentId);
            if (! $parent || (int) $parent->branch_id !== $branchId) {
                $validator->errors()->add('parent_id', 'Phòng ban cha phải cùng chi nhánh.');

                return;
            }
            if ($team) {
                if ($parentId === $team->id) {
                    $validator->errors()->add('parent_id', 'Phòng ban không thể là cha của chính nó.');

                    return;
                }
                if (in_array($parentId, $team->descendantIds(), true)) {
                    $validator->errors()->add('parent_id', 'Không thể chọn phòng ban con làm phòng ban cha.');

                    return;
                }
            }

            // Độ sâu: số cấp tổ tiên của cha + chính nó + chiều cao nhánh con (khi sửa)
            $parents = Team::query()->where('branch_id', $branchId)->pluck('parent_id', 'id');
            $depth = 1;
            $cursor = $parentId;
            $guard = 0;
            while ($cursor && $guard++ < 50) {
                $depth++;
                $cursor = $parents->get($cursor);
            }
            $height = 0;
            if ($team) {
                $level = [$team->id];
                while ($level && $height < 50) {
                    $next = $parents->filter(fn ($p) => $p !== null && in_array((int) $p, $level, true))->keys()->all();
                    if (! $next) {
                        break;
                    }
                    $height++;
                    $level = $next;
                }
            }
            if ($depth + $height > self::MAX_DEPTH) {
                $validator->errors()->add('parent_id', 'Sơ đồ tổ chức tối đa '.self::MAX_DEPTH.' cấp phòng ban.');
            }
        }];
    }
}
