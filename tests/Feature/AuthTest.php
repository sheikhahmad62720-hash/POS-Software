<?php

namespace Tests\Feature;

use App\Models\Role;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $this->seedBase();
        $user = $this->makeUser(Role::SUPER_ADMIN, [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $response = $this->post(route('login'), [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_password_is_rejected(): void
    {
        $this->seedBase();
        $this->makeUser(Role::SUPER_ADMIN, [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $response = $this->from(route('login'))->post(route('login'), [
            'email' => 'admin@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertRedirect(route('login'));
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_login(): void
    {
        $this->seedBase();
        $this->makeUser(Role::CASHIER, [
            'email' => 'cashier@example.com',
            'password' => 'password123',
            'is_active' => false,
        ]);

        $response = $this->from(route('login'))->post(route('login'), [
            'email' => 'cashier@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_user_can_logout(): void
    {
        $this->seedBase();
        $user = $this->makeUser();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
