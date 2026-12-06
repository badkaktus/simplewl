<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_mail_transport_failure_is_reported_and_shown_to_user(): void
    {
        Exceptions::fake();

        $exception = new TransportException('Unable to send an email: Forbidden (code 401).');
        Password::shouldReceive('sendResetLink')->once()->andThrow($exception);

        $response = $this->from('/forgot-password')
            ->post('/forgot-password', ['email' => 'user@example.com']);

        $response->assertRedirect('/forgot-password');
        $response->assertSessionHasErrors([
            'email' => __('We could not send the password reset email. Please try again later.'),
        ]);
        $response->assertSessionHasInput('email', 'user@example.com');

        Exceptions::assertReported(fn (TransportException $e): bool => $e === $exception);
    }

    public function test_unknown_email_gets_the_same_response_as_existing_one(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $existing = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);
        $unknown = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.com']);

        $message = __('If an account with this email exists, we have sent a password reset link.');
        foreach ([$existing, $unknown] as $response) {
            $response->assertRedirect('/forgot-password');
            $response->assertSessionHasNoErrors();
            $response->assertSessionHas('status', $message);
        }
    }

    public function test_repeated_request_for_same_email_gets_the_same_response(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);
        $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', __('If an account with this email exists, we have sent a password reset link.'));
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
    }

    public function test_reset_link_requests_are_rate_limited_by_ip(): void
    {
        Notification::fake();

        for ($i = 0; $i < RouteServiceProvider::AUTH_EMAILS_PER_MINUTE; $i++) {
            $this->post('/forgot-password', ['email' => "user{$i}@example.com"])->assertRedirect();
        }

        $this->post('/forgot-password', ['email' => 'another@example.com'])->assertStatus(429);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification): true {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user): true {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response->assertSessionHasNoErrors();

            return true;
        });
    }
}
