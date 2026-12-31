<?php

namespace App\Services;

use RuntimeException;

/**
 * Some objects of a request could not be deleted; `deleted` says how many were before the first error.
 */
class ObjectsNotDeleted extends RuntimeException
{
    public function __construct(public readonly int $deleted, \Throwable $previous)
    {
        parent::__construct($previous->getMessage(), 0, $previous);
    }
}
