<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use App\Models\UserAttributes;
use App\Notifications\PasswordResetAfterProviderLink;
use App\Services\UserService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

abstract class AbstractAuthProvider implements AuthProviderInterface
{
    public function __construct(private readonly UserService $userService) {}

    public function findUser(SocialiteUser $user): User
    {
        $attributes = UserAttributes::where($this->providerIdColumn(), $user->getId())->first();
        if ($attributes?->user) {
            return $attributes->user;
        }

        $existingUser = $this->findExistingUser($user);
        $appUser = $existingUser ?? User::create([
            'name' => $this->userService->generateUniqueName($user->getNickname()),
            'email' => $this->getVerifiedEmail($user),
            'password' => Hash::make(Str::password()),
        ]);

        // The provider has verified the email, so the user doesn't have to do it again
        if ($appUser->email !== null && ! $appUser->hasVerifiedEmail()) {
            if ($existingUser instanceof User) {
                $this->resetUntrustedPassword($existingUser);
            }
            $appUser->markEmailAsVerified();
        }

        // A user has a single attributes row, a new provider is added to it
        $appUser->attributes()->updateOrCreate([], [
            $this->providerIdColumn() => $user->getId(),
        ]);

        if (! $existingUser instanceof User) {
            event(new Registered($appUser));
        }

        return $appUser;
    }

    /**
     * Name of the provider shown to the user.
     */
    abstract protected function providerName(): string;

    /**
     * Column of the user_attributes table with the user id in the provider.
     */
    abstract protected function providerIdColumn(): string;

    /**
     * Email that the provider has verified, so it's safe to link the login to an existing user.
     */
    abstract protected function getVerifiedEmail(SocialiteUser $user): ?string;

    /**
     * Nobody has confirmed the email of the account, so its password may belong to someone
     * who registered with the owner's email. The owner gets a link to set a new password.
     */
    private function resetUntrustedPassword(User $user): void
    {
        $user->forceFill([
            'password' => Hash::make(Str::password()),
            'remember_token' => Str::random(60),
        ])->save();

        try {
            $user->notify(new PasswordResetAfterProviderLink(Password::createToken($user), $this->providerName()));
            $status = 'You signed in with :provider. For security, the password of this account has been reset: we have emailed you a link to set a new one.';
        } catch (TransportExceptionInterface $e) {
            report($e);
            $status = 'You signed in with :provider. For security, the password of this account has been reset: use "Forgot your password?" to set a new one.';
        }

        session()->flash('account-status', __($status, ['provider' => $this->providerName()]));
    }

    private function findExistingUser(SocialiteUser $user): ?User
    {
        // Without this check whereEmail(null) matches the first user without email
        $email = $this->getVerifiedEmail($user);

        return $email ? User::whereEmail($email)->first() : null;
    }
}
