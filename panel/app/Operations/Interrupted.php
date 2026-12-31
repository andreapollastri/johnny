<?php

namespace App\Operations;

use RuntimeException;

/**
 * The worker has to stop (an update, a restart): the operation goes back to the queue. When `lost`,
 * another worker already took it over, and this one must not touch it any more.
 */
class Interrupted extends RuntimeException
{
    public function __construct(public readonly bool $lost = false)
    {
        parent::__construct('The operation was interrupted.');
    }
}
