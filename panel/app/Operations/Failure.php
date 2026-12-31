<?php

namespace App\Operations;

use RuntimeException;

/** An error that trying again would not solve: said to people as it is written. */
class Failure extends RuntimeException
{
    /** @param array<string, mixed> $result kept on the operation */
    public function __construct(string $message, public readonly array $result = [])
    {
        parent::__construct($message);
    }
}
