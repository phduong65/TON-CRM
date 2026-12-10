<?php

namespace App\Console\Commands;

use App\Models\IntegrationClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Tạo máy khách tích hợp. In token + signing secret ĐÚNG MỘT LẦN (DB chỉ lưu băm token và secret mã hoá).
 * Usage: php artisan integrations:client-create "n8n" --ip=1.2.3.4
 */
class IntegrationClientCreate extends Command
{
    protected $signature = 'integrations:client-create
                            {name : Tên máy khách (vd: n8n)}
                            {--ip=* : IP được phép gọi (lặp lại nhiều lần; bỏ trống = không giới hạn)}
                            {--ability=* : Quyền (mặc định reviews:write)}';

    protected $description = 'Tạo máy khách tích hợp và in token + signing secret (chỉ hiển thị một lần)';

    public function handle(): int
    {
        $abilities = array_values(array_filter((array) $this->option('ability'))) ?: ['reviews:write'];
        $ips = array_values(array_filter((array) $this->option('ip')));

        $token = 'pcrm_' . Str::random(48);
        $secret = Str::random(64);

        $client = IntegrationClient::create([
            'name'           => (string) $this->argument('name'),
            'key_id'         => 'ik_' . Str::lower(Str::random(24)),
            'token_hash'     => IntegrationClient::hashToken($token),
            'signing_secret' => $secret,
            'allowed_ips'    => $ips ?: null,
            'abilities'      => $abilities,
            'is_active'      => true,
        ]);

        $this->warn('Lưu ngay các giá trị dưới đây — sẽ KHÔNG hiển thị lại.');
        $this->line('X-Integration-Key : ' . $client->key_id);
        $this->line('Bearer token      : ' . $token);
        $this->line('Signing secret    : ' . $secret);

        return self::SUCCESS;
    }
}
