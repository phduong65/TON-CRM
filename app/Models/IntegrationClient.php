<?php

namespace App\Models;

use Database\Factories\IntegrationClientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Máy khách tích hợp (n8n...) gọi API /api/integrations/v1. Token lưu băm sha256;
 * signing_secret lưu mã hoá (cast `encrypted`) vì cần giá trị gốc để tính HMAC.
 */
class IntegrationClient extends Model
{
    /** @use HasFactory<IntegrationClientFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'key_id',
        'token_hash',
        'signing_secret',
        'allowed_ips',
        'abilities',
        'is_active',
        'last_used_at',
    ];

    protected $hidden = ['token_hash', 'signing_secret'];

    protected function casts(): array
    {
        return [
            'signing_secret' => 'encrypted',
            'allowed_ips'    => 'array',
            'abilities'      => 'array',
            'is_active'      => 'boolean',
            'last_used_at'   => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function hasAbility(string $ability): bool
    {
        $abilities = $this->abilities ?? [];

        return in_array('*', $abilities, true) || in_array($ability, $abilities, true);
    }
}
