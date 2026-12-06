<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\Wishlist;
use App\Providers\RouteServiceProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(RouteServiceProvider::HOME);
    }

    public function test_users_cant_register_with_taken_name(): void
    {
        $existingUser = User::factory()->create();

        $response = $this->post('/register', [
            'name' => $existingUser->name,
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', [
            'email' => 'test@example.com',
        ]);
    }

    public function test_users_cant_register_with_name_that_breaks_wishlist_url(): void
    {
        $response = $this->post('/register', [
            'name' => 'john/doe',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertGuest();
    }

    public function test_new_users_have_default_wishlist(): void
    {
        $email = fake()->email;
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(302);

        $user = User::where('email', $email)->first();

        $this->assertDatabaseHas(Wishlist::TABLE_NAME, [
            'user_id' => $user->id,
            'title' => Wishlist::DEFAULT_WISHLIST_TITLE,
            'slug' => Wishlist::DEFAULT_WISHLIST_SLUG,
        ]);
    }

    public function test_registration_is_rate_limited_by_ip(): void
    {
        for ($i = 0; $i < RouteServiceProvider::AUTH_EMAILS_PER_MINUTE; $i++) {
            $this->post('/register', ['name' => 'john/doe'])->assertRedirect();
        }

        $this->post('/register', ['name' => 'john/doe'])->assertStatus(429);
    }
}
