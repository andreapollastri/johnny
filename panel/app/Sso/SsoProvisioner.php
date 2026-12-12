<?php

namespace App\Sso;

use App\Audit\Audit;
use App\Models\SsoIdentity;
use App\Models\SsoProvider;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Decides which account a verified sign-in belongs to.
 *
 * The provider's `sub` is the key. The email is used once, to find the account the first time, and
 * only when the provider vouches for it. Roles come from `SsoRoles`, the one class that knows how
 * this application describes what a person may do.
 */
final class SsoProvisioner
{
    /**
     * @param  array<string, mixed>  $claims  verified ID token claims, completed with UserInfo
     */
    public function resolve(SsoProvider $provider, array $claims): User
    {
        $subject = (string) $claims['sub'];
        $email = $this->email($provider, $claims);

        if ($email !== null && ! $provider->allowsEmail($email)) {
            throw SsoException::because('domain-not-allowed', __('This email address is not allowed to sign in here.'));
        }

        return DB::transaction(function () use ($provider, $claims, $subject, $email): User {
            $identity = SsoIdentity::query()->where('provider', $provider->slug)->where('subject', $subject)->first();
            $user = $identity?->user ?? $this->linkOrCreate($provider, $claims, $email);

            if (SsoRoles::isBlocked($user)) {
                throw SsoException::because('suspended', __('This account is suspended.'));
            }

            SsoIdentity::query()->updateOrCreate(
                ['provider' => $provider->slug, 'subject' => $subject],
                ['user_id' => $user->getKey(), 'email' => $email, 'last_login_at' => now()],
            );

            if ($provider->sync_roles && SsoRoles::supported()) {
                $this->followProviderRole($provider, $claims, $user);
            }

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function linkOrCreate(SsoProvider $provider, array $claims, ?string $email): User
    {
        if ($email === null) {
            throw SsoException::because('no-verified-email', __('The provider did not confirm your email address, so your account cannot be found.'));
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user !== null) {
            Audit::access('auth.sso-linked', $user, ['provider' => $provider->slug]);

            return $user;
        }

        if (! $provider->create_users) {
            throw SsoException::because('no-account', __('There is no account for this email address. Ask an administrator to create one.'));
        }

        $role = $this->mappedRole($provider, $claims) ?? SsoRoles::existing($provider->default_role) ?? SsoRoles::fallback();

        $user = SsoRoles::create([
            'name' => $this->name($claims, $email),
            'email' => $email,
        ], $role);

        Audit::action('users.created-by-sso', $user, ['provider' => $provider->slug, 'role' => $role], $user);
        Notifier::send(new Alert('user.created', "{$user->email} joined through {$provider->name} as ".($user->isAdmin() ? 'an admin' : 'a user'), $user->isAdmin() ? '' : 'Assign buckets in Settings → Users.', route('users.edit', $user), ['email' => $user->email, 'role' => $user->role, 'provider' => $provider->slug]));

        return $user;
    }

    /**
     * The address the provider vouches for, lower-cased, or null.
     *
     * @param  array<string, mixed>  $claims
     */
    private function email(SsoProvider $provider, array $claims): ?string
    {
        $email = $claims[$provider->email_claim ?: 'email'] ?? null;

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $verified = filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return $verified || $provider->trust_email ? Str::lower($email) : null;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function name(array $claims, string $email): string
    {
        foreach (['name', 'preferred_username', 'nickname'] as $claim) {
            if (is_string($claims[$claim] ?? null) && trim($claims[$claim]) !== '') {
                return Str::limit(trim($claims[$claim]), 250, '');
            }
        }

        return Str::headline(Str::before($email, '@'));
    }

    /**
     * The first rule of the provider's map that matches a value of the role claim.
     *
     * @param  array<string, mixed>  $claims
     */
    private function mappedRole(SsoProvider $provider, array $claims): ?string
    {
        if (! SsoRoles::supported() || blank($provider->role_claim) || blank($provider->role_map)) {
            return null;
        }

        $values = array_map(strval(...), array_filter((array) (array_key_exists($provider->role_claim, $claims) ? $claims[$provider->role_claim] : data_get($claims, $provider->role_claim, [])), is_scalar(...)));

        foreach ($provider->role_map as $rule) {
            if (in_array((string) ($rule['value'] ?? ''), $values, true)) {
                return SsoRoles::existing($rule['role'] ?? null);
            }
        }

        return null;
    }

    /**
     * Keeps the role in step with the provider at every sign-in, when the provider is set up to do so.
     * The last administrator is never demoted this way.
     *
     * @param  array<string, mixed>  $claims
     */
    private function followProviderRole(SsoProvider $provider, array $claims, User $user): void
    {
        $role = $this->mappedRole($provider, $claims);
        $current = SsoRoles::current($user);

        if ($role === null || $role === $current || SsoRoles::isLastAdministrator($user)) {
            return;
        }

        SsoRoles::assign($user, $role);

        Audit::action('users.role-changed', $user, ['from' => $current, 'to' => $role, 'provider' => $provider->slug], $user);
    }
}
