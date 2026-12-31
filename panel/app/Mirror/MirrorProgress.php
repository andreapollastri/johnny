<?php

namespace App\Mirror;

use App\Models\BucketMirror;
use App\Support\Format;

/**
 * Where a run of a mirror is, for its page: the steps, the one it is at, and a sentence. The runner
 * writes `progress` on the row, the page asks for it until the run is over.
 */
class MirrorProgress
{
    /** Asked for: the process that does it is on its way. */
    public const STARTING = 'starting';

    public const PREPARING = 'preparing';

    public const COMPARING = 'comparing';

    public const COPYING = 'copying';

    public const EXPIRING = 'expiring';

    /**
     * The steps of a run, in order. The first run makes the bucket; the others find it there.
     *
     * @return array<string, string>
     */
    public static function steps(BucketMirror $mirror): array
    {
        return [
            self::PREPARING => $mirror->hasCopy() ? "Check {$mirror->mirror_bucket}" : "Create {$mirror->mirror_bucket}",
            self::COMPARING => 'See what is new, changed or deleted',
            self::COPYING => $mirror->hasCopy() ? 'Copy what is new or changed' : 'Copy every file',
            self::EXPIRING => 'Delete the history past its days',
        ];
    }

    /**
     * @return array{active: bool, step: ?string, line: string, percent: ?int}
     */
    public static function of(BucketMirror $mirror): array
    {
        $progress = $mirror->isRunning() ? ($mirror->progress ?? []) : [];
        $step = $progress['step'] ?? null;

        return [
            'active' => $mirror->isRunning() || $mirror->isStarting(),
            'step' => $step,
            'line' => match ($step) {
                self::PREPARING => 'Preparing the bucket…',
                self::COMPARING => 'Reading the two lists of files…',
                self::COPYING => self::copying($progress),
                self::EXPIRING => 'Almost done…',
                default => 'Starting…',
            },
            'percent' => $step === self::COPYING ? self::percent($progress) : null,
        ];
    }

    /**
     * @param  array<string, int|string>  $progress
     */
    private static function copying(array $progress): string
    {
        $total = (int) ($progress['files_total'] ?? 0);
        if ($total === 0) {
            $deleted = (int) ($progress['deleted'] ?? 0);

            return $deleted === 0 ? 'Nothing to copy: the mirror has it all already.'
                : 'Moving '.number_format($deleted).' deleted '.($deleted === 1 ? 'file' : 'files').' into the history…';
        }

        return sprintf('%s of %s, %s of %s',
            number_format(min((int) ($progress['files'] ?? 0), $total)),
            number_format($total).($total === 1 ? ' file' : ' files'),
            Format::bytes(min((int) ($progress['bytes'] ?? 0), (int) ($progress['bytes_total'] ?? 0))),
            Format::bytes((int) ($progress['bytes_total'] ?? 0)),
        );
    }

    /**
     * By files and not by bytes: inside Garage a large file is copied as fast as a small one.
     *
     * @param  array<string, int|string>  $progress
     */
    private static function percent(array $progress): ?int
    {
        $total = (int) ($progress['files_total'] ?? 0);

        return $total === 0 ? null : (int) floor(min((int) ($progress['files'] ?? 0), $total) / $total * 100);
    }
}
