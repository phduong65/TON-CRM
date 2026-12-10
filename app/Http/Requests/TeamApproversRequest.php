<?php

namespace App\Http\Requests;

use App\Services\Hr\Approvals\TeamApproverResolver;
use Illuminate\Foundation\Http\FormRequest;

class TeamApproversRequest extends FormRequest
{
    public const MAX_APPROVERS = 10;

    public function authorize(): bool
    {
        return $this->user()?->can('manage-team-approvers') ?? false;
    }

    public function rules(): array
    {
        return [
            'user_ids' => ['nullable', 'array', 'max:'.self::MAX_APPROVERS],
            'user_ids.*' => ['integer', 'distinct', function (string $attribute, mixed $value, \Closure $fail) {
                // Ứng viên: tài khoản đang hoạt động và có approve-team-requests hoặc quyền duyệt toàn hệ thống.
                if (! app(TeamApproverResolver::class)->candidateUsers()->whereKey($value)->exists()) {
                    $fail('Có người được chọn không đủ điều kiện làm người duyệt (cần tài khoản hoạt động và có quyền duyệt).');
                }
            }],
            '_modal' => 'nullable|string|max:100',
        ];
    }

    public function attributes(): array
    {
        return ['user_ids' => 'người duyệt'];
    }

    public function messages(): array
    {
        return ['user_ids.max' => 'Mỗi đội nhóm có tối đa '.self::MAX_APPROVERS.' người duyệt.'];
    }
}
