<?php

namespace App\Support;

use App\Models\Operation;
use App\Models\Transfer;
use App\Models\User;

/**
 * Small facts the navigation shows on every page.
 */
class Nav
{
    /**
     * Transfers waiting or running; 0 when the count cannot be read (it must never break a page).
     */
    public static function activeTransfers(): int
    {
        try {
            return Transfer::query()->active()->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Operations waiting or running that this person sees; 0 when the count cannot be read.
     */
    public static function activeOperations(User $user): int
    {
        try {
            return Operation::query()->visibleTo($user)->active()->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
