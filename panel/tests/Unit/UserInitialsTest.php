<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UserInitialsTest extends TestCase
{
    #[TestWith(['Ada Lovelace', 'AL'])]
    #[TestWith(['Anna Maria De Rossi', 'AR'])]
    #[TestWith(['  élodie   d’Arc ', 'ÉA'])]
    #[TestWith(['Admin', 'A'])]
    #[TestWith(['grace.hopper@example.com', 'GH'])]
    #[TestWith(['', 'Z'])]
    #[TestWith(['—', 'Z'])]
    public function test_the_icon_of_an_account_has_the_initials_of_its_name(string $name, string $initials): void
    {
        $this->assertSame($initials, (new User(['name' => $name, 'email' => 'zoe@example.com']))->initials());
    }
}
