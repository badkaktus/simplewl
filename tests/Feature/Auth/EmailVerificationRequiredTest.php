<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserAttributes;
use App\Models\Wishlist;
use App\Providers\RouteServiceProvider;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Feature\Http\Controllers\AbstractThirdPartyAuthController;

class EmailVerificationRequiredTest extends AbstractThirdPartyAuthController
{
    use RefreshDatabase;

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get(RouteServiceProvider::HOME);

        $response->assertRedirect(route('verification.notice'));
    }

    public function test_unverified_user_can_open_profile_to_fix_email(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->actingAs($user)->get('/profile');

        $response->assertOk();
    }

    public function test_verified_user_can_open_wishlist(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(RouteServiceProvider::HOME);

        $response->assertOk();
    }

    public function test_user_without_email_has_nothing_to_verify(): void
    {
        $user = User::factory()->unverified()->create(['email' => null]);

        $this->assertTrue($user->hasVerifiedEmail());
        $this->actingAs($user)->get(RouteServiceProvider::HOME)->assertOk();
    }

    public function test_registration_sends_verification_email(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::whereEmail('test@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_registration_completes_when_verification_email_fails(): void
    {
        Exceptions::fake();
        $exception = new TransportException('Unable to send an email: Forbidden (code 401).');
        $this->failMailing($exception);

        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $user = User::whereEmail('test@example.com')->firstOrFail();
        $response->assertRedirect(RouteServiceProvider::HOME);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(Wishlist::TABLE_NAME, [
            'user_id' => $user->id,
            'slug' => Wishlist::DEFAULT_WISHLIST_SLUG,
        ]);
        Exceptions::assertReported(fn (TransportException $e): bool => $e === $exception);
    }

    public function test_resend_failure_is_reported_and_shown_to_user(): void
    {
        Exceptions::fake();
        $exception = new TransportException('Unable to send an email: Forbidden (code 401).');
        $user = User::factory()->unverified()->create();
        $this->failMailing($exception);

        $response = $this->actingAs($user)
            ->from('/verify-email')
            ->post('/email/verification-notification');

        $response->assertRedirect('/verify-email');
        $response->assertSessionHasErrors([
            'email' => __('We could not send the verification email. Please try again later.'),
        ]);
        Exceptions::assertReported(fn (TransportException $e): bool => $e === $exception);
    }

    public function test_oauth_user_with_verified_email_is_verified(): void
    {
        Notification::fake();
        $email = 'google-user@example.com';
        $this->mockUser('google', random_int(100, 1000), fake()->userName, $email);

        $this->get('/auth/google/callback')->assertRedirect(RouteServiceProvider::HOME);

        $user = User::whereEmail($email)->firstOrFail();
        $this->assertNotNull($user->email_verified_at);
        Notification::assertNotSentTo($user, VerifyEmail::class);
    }

    public function test_oauth_user_without_verified_email_is_not_blocked(): void
    {
        Notification::fake();
        $googleId = random_int(100, 1000);
        $this->mockUser('google', $googleId, fake()->userName, 'unverified@example.com', false);

        $this->get('/auth/google/callback');

        $user = UserAttributes::whereGoogleId($googleId)->firstOrFail()->user;
        $this->assertNull($user->email);
        $this->actingAs($user)->get(RouteServiceProvider::HOME)->assertOk();
        Notification::assertNothingSent();
    }

    public function test_oauth_login_verifies_email_of_linked_user(): void
    {
        $user = User::factory()->unverified()->create();
        $this->mockUser('github', random_int(100, 1000), fake()->userName, $user->email);

        $this->get('/auth/github/callback');

        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_telegram_user_does_not_get_verification_email(): void
    {
        Notification::fake();
        $telegramId = random_int(100, 1000);
        $this->mockUser('telegram', $telegramId, fake()->userName);

        $this->get('/auth/telegram/callback');

        $user = UserAttributes::whereTelegramId($telegramId)->firstOrFail()->user;
        $this->actingAs($user)->get(RouteServiceProvider::HOME)->assertOk();
        Notification::assertNothingSent();
    }

    private function failMailing(TransportException $exception): void
    {
        Notification::shouldReceive('send')->andThrow($exception);
    }
}
