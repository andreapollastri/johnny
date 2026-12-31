<?php

namespace App\Console\Commands;

use App\Models\PublicBucket;
use App\Public\PublicBuckets;
use Illuminate\Console\Command;

/**
 * Write the web servers' side of the public buckets again: an update of Johnny can change it.
 */
class ApplyPublicBuckets extends Command
{
    protected $signature = 'johnny:public:apply';

    protected $description = 'Write the web server configuration of the public buckets again (run by every update)';

    public function handle(PublicBuckets $publics): int
    {
        $count = PublicBucket::query()->count();
        if ($count === 0) {
            return self::SUCCESS;
        }

        $answer = $publics->apply();
        if (! ($answer['ok'] ?? false)) {
            $this->error('Public buckets: '.($answer['error'] ?? 'the server could not be set up.'));

            return self::FAILURE;
        }
        $this->info("Public buckets: {$count} up to date.");

        return self::SUCCESS;
    }
}
