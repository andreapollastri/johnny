<?php

namespace App\Operations;

use App\Models\Operation;
use Closure;
use Illuminate\Support\Carbon;

/**
 * The link between a running operation and its row. Tasks report as often as they like; every couple
 * of seconds the counters are saved, the operation is marked alive, and requests to stop are heard.
 */
final class Progress
{
    /** Seconds between two writes. */
    private const float EVERY = 2.0;

    private float $savedAt;

    private bool $interrupted = false;

    /** @var list<Closure(): void> */
    private array $onSave = [];

    public function __construct(public readonly Operation $operation, private readonly string $lease)
    {
        $this->savedAt = microtime(true);
    }

    /**
     * @throws Cancelled|Interrupted
     */
    public function advance(int $items = 0, int $bytes = 0): void
    {
        $this->operation->items_done += $items;
        $this->operation->bytes_done += $bytes;
        $this->tick();
    }

    /** Start counting: an operation that goes on after a stop may begin from more than zero. */
    public function totals(?int $items, ?int $bytes = null, int $itemsDone = 0, int $bytesDone = 0): void
    {
        $this->operation->forceFill([
            'items_total' => $items, 'bytes_total' => $bytes, 'items_done' => $itemsDone, 'bytes_done' => $bytesDone,
        ]);
        $this->save();
    }

    /**
     * @throws Cancelled|Interrupted
     */
    public function tick(): void
    {
        if ($this->interrupted || microtime(true) - $this->savedAt >= self::EVERY) {
            $this->save();
        }
    }

    /** Remember where the task is, for a worker that takes over later. */
    public function remember(string $key, mixed $value): void
    {
        $this->operation->result = [$key => $value] + ($this->operation->result ?? []);
    }

    public function recall(string $key): mixed
    {
        return $this->operation->result[$key] ?? null;
    }

    /** @param Closure(): void $callback called every time the counters are written */
    public function onSave(Closure $callback): void
    {
        $this->onSave[] = $callback;
    }

    /** The worker was asked to stop: the next report ends the task. */
    public function interrupt(): void
    {
        $this->interrupted = true;
    }

    /**
     * @throws Cancelled|Interrupted
     */
    public function save(): void
    {
        $this->savedAt = microtime(true);
        $this->write(['heartbeat_at' => now()]);
        Workers::beat();

        foreach ($this->onSave as $callback) {
            $callback();
        }

        if (Operation::query()->whereKey($this->operation->id)->value('cancel_requested_at') !== null) {
            throw new Cancelled('The operation was cancelled.');
        }
        if ($this->interrupted) {
            throw new Interrupted;
        }
    }

    /**
     * Write the row, only while this worker holds it.
     *
     * @param  array<string, scalar|Carbon|null>  $values
     *
     * @throws Interrupted
     */
    public function write(array $values): void
    {
        $operation = $this->operation->forceFill($values);
        $held = Operation::query()->whereKey($operation->id)->where('lease', $this->lease);

        // MySQL counts the rows that changed, not those that matched: no change is not a lost lease.
        if ($held->clone()->update($operation->getDirty()) === 0 && $held->doesntExist()) {
            throw new Interrupted(lost: true);
        }

        $operation->syncOriginal();
    }
}
