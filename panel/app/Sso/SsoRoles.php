<?php

namespace App\Sso;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Johnny has no roles: everyone who can sign in administers the whole panel. Single sign-on finds
 * or creates accounts, and the rules that turn claims into roles do not apply.
 */
final class SsoRoles
{
    public static function supported(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [];
    }

    public static function fallback(): string
    {
        return 'administrator';
    }

    public static function existing(?string $role): ?string
    {
        return null;
    }

    public static function current(User $user): string
    {
        return 'administrator';
    }

    public static function assign(User $user, string $role): void
    {
        //
    }

    /**
     * @param  array{name: string, email: string}  $attributes
     */
    public static function create(array $attributes, string $role): User
    {
        $user = new User($attributes);
        // Nobody knows this password: the account is used through the provider, or after a reset.
        $user->password = Str::password(40);
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public static function isLastAdministrator(User $user): bool
    {
        return true;
    }

    public static function isBlocked(User $user): bool
    {
        return false;
    }
}
