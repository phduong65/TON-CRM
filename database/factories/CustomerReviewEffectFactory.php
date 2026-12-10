<?php

namespace Database\Factories;

use App\Models\CustomerReviewEffect;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * customer_review_id và employee_id bắt buộc truyền khi tạo (Branch/Employee chưa có factory).
 *
 * @extends Factory<CustomerReviewEffect>
 */
class CustomerReviewEffectFactory extends Factory
{
    protected $model = CustomerReviewEffect::class;

    public function definition(): array
    {
        return [
            'kind'   => 'penalty',
            'points' => -10,
            'month'  => (int) now()->month,
            'year'   => (int) now()->year,
        ];
    }
}
