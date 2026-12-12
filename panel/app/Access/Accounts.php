<?php

namespace App\Access;

use App\Audit\Audit;
use App\Models\BucketMirror;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Creating, changing and removing accounts, the same way from Settings → Users and from the API.
 */
class Accounts
{
    public function __construct(
        private JohnnyCliService $johnny,
        private KeyAccess $keyAccess,
    ) {}

    /** @return list<string> every bucket that can be assigned: not Johnny's own, not a mirror */
    public function assignableBuckets(): array
    {
        return array_values(array_diff($this->johnny->listAllBucketNamesFromGarage(), JohnnyCliService::PROTECTED_BUCKETS, array_keys(BucketMirror::mirrorBuckets())));
    }

    /**
     * @param  array{name: string, email: string, role: string, password?: ?string, buckets?: ?array<int, string>}  $input
     */
    public function create(array $input, User $actor): User
    {
        $user = new User([
            'name' => $input['name'],
            'email' => Str::lower(trim($input['email'])),
            'role' => $input['role'],
        ]);
        // With a link by email, nobody knows this password until the person sets their own.
        $user->password = filled($input['password'] ?? null) ? $input['password'] : Str::password(40);
        $user->email_verified_at = now();
        $user->save();

        $buckets = array_values(array_intersect($this->assignableBuckets(), $input['buckets'] ?? []));
        $user->setBuckets($buckets);

        // The account itself is in the audit log as users.created (with its role); the buckets are not.
        if ($buckets !== []) {
            Audit::action('users.buckets-changed', $user, ['added' => $buckets]);
        }
        Notifier::send(new Alert('user.created', "{$user->email} was added as ".($user->isAdmin() ? 'an admin' : 'a user'), 'By '.$actor->email.'.', route('users.edit', $user, false), ['email' => $user->email, 'role' => $user->role]));

        return $user;
    }

    /**
     * Change an account. Fields left out stay as they are. Returns the keys whose access could not
     * be revoked on the buckets taken away.
     *
     * @param  array{name?: string, email?: string, role?: string, password?: ?string, buckets?: ?array<int, string>}  $input
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input, User $actor): array
    {
        // Your own role stays: an admin never locks the panel out of its last admin.
        if (isset($input['role']) && $user->is($actor) && $input['role'] !== $user->role) {
            throw ValidationException::withMessages(['role' => 'You cannot change your own role: ask another admin.']);
        }

        $user->fill(array_filter([
            'name' => $input['name'] ?? null,
            'email' => isset($input['email']) ? Str::lower(trim($input['email'])) : null,
            'role' => $input['role'] ?? null,
        ], fn ($value) => $value !== null));
        if (filled($input['password'] ?? null)) {
            $user->password = $input['password'];
        }
        $passwordChanged = $user->isDirty('password');
        $demoted = $user->isDirty('role') && ! $user->isAdmin();
        $user->save();

        // The API is for admins: the tokens of an admin who becomes a user stop.
        if ($demoted) {
            $user->tokens()->delete();
        }

        if ($passwordChanged) {
            Audit::action('users.password-set', $user);
        }

        if (! array_key_exists('buckets', $input)) {
            return [];
        }

        return $this->setBuckets($user, $input['buckets'] ?? []);
    }

    /**
     * Assign exactly these buckets. Buckets taken away: the keys this person made lose access there.
     *
     * @param  array<int, string>  $buckets
     * @return list<string> keys that could not be revoked
     */
    public function setBuckets(User $user, array $buckets): array
    {
        $before = DB::table('bucket_user')->where('user_id', $user->getKey())->pluck('bucket')->all();
        $after = array_values(array_intersect($this->assignableBuckets(), $buckets));
        $removed = array_values(array_diff($before, $after));
        $user->setBuckets($after);

        $failed = [];
        foreach ($removed as $bucket) {
            $failed = [...$failed, ...$this->keyAccess->revokeOnBucket($user, $bucket)];
        }

        $added = array_values(array_diff($after, $before));
        if ($added !== [] || $removed !== []) {
            Audit::action('users.buckets-changed', $user, array_filter(['added' => $added, 'removed' => $removed]));
        }

        return array_values(array_unique($failed));
    }

    /**
     * Remove an account and its API tokens, and its keys if asked. Returns the keys that could not
     * be deleted.
     *
     * @return list<string>
     *
     * @throws ValidationException
     */
    public function delete(User $user, User $actor, bool $deleteKeys): array
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['user' => 'You cannot delete your own account.']);
        }

        $failed = [];
        $owned = $user->ownedKeyIds();

        if ($deleteKeys) {
            foreach ($owned as $keyId) {
                if ($this->johnny->isSystemKey($keyId) || ! $this->johnny->deleteKey($keyId)->successful()) {
                    $failed[] = $keyId;
                } else {
                    $this->keyAccess->forget($keyId);
                }
            }
            Audit::action('users.keys-deleted', $user, ['deleted' => count($owned) - count($failed), 'failed' => count($failed)]);
        }

        $user->tokens()->delete();
        $user->delete();

        return $failed;
    }

    public function sendLink(User $user): bool
    {
        try {
            return Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'buckets' => $user->isAdmin() ? null : DB::table('bucket_user')->where('user_id', $user->getKey())->orderBy('bucket')->pluck('bucket')->all(),
            'keys' => count($user->ownedKeyIds()),
            'created_at' => $user->created_at?->toIso8601String(),
        ];
    }
}
