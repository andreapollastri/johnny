<?php

namespace Tests\Unit;

use App\Support\Retention;
use PHPUnit\Framework\TestCase;

class RetentionTest extends TestCase
{
    public function test_a_time_is_said_with_the_unit_people_would_use(): void
    {
        $this->assertSame([26, 'hours'], Retention::split(26));
        $this->assertSame([7, 'days'], Retention::split(168));
        $this->assertSame([2, 'months'], Retention::split(1440));
        $this->assertSame('1 day', Retention::words(24));
        $this->assertSame('3 months', Retention::words(2160));
    }

    public function test_a_number_and_a_unit_make_hours(): void
    {
        $this->assertSame(26, Retention::hours('26', 'hours'));
        $this->assertSame(336, Retention::hours(2, 'weeks'));
        foreach ([[null, 'hours'], ['', 'days'], [0, 'days'], ['1.5', 'days'], [1, 'years'], [1, null]] as [$number, $unit]) {
            $this->assertNull(Retention::hours($number, $unit));
        }
    }
}
