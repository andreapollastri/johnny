<?php

namespace App\Console\Commands;

use App\Audit\Audit;
use Illuminate\Console\Command;
use Laravel\Passkeys\Passkey;

class ForgetPasskeys extends Command
{
    protected $signature = 'johnny:passkeys:forget';

    protected $description = 'Remove every passkey and security key: they only work on the domain the panel had when they were added.';

    /**
     * Run by `johnny domains` once the panel has moved to another domain. A passkey is bound to the
     * domain it was made on (the relying party is the host of APP_URL): on the new one it can no
     * longer sign anybody in, and an account whose only second factor it was would be locked out
     * at the second step. People add theirs again in Settings.
     */
    public function handle(): int
    {
        $removed = Passkey::query()->count();

        if ($removed === 0) {
            $this->info('No passkeys to remove.');

            return self::SUCCESS;
        }

        Passkey::query()->delete();
        Audit::action('passkeys.forgotten', null, ['removed' => $removed, 'reason' => 'panel-domain-changed']);

        $this->info($removed === 1 ? 'One passkey removed: it was tied to the old domain.' : "{$removed} passkeys removed: they were tied to the old domain.");

        return self::SUCCESS;
    }
}
