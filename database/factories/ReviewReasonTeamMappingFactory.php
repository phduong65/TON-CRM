<?php

namespace Database\Factories;

use App\Models\ReviewReasonTeamMapping;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * branch_id và team_id bắt buộc truyền khi tạo.
 *
 * @extends Factory<ReviewReasonTeamMapping>
 */
class ReviewReasonTeamMappingFactory extends Factory
{
    protected $model = ReviewReasonTeamMapping::class;

    public function definition(): array
    {
        return ['reason_category' => 'food'];
    }
}
