<?php

namespace App\Console\Commands;

use App\Models\IntegrationClient;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Xoay token + signing secret của một máy khách. Giá trị cũ mất hiệu lực ngay; giá trị mới in đúng một lần.
 * Usage: php artisan integrations:client-rotate ik_xxx
 */
class IntegrationClientRotate extends Command
{
    protected $signature = 'integrations:client-rotate {key_id : key_id của máy khách}';

    protected $description = 'Xoay token + signing secret của máy khách tích hợp (chỉ hiển thị một lần)';

    public function handle(): int
    {
        $client = IntegrationClient::where('key_id', (string) $this->argument('key_id'))->first();
        if (! $client) {
            $this->error('Không tìm thấy máy khách với key_id này.');

            return self::FAILURE;
        }

        $token = 'pcrm_' . Str::random(48);
        $secret = Str::random(64);

        $client->forceFill([
            'token_hash'     => IntegrationClient::hashToken($token),
            'signing_secret' => $secret,
        ])->save();

        $this->warn('Lưu ngay các giá trị dưới đây — sẽ KHÔNG hiển thị lại. Giá trị cũ đã vô hiệu.');
        $this->line('X-Integration-Key : ' . $client->key_id);
        $this->line('Bearer token      : ' . $token);
        $this->line('Signing secret    : ' . $secret);

        return self::SUCCESS;
    }
}
