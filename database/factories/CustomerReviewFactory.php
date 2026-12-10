<?php

namespace Database\Factories;

use App\Models\CustomerReview;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<CustomerReview> */
class CustomerReviewFactory extends Factory
{
    protected $model = CustomerReview::class;

    public function definition(): array
    {
        return [
            'reference_code'      => 'CRV-' . now()->format('Ym') . '-' . str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'source_system'       => 'pss',
            'event_id'            => (string) Str::uuid(),
            'external_session_id' => (string) fake()->numberBetween(1000, 99999),
            'source'              => 'payment_qr',
            'rating'              => 2,
            'sentiment'           => 'bad',
            'issue_tags'          => [],
            'category_ratings'    => [],
            'occurred_at'         => now(),
            'business_date'       => now()->toDateString(),
            'served_by_raw'       => [],
            'integrity_flags'     => [],
            'status'              => CustomerReview::STATUS_RECORDED,
            'points_total'        => 0,
            'capped'              => false,
        ];
    }
}
