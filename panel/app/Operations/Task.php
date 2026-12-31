<?php

namespace App\Operations;

use App\Models\Operation;

interface Task
{
    /**
     * Do the work, from the beginning or from where an earlier worker left it. Returns what to say
     * at the end.
     *
     * @throws Cancelled|Interrupted|Failure
     */
    public function run(Operation $operation, Progress $progress): string;
}
