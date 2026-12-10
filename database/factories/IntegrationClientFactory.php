<?php

namespace Database\Factories;

use App\Models\IntegrationClient;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Chỉ dùng cho test: token/secret sinh ngẫu nhiên; dùng withCredentials() để tự cung cấp giá trị.
 *
 * @extends Factory<IntegrationClient>
 */
class IntegrationClientFactory extends Factory
{
    protected $model = IntegrationClient::class;

    public function definition(): array
    {
        return [
            'name'           => 'Client ' . fake()->word(),
            'key_id'         => 'ik_' . Str::lower(Str::random(20)),
            'token_hash'     => IntegrationClient::hashToken(Str::random(40)),
            'signing_secret' => Str::random(48),
            'allowed_ips'    => null,
            'abilities'      => ['reviews:write'],
            'is_active'      => true,
        ];
    }

    public function withCredentials(string $token, string $secret): static
    {
        return $this->state(fn () => [
            'token_hash'     => IntegrationClient::hashToken($token),
            'signing_secret' => $secret,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
