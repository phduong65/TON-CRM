<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Hash;

class EnsurePasswordChangedTest extends StaffAccountTestCase
{
    public function test_user_with_must_change_password_is_redirected_to_the_password_form(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'must_change_password' => true]);
        $this->emp(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('profile.show').'#password');
        $this->actingAs($user)->get(route('staff-requests.index'))->assertRedirect(route('profile.show').'#password');
        $this->actingAs($user)->getJson(route('dashboard'))->assertStatus(423);
    }

    public function test_profile_and_logout_remain_available(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'must_change_password' => true]);

        $this->actingAs($user)->get(route('profile.show'))->assertOk();
        $this->actingAs($user)->post(route('logout'))->assertRedirect('/');
    }

    public function test_changing_the_password_clears_the_flag(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active', 'must_change_password' => true]);

        $this->actingAs($user)->put(route('profile.password'), ['current_password' => 'password', 'password' => 'MatKhauMoi123', 'password_confirmation' => 'MatKhauMoi123'])->assertRedirect();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertNotNull($user->password_set_at);
        $this->assertTrue(Hash::check('MatKhauMoi123', $user->password));
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_user_without_the_flag_is_not_affected(): void
    {
        $user = $this->userWithRole('staff', ['status' => 'active']);
        $this->emp(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }
}
