<?php

namespace App\Services\Transfers;

use App\Http\Controllers\DashboardController;
use App\Models\BucketMirror;
use App\Models\Transfer;
use App\Services\JohnnyCliService;
use App\Support\Format;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

/**
 * Runs one transfer to its end: starts rclone, follows its output, keeps the row up to date
 * (progress, log, a heartbeat) and stops rclone when the panel asks for a cancellation.
 * Run by `php artisan johnny:transfer <id>`, one process per transfer.
 */
class TransferRunner
{
    /** Pause between two reads of rclone's output, in microseconds. */
    public int $tick = 500000;

    /** Seconds between two writes of the progress (and checks for a cancellation). */
    public float $saveEvery = 2.0;

    public function __construct(private TransferLauncher $launcher, private JohnnyCliService $johnny) {}

    public function run(Transfer $transfer): void
    {
        if (! $this->claim($transfer)) {
            return;
        }

        try {
            $this->transfer($transfer);
        } catch (\Throwable $e) {
            $this->finish($transfer, Transfer::FAILED, $e->getMessage());
        } finally {
            Cache::forget(DashboardController::CACHE_KEY);
            $this->launcher->drain();
        }
    }

    /**
     * Only one process may run a transfer: the claim is a single UPDATE on the pending row.
     */
    private function claim(Transfer $transfer): bool
    {
        $claimed = Transfer::query()
            ->whereKey($transfer->getKey())
            ->where('status', Transfer::PENDING)
            ->update([
                'status' => Transfer::RUNNING,
                'pid' => getmypid() ?: null,
                'started_at' => now(),
                'heartbeat_at' => now(),
                'message' => null,
            ]);

        $transfer->refresh();

        return $claimed === 1;
    }

    private function transfer(Transfer $transfer): void
    {
        $connection = $transfer->remoteConnection;
        if ($connection === null) {
            $this->finish($transfer, Transfer::FAILED, 'The connection this transfer used was deleted.');

            return;
        }

        $all = $transfer->local_bucket === '*';
        if ($all && $transfer->isImport()) {
            throw new \RuntimeException('Only exports can use * for all buckets.');
        }

        // Resolve at execution time so scheduled runs include newly created buckets.
        $buckets = $all ? $this->johnny->listAllBucketNamesFromGarage() : [$transfer->local_bucket];
        $progress = new RcloneProgress;
        $failures = [];
        $started = 0;
        foreach ($buckets as $bucket) {
            // Recheck even for old schedules, retries and jobs that waited in the queue.
            if (BucketMirror::query()->where('mirror_bucket', $bucket)->exists()) {
                if ($all) {
                    continue;
                }
                throw new \RuntimeException('Mirror buckets cannot be transferred.');
            }
            if ($this->requestedSignal($transfer) !== null) {
                $this->finish($transfer, Transfer::CANCELLED, 'Cancelled. '.$this->summary($transfer, $progress));

                return;
            }

            // Scope sync deletions to this bucket's folder, never the destination root.
            $command = RcloneCommand::forTransfer($transfer, $connection, $all ? $bucket : null);
            if ($all) {
                $progress->startBucket($bucket);
            }
            $started++;
            $error = $this->runCommand($transfer, $command, $progress);
            if ($transfer->status === Transfer::CANCELLED) {
                return;
            }
            if ($error !== null) {
                $failures[] = $all ? "{$bucket}: {$error}" : $error;
            }
        }

        if ($started === 0) {
            $this->finish($transfer, Transfer::FAILED, 'No eligible buckets found. Check the bucket list. Mirror buckets are always excluded.');
        } elseif ($failures) {
            $this->finish($transfer, Transfer::FAILED, implode(' | ', $failures));
        } else {
            $this->finish($transfer, Transfer::COMPLETED, $this->summary($transfer, $progress));
        }
    }

    /** @param  array{argv: list<string>, env: array<string, string>}  $command */
    private function runCommand(Transfer $transfer, array $command, RcloneProgress $progress): ?string
    {
        // Nothing of the environment's own AWS settings reaches rclone: a CA bundle or a profile
        // there would change how it talks to either end.
        $env = $command['env'] + ['AWS_CA_BUNDLE' => false, 'AWS_PROFILE' => false, 'AWS_ACCESS_KEY_ID' => false, 'AWS_SECRET_ACCESS_KEY' => false, 'AWS_SESSION_TOKEN' => false];
        $process = Process::forever()->env($env)->start($command['argv']);

        $sentSignal = null;
        $savedAt = 0.0;

        while ($process->running()) {
            $this->read($process, $progress);

            if (microtime(true) - $savedAt >= $this->saveEvery) {
                $this->save($transfer, $progress);
                $savedAt = microtime(true);

                // Keep polling after SIGTERM so a stuck transfer can be escalated to SIGKILL.
                $signal = $this->requestedSignal($transfer);
                if ($signal !== null && $signal !== $sentSignal) {
                    $process->signal($signal);
                    $sentSignal = $signal;
                }
            }

            if ($this->tick > 0) {
                usleep($this->tick);
            }
        }

        $result = $process->wait();
        $this->read($process, $progress);
        $progress->finish();
        $this->save($transfer, $progress);

        if ($sentSignal !== null) {
            $message = $sentSignal === 9 ? 'Force stopped.' : 'Cancelled.';
            if ($progress->transfers > 0) {
                $message .= ' '.$this->summary($transfer, $progress);
            }
            $this->finish($transfer, Transfer::CANCELLED, $message);
        }

        return $result->successful() ? null : $this->failure($result->exitCode(), $progress);
    }

    private function failure(?int $exitCode, RcloneProgress $progress): string
    {
        if ($exitCode === 127) {
            return 'rclone was not found on this server. Install it with `sudo bash scripts/install-rclone.sh`, or set JOHNNY_RCLONE_BINARY in panel/.env.';
        }

        $log = $progress->log();

        return $progress->lastError ?? ($log !== [] ? (string) end($log) : "rclone stopped with exit code {$exitCode}.");
    }

    /**
     * Everything rclone wrote since the last read (it logs to stderr).
     */
    private function read(InvokedProcess $process, RcloneProgress $progress): void
    {
        for ($i = 0; $i < 10000; $i++) {
            $error = $process->latestErrorOutput();
            $output = $process->latestOutput();

            if ($error === '' && $output === '') {
                return;
            }

            $progress->feed($error);
            $progress->feed($output);
        }
    }

    private function save(Transfer $transfer, RcloneProgress $progress): void
    {
        $transfer->forceFill([
            'bytes_done' => $progress->bytes,
            'bytes_total' => max($progress->totalBytes, $progress->bytes),
            'files_done' => $progress->transfers,
            'files_total' => max($progress->totalTransfers, $progress->transfers),
            'checks_done' => $progress->checks,
            'errors' => $progress->errors,
            'speed' => $progress->speed,
            'eta' => $progress->eta,
            'log' => $progress->log(),
            'heartbeat_at' => now(),
        ])->save();
    }

    private function requestedSignal(Transfer $transfer): ?int
    {
        $request = Transfer::query()->whereKey($transfer->getKey())
            ->whereNotNull('cancel_requested_at')->first(['force_stop_requested_at']);

        return $request === null ? null : ($request->force_stop_requested_at ? 9 : 15);
    }

    private function finish(Transfer $transfer, string $status, string $message): void
    {
        $transfer->forceFill([
            'status' => $status,
            'message' => mb_strimwidth($message, 0, 1000, '…'),
            'eta' => null,
            'speed' => 0,
            'pid' => null,
            'finished_at' => now(),
        ])->save();
    }

    /**
     * "Copied 1,300 files (3.50 GB)." — or what a dry run found.
     */
    private function summary(Transfer $transfer, RcloneProgress $progress): string
    {
        if ($transfer->dry_run) {
            return 'Dry run: nothing was changed. The log lists what a real run would do.';
        }

        $files = number_format($progress->transfers).' '.($progress->transfers === 1 ? 'file' : 'files');
        $summary = $progress->transfers === 0
            ? 'Nothing to copy: the destination already has every file.'
            : "Copied {$files} (".Format::bytes($progress->bytes).').';

        if ($progress->deletes > 0) {
            $summary .= ' Deleted '.number_format($progress->deletes).' at the destination.';
        }

        return $summary;
    }
}
