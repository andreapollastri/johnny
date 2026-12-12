<?php

namespace App\Decrypt;

use RuntimeException;

class WrongPassword extends RuntimeException
{
    public function __construct(string $message = 'Wrong password (or another key derivation or cipher).')
    {
        parent::__construct($message);
    }
}
