<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\PasswordResetAfterProviderLink;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Feature\Http\Controllers\AbstractThirdPartyAuthController;

/**
 * Someone may register with another person's email and set a password before the owner arrives.
 * When the owner signs in with a provider that has verified the email, that password must stop working.
 */
class OAuthAccountTakeoverTest extends AbstractThirdPartyAuthController
{
    use RefreshDatabase;

    public function test_linking_unverified_account_resets_its_password(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create([
            'password' => Hash::make('attacker-password'),
            'remember_token' => 'attacker-remember-token',
        ]);
        $this->mockUser('github', random_int(100, 1000), fake()->userName, $user->email);

        $response = $this->get('/auth/github/callback');

        $response->assertRedirect(RouteServiceProvider::HOME);
        $response->assertSessionHas('account-status', __(
            'You signed in with :provider. For security, the password of this account has been reset: we have emailed you a link to set a new one.',
            ['provider' => 'GitHub'],
        ));
        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(Hash::check('attacker-password', $user->password));
        $this->assertNotSame('attacker-remember-token', $user->remember_token);
        $this->assertTrue($user->hasVerifiedEmail());
        Notification::assertSentTo(
            $user,
            PasswordResetAfterProviderLink::class,
            fn (PasswordResetAfterProviderLink $notification): bool => $notification->provider === 'GitHub'
                && $this->app['auth.password.broker']->tokenExists($user, $notification->token),
        );
    }

    public function test_linking_verified_account_keeps_its_password(): void
    {
        Notification::fake();
        $user = User::factory()->create(['password' => Hash::make('owner-password')]);
        $this->mockUser('google', random_int(100, 1000), fake()->userName, $user->email);

        $response = $this->get('/auth/google/callback');

        $response->assertSessionMissing('account-status');
        $this->assertTrue(Hash::check('owner-password', $user->refresh()->password));
        Notification::assertNothingSent();
    }

    public function test_login_completes_when_reset_email_fails(): void
    {
        Exceptions::fake();
        $exception = new TransportException('Unable to send an email: Forbidden (code 401).');
        Notification::shouldReceive('send')->andThrow($exception);
        $user = User::factory()->unverified()->create(['password' => Hash::make('attacker-password')]);
        $this->mockUser('github', random_int(100, 1000), fake()->userName, $user->email);

        $response = $this->get('/auth/github/callback');

        $response->assertRedirect(RouteServiceProvider::HOME);
        $response->assertSessionHas('account-status', __(
            'You signed in with :provider. For security, the password of this account has been reset: use "Forgot your password?" to set a new one.',
            ['provider' => 'GitHub'],
        ));
        $this->assertAuthenticatedAs($user);
        $this->assertFalse(Hash::check('attacker-password', $user->refresh()->password));
        Exceptions::assertReported(fn (TransportException $e): bool => $e === $exception);
    }

    public function test_other_sessions_are_logged_out_after_password_change(): void
    {
        $user = User::factory()->create(['password' => Hash::make('password')]);
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);

        $user->forceFill(['password' => Hash::make('new-password')])->save();
        // A new request resolves the user from the session, as a real one does
        $this->app['auth']->forgetGuards();

        $this->get(RouteServiceProvider::HOME)->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_account_status_is_shown_on_the_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['account-status' => 'Status for the user'])
            ->get(RouteServiceProvider::HOME);

        $response->assertSee('Status for the user');
    }
}
