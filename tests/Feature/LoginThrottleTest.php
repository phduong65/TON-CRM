<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginThrottleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email): User
    {
        return User::factory()->create(['email' => $email, 'password' => Hash::make('dung-mat-khau'), 'status' => 'active']);
    }

    private function attempt(string $email, string $password, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->from(route('login'))
            ->post(route('login'), ['email' => $email, 'password' => $password]);
    }

    private function failFiveTimes(string $email): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->attempt($email, 'sai')->assertSessionHasErrors(['email' => 'Email hoặc mật khẩu không chính xác.']);
        }
    }

    public function test_sixth_attempt_is_blocked_even_with_the_right_password(): void
    {
        $this->user('a@example.test');
        $this->failFiveTimes('a@example.test');

        $this->attempt('a@example.test', 'dung-mat-khau')->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertStringContainsString('thử quá nhiều lần', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_letter_case_of_the_email_does_not_bypass_the_limit(): void
    {
        $this->failFiveTimes('a@example.test');

        $this->attempt('A@Example.TEST', 'sai');
        $this->assertStringContainsString('thử quá nhiều lần', session('errors')->first('email'));
    }

    public function test_other_accounts_on_the_same_network_are_not_locked(): void
    {
        $other = $this->user('b@example.test');
        $this->failFiveTimes('a@example.test');

        $this->attempt('b@example.test', 'dung-mat-khau')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($other);
    }

    public function test_same_account_can_sign_in_from_another_network(): void
    {
        $user = $this->user('a@example.test');
        $this->failFiveTimes('a@example.test');

        $this->attempt('a@example.test', 'dung-mat-khau', '10.0.0.2')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_limit_ends_after_one_minute(): void
    {
        $user = $this->user('a@example.test');
        $this->failFiveTimes('a@example.test');
        $this->travel(61)->seconds();

        $this->attempt('a@example.test', 'dung-mat-khau')->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    private function apiAttempt(string $email, string $password, string $ip = '10.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/login', ['email' => $email, 'password' => $password]);
    }

    public function test_api_blocks_the_sixth_attempt_and_issues_no_token(): void
    {
        $user = $this->user('a@example.test');
        for ($i = 0; $i < 5; $i++) {
            $this->apiAttempt('a@example.test', 'sai')->assertStatus(422)
                ->assertJsonPath('errors.email.0', 'Email hoặc mật khẩu không đúng.');
        }

        $response = $this->apiAttempt('A@Example.TEST', 'dung-mat-khau')->assertStatus(422);
        $this->assertStringContainsString('thử quá nhiều lần', $response->json('errors.email.0'));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_api_limit_does_not_lock_other_accounts_or_networks_and_ends_after_a_minute(): void
    {
        $this->user('a@example.test');
        $this->user('b@example.test');
        for ($i = 0; $i < 6; $i++) {
            $this->apiAttempt('a@example.test', 'sai')->assertStatus(422);
        }

        $this->apiAttempt('b@example.test', 'dung-mat-khau')->assertOk();
        $this->apiAttempt('a@example.test', 'dung-mat-khau', '10.0.0.2')->assertOk();
        $this->travel(61)->seconds();
        $this->apiAttempt('a@example.test', 'dung-mat-khau')->assertOk();
    }

    public function test_api_successful_login_clears_the_counter(): void
    {
        $this->user('a@example.test');
        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < 4; $i++) {
                $this->apiAttempt('a@example.test', 'sai')->assertStatus(422);
            }
            $this->apiAttempt('a@example.test', 'dung-mat-khau')->assertOk();
        }
    }

    public function test_web_and_api_share_one_counter(): void
    {
        $this->user('a@example.test');
        $this->failFiveTimes('a@example.test');

        $response = $this->apiAttempt('a@example.test', 'dung-mat-khau')->assertStatus(422);
        $this->assertStringContainsString('thử quá nhiều lần', $response->json('errors.email.0'));
    }

    public function test_successful_login_clears_the_counter(): void
    {
        $this->user('a@example.test');
        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < 4; $i++) {
                $this->attempt('a@example.test', 'sai');
            }
            $this->attempt('a@example.test', 'dung-mat-khau')->assertRedirect('/dashboard');
            $this->post(route('logout'));
        }
        $this->assertGuest();
    }
}
