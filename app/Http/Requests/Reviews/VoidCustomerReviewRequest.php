<?php

namespace App\Http\Requests\Reviews;

use Illuminate\Foundation\Http\FormRequest;

class VoidCustomerReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        $review = $this->route('customerReview');

        return (bool) $this->user()?->can('manage-customer-reviews')
            && $review instanceof \App\Models\CustomerReview
            && app(\App\Services\Reviews\ReviewAccess::class)->canAccess($this->user(), $review); // chặn IDOR theo chi nhánh
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['reason' => 'lý do huỷ'];
    }
}
