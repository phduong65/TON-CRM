<?php

namespace Tests\Feature\Integrations;

use App\Models\IntegrationClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IntegrationClientCommandsTest extends TestCase
{
    use RefreshDatabase;

    private function extract(string $output, string $label): string
    {
        $this->assertSame(1, preg_match('/' . preg_quote($label, '/') . '\s*:\s*(\S+)/', $output, $m), "Thiếu dòng {$label}");

        return $m[1];
    }

    public function test_create_prints_credentials_once_and_stores_only_hash_and_encrypted_secret(): void
    {
        $this->assertSame(0, Artisan::call('integrations:client-create', ['name' => 'n8n', '--ip' => ['1.2.3.4']]));
        $output = Artisan::output();

        $keyId = $this->extract($output, 'X-Integration-Key');
        $token = $this->extract($output, 'Bearer token');
        $secret = $this->extract($output, 'Signing secret');

        $client = IntegrationClient::where('key_id', $keyId)->first();
        $this->assertNotNull($client);
        $this->assertSame('n8n', $client->name);
        $this->assertSame(['1.2.3.4'], $client->allowed_ips);
        $this->assertSame(['reviews:write'], $client->abilities);
        $this->assertTrue($client->is_active);
        $this->assertSame(hash('sha256', $token), $client->token_hash);
        $this->assertSame($secret, $client->signing_secret);

        $raw = DB::table('integration_clients')->first();
        $this->assertStringNotContainsString($token, json_encode($raw));
        $this->assertStringNotContainsString($secret, json_encode($raw));
    }

    public function test_rotate_replaces_token_and_secret(): void
    {
        $client = IntegrationClient::factory()->withCredentials('old-token', 'old-secret')->create();

        $this->assertSame(0, Artisan::call('integrations:client-rotate', ['key_id' => $client->key_id]));
        $output = Artisan::output();

        $token = $this->extract($output, 'Bearer token');
        $secret = $this->extract($output, 'Signing secret');
        $fresh = $client->fresh();
        $this->assertSame(hash('sha256', $token), $fresh->token_hash);
        $this->assertSame($secret, $fresh->signing_secret);
        $this->assertNotSame(hash('sha256', 'old-token'), $fresh->token_hash);
    }

    public function test_rotate_unknown_key_fails(): void
    {
        $this->artisan('integrations:client-rotate', ['key_id' => 'ik_nope'])->assertExitCode(1);
    }
}
