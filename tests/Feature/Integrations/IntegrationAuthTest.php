<?php

namespace Tests\Feature\Integrations;

use Tests\Feature\Reviews\ReviewTestCase;

class IntegrationAuthTest extends ReviewTestCase
{
    public function test_request_without_machine_headers_gets_401_json_not_redirect(): void
    {
        $response = $this->postJson(self::URL, $this->payload());

        $response->assertStatus(401)->assertJson(['ok' => false, 'error' => 'invalid_token']);
        $this->assertFalse($response->isRedirect());
    }

    public function test_wrong_token_is_rejected(): void
    {
        $this->signedPost($this->payload(), ['Authorization' => 'Bearer wrong-token'])
            ->assertStatus(401)->assertJson(['error' => 'invalid_token']);
    }

    public function test_missing_bearer_is_rejected(): void
    {
        $this->signedPost($this->payload(), ['Authorization' => null])
            ->assertStatus(401)->assertJson(['error' => 'invalid_token']);
    }

    public function test_unknown_key_and_inactive_client_are_rejected(): void
    {
        $this->signedPost($this->payload(), ['X-Integration-Key' => 'ik_unknown'])->assertStatus(401);

        $this->client->update(['is_active' => false]);
        $this->signedPost($this->payload())->assertStatus(401)->assertJson(['error' => 'invalid_token']);
    }

    public function test_wrong_signature_is_rejected(): void
    {
        $this->signedPost($this->payload(), ['X-Signature' => str_repeat('a', 64)])
            ->assertStatus(401)->assertJson(['error' => 'invalid_signature']);
    }

    public function test_body_modified_after_signing_is_rejected(): void
    {
        $signedBody = json_encode($this->payload(), JSON_UNESCAPED_UNICODE);
        $ts = time();
        $sig = hash_hmac('sha256', $ts . '.' . $signedBody, self::SECRET);
        $tampered = str_replace('"rating":2', '"rating":5', $signedBody);
        $this->assertNotSame($signedBody, $tampered);

        $this->signedPost($tampered, ['ts' => $ts, 'X-Signature' => $sig])
            ->assertStatus(401)->assertJson(['error' => 'invalid_signature']);
    }

    public function test_stale_and_future_timestamps_are_rejected(): void
    {
        $this->signedPost($this->payload(), ['ts' => time() - 301])->assertStatus(401)->assertJson(['error' => 'stale_timestamp']);
        $this->signedPost($this->payload(), ['ts' => time() + 301])->assertStatus(401)->assertJson(['error' => 'stale_timestamp']);
        $this->signedPost($this->payload(), ['ts' => time() - 290])->assertOk();
    }

    public function test_ip_outside_allowlist_is_forbidden_and_inside_is_allowed(): void
    {
        $this->client->update(['allowed_ips' => ['10.9.9.9']]);
        $this->signedPost($this->payload())->assertStatus(403)->assertJson(['error' => 'ip_not_allowed']);

        $this->client->update(['allowed_ips' => ['10.9.9.9', '127.0.0.1']]);
        $this->signedPost($this->payload())->assertOk();
    }

    public function test_client_without_ability_is_forbidden(): void
    {
        $this->client->update(['abilities' => ['something:else']]);

        $this->signedPost($this->payload())->assertStatus(403)->assertJson(['error' => 'missing_ability']);
    }

    public function test_logged_in_admin_session_without_machine_headers_gets_401(): void
    {
        $response = $this->actingAs($this->admin)->postJson(self::URL, $this->payload());

        $response->assertStatus(401);
    }

    public function test_exceeding_rate_limit_returns_429_json(): void
    {
        for ($i = 0; $i < 120; $i++) {
            $this->signedPost($this->payload(), ['Authorization' => 'Bearer wrong'])->assertStatus(401);
        }

        $this->signedPost($this->payload(), ['Authorization' => 'Bearer wrong'])
            ->assertStatus(429)->assertJson(['ok' => false, 'error' => 'rate_limited']);
    }

    public function test_valid_request_succeeds_and_updates_last_used_at(): void
    {
        $this->assertNull($this->client->fresh()->last_used_at);

        $this->signedPost($this->payload())->assertOk()->assertJson(['ok' => true]);

        $this->assertNotNull($this->client->fresh()->last_used_at);
    }

    public function test_replaying_identical_signed_request_is_not_blocked_by_nonce_cache(): void
    {
        $body = json_encode($this->payload(), JSON_UNESCAPED_UNICODE);
        $ts = time();

        $this->signedPost($body, ['ts' => $ts])->assertOk()->assertJson(['duplicate' => false]);
        $this->signedPost($body, ['ts' => $ts])->assertOk()->assertJson(['duplicate' => true]);
    }
}
