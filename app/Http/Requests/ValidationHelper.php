<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rule;

class ValidationHelper
{
    public static function getWishValidationRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'url' => ['nullable', 'url:http,https'],
            'image_url' => ['nullable', 'url:http,https'],
            'amount' => ['nullable', 'numeric'],
            'currency' => ['nullable', 'string', 'alpha:ascii', 'min:3', 'max:4'],
        ];
    }

    /**
     * Rules for an email the user sets: registration and profile.
     */
    public static function getEmailRules(): array
    {
        return [
            'string',
            config('auth.email_dns_check') ? 'email:rfc,dns' : 'email:rfc',
            'max:255',
        ];
    }

    /**
     * The name is a segment of public wishlist URLs, so it has to be unique and URL-safe.
     */
    public static function getUserNameRules(?int $ignoreUserId = null): array
    {
        return [
            'string',
            'max:255',
            'not_regex:#/#',
            Rule::notIn(User::RESERVED_NAMES),
            Rule::unique(User::class, 'name')->ignore($ignoreUserId),
        ];
    }
}
