<?php

namespace App\Access;

/**
 * An admin does everything, users included. A user works in the buckets assigned to them: their
 * files, settings other than quotas, and access keys they create on those buckets.
 */
final class Role
{
    public const string ADMIN = 'admin';

    public const string USER = 'user';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [self::ADMIN => 'Admin', self::USER => 'User'];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return [self::ADMIN, self::USER];
    }
}
