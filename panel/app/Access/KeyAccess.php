<?php

namespace App\Access;

use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use Illuminate\Support\Facades\DB;

/**
 * Who may see and manage an access key. Admins: every key but Johnny's own. Users: the keys they
 * created, and only on the buckets assigned to them. Garage itself has no owners: who made a key
 * is kept in `key_owners`.
 */
final class KeyAccess
{
    public function __construct(private JohnnyCliService $johnny) {}

    /**
     * The keys this account may see, out of a list Garage gave.
     *
     * @template T of array{id: string}
     *
     * @param  list<T>  $keys
     * @return list<T>
     */
    public function visible(User $user, array $keys): array
    {
        $keys = $this->johnny->userKeys($keys);

        if ($user->isAdmin()) {
            return $keys;
        }

        $owned = array_map(strtolower(...), $user->ownedKeyIds());

        return array_values(array_filter($keys, fn (array $key) => in_array(strtolower($key['id']), $owned, true)));
    }

    public function canManage(User $user, string $keyId): bool
    {
        if ($this->johnny->isSystemKey($keyId)) {
            return false;
        }

        return $user->isAdmin() || $user->ownsKey($keyId);
    }

    /** Remember who made a key: the panel, the bucket page, the API. */
    public function record(User $user, string $keyId, string $name): void
    {
        DB::table('key_owners')->updateOrInsert(
            ['key_id' => $keyId],
            ['user_id' => $user->getKey(), 'name' => $name, 'updated_at' => now(), 'created_at' => now()],
        );

        Notifier::send(new Alert('key.created', "Access key {$name} was created", "By {$user->email}.", route('keys.index'), ['key_id' => $keyId, 'by' => $user->email]));
    }

    public function forget(string $keyId): void
    {
        DB::table('key_owners')->whereRaw('LOWER(key_id) = ?', [strtolower($keyId)])->delete();
    }

    /**
     * A bucket is taken away from a user: the keys they made lose their access there, so that
     * nothing they hold outside the panel still reaches it.
     *
     * @return list<string> the keys whose access could not be revoked
     */
    public function revokeOnBucket(User $user, string $bucket): array
    {
        $failed = [];

        foreach ($user->ownedKeyIds() as $keyId) {
            if (! $this->johnny->bucketDeny($bucket, $keyId, true, true, true)->successful()) {
                $failed[] = $keyId;
            }
        }

        return $failed;
    }

    /**
     * The buckets this account may give a key access to, out of the ones Garage has.
     *
     * @param  list<string>  $all
     * @return list<string>
     */
    public function grantableBuckets(User $user, array $all): array
    {
        $mine = $user->bucketNames();

        return $mine === null ? $all : array_values(array_diff(array_intersect($all, $mine), JohnnyCliService::PROTECTED_BUCKETS));
    }
}
