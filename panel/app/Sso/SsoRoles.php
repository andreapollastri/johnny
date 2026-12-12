<?php

namespace App\Sso;

use App\Access\Role;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Johnny's two roles for single sign-on: admin and user. A provider can give one by default to the
 * accounts it creates, map the values of a claim to them, and keep them in step at every sign-in.
 * A new account is a user unless the provider says otherwise: a user sees no bucket until an
 * admin assigns one.
 */
final class SsoRoles
{
    public static function supported(): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return Role::all();
    }

    public static function fallback(): string
    {
        return Role::USER;
    }

    public static function existing(?string $role): ?string
    {
        return in_array($role, Role::all(), true) ? $role : null;
    }

    public static function current(User $user): string
    {
        return $user->role;
    }

    public static function assign(User $user, string $role): void
    {
        if (self::existing($role) !== null) {
            $user->forceFill(['role' => $role])->save();
        }
    }

    /**
     * @param  array{name: string, email: string}  $attributes
     */
    public static function create(array $attributes, string $role): User
    {
        $user = new User($attributes);
        $user->role = self::existing($role) ?? self::fallback();
        // Nobody knows this password: the account is used through the provider, or after a reset.
        $user->password = Str::password(40);
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    public static function isLastAdministrator(User $user): bool
    {
        return $user->isAdmin() && User::query()->where('role', Role::ADMIN)->count() <= 1;
    }

    public static function isBlocked(User $user): bool
    {
        return false;
    }
}
