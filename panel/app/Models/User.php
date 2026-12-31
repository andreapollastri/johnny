<?php

namespace App\Models;

use App\Access\Role;
use App\Audit\Audit;
use App\Audit\Audited;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An admin administers everything; a user works in the buckets assigned to them (`bucket_user`)
 * and manages the access keys they created there (`key_owners`). The second factor is an
 * authenticator app, a passkey or security key, or a code by email.
 *
 * @property string $role
 */
#[Fillable(['name', 'email', 'password', 'role'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements PasskeyUser
{
    use Audited;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'email_two_factor_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // What the account did stays in the audit log; who it was does not (GDPR, art. 17).
        static::deleted(fn (User $user) => Audit::forget($user));
    }

    /** One or two letters for the icon of the account: of the first word of the name and of the last. */
    public function initials(): string
    {
        // A name that is an email address counts up to the @.
        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::before((string) $this->name, '@'), -1, PREG_SPLIT_NO_EMPTY) ?: [(string) $this->email];
        $ends = count($words) > 1 ? [$words[0], end($words)] : [$words[0]];

        return Str::upper(implode('', array_map(fn (string $word): string => Str::substr($word, 0, 1), $ends)));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::ADMIN;
    }

    /**
     * The buckets this account may use, by name; every bucket for an admin is `null`.
     *
     * @return list<string>|null
     */
    public function bucketNames(): ?array
    {
        if ($this->isAdmin()) {
            return null;
        }

        return $this->bucketCache ??= DB::table('bucket_user')->where('user_id', $this->getKey())->orderBy('bucket')->pluck('bucket')->all();
    }

    /** @var list<string>|null */
    private ?array $bucketCache = null;

    public function canUseBucket(string $bucket): bool
    {
        $names = $this->bucketNames();

        // A mirror bucket is for admins, even if it was once assigned.
        return $names === null || (in_array($bucket, $names, true) && ! BucketMirror::isMirrorBucket($bucket));
    }

    /**
     * Assign exactly these buckets.
     *
     * @param  list<string>  $buckets
     */
    public function setBuckets(array $buckets): void
    {
        $buckets = array_values(array_unique($buckets));
        DB::table('bucket_user')->where('user_id', $this->getKey())->whereNotIn('bucket', $buckets)->delete();
        foreach ($buckets as $bucket) {
            DB::table('bucket_user')->insertOrIgnore(['user_id' => $this->getKey(), 'bucket' => $bucket, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->bucketCache = null;
    }

    /**
     * The ids of the access keys this account created.
     *
     * @return list<string>
     */
    public function ownedKeyIds(): array
    {
        return DB::table('key_owners')->where('user_id', $this->getKey())->pluck('key_id')->all();
    }

    public function ownsKey(string $keyId): bool
    {
        return DB::table('key_owners')->where('user_id', $this->getKey())->whereRaw('LOWER(key_id) = ?', [strtolower($keyId)])->exists();
    }

    /**
     * Codes by email as the second factor.
     */
    public function usesEmailCodes(): bool
    {
        return $this->email_two_factor_at !== null;
    }

    /**
     * The people a provider of single sign-on knows as this account.
     *
     * @return HasMany<SsoIdentity, $this>
     */
    public function ssoIdentities(): HasMany
    {
        return $this->hasMany(SsoIdentity::class);
    }

    /**
     * @return list<string>
     */
    public function auditExcept(): array
    {
        return ['two_factor_confirmed_at', 'email_two_factor_at'];
    }
}
