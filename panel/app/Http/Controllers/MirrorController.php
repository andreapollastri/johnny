<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Mirror\MirrorProgress;
use App\Mirror\Mirrors;
use App\Models\BucketMirror;
use App\Services\JohnnyCliService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Mirror tab of a bucket, for admins: turn the mirror on with its rules, change them, run it
 * now, unlock a frozen history, turn it off.
 */
class MirrorController extends Controller
{
    public function __construct(
        private Mirrors $mirrors,
        private JohnnyCliService $johnny,
    ) {}

    public function store(Request $request, string $bucket): RedirectResponse
    {
        if (! in_array($bucket, $this->johnny->listAllBucketNamesFromGarage(), true)) {
            abort(404);
        }
        if (BucketMirror::query()->where('bucket', $bucket)->exists()) {
            return $this->back($bucket)->withErrors(['mirror' => 'This bucket is already mirrored.']);
        }

        $mirror = $this->mirrors->enable($bucket, $this->rules($request));
        Audit::action('mirrors.enabled', $mirror, ['rules' => $mirror->rules]);

        return $this->back($bucket)->with('status', "The mirror is on: the first copy into {$mirror->mirror_bucket} is starting.");
    }

    public function update(Request $request, string $bucket): RedirectResponse
    {
        $mirror = $this->mirror($bucket);
        $mirror->forceFill(['rules' => $this->rules($request)])->save();

        return $this->back($bucket)->with('status', 'Mirror rules saved.');
    }

    /** How the run under way is going, for js/mirror.js. */
    public function status(string $bucket): JsonResponse
    {
        return response()->json(MirrorProgress::of($this->mirror($bucket)));
    }

    public function run(string $bucket): RedirectResponse
    {
        $mirror = $this->mirror($bucket);

        if ($mirror->isRunning() || $mirror->isStarting()) {
            return $this->back($bucket)->withErrors(['mirror' => 'The mirror is running already.']);
        }

        $this->mirrors->runNow($mirror);
        Audit::action('mirrors.run', $mirror);

        return $this->back($bucket)->with('status', 'The mirror is running.');
    }

    public function unlock(string $bucket): RedirectResponse
    {
        $mirror = $this->mirror($bucket);
        if ($mirror->isFrozen()) {
            $this->mirrors->unlock($mirror);
        }

        return $this->back($bucket)->with('status', 'Mirror unlocked: its history expires again as the rules say.');
    }

    public function destroy(Request $request, string $bucket): RedirectResponse
    {
        $mirror = $this->mirror($bucket);
        Audit::action('mirrors.disabled', $mirror);
        $status = $this->mirrors->disable($mirror, $request->user()) === null
            ? "{$mirror->mirror_bucket} is deleted."
            : "{$mirror->mirror_bucket} and its history are being deleted, in the background.";

        // The bucket itself may be gone already: then only its mirror was left.
        return ($this->johnny->bucketIsGone($bucket) ? redirect()->route('buckets.index') : $this->back($bucket))->with('status', $status);
    }

    private function mirror(string $bucket): BucketMirror
    {
        return BucketMirror::query()->where('bucket', $bucket)->where('status', '!=', BucketMirror::REMOVING)->firstOrFail();
    }

    /**
     * @return list<array{every: string, at: string, day: int, keep_days: int}>
     */
    private function rules(Request $request): array
    {
        $request->merge(['rules' => Mirrors::filledRows((array) $request->input('rules', []))]);
        $validated = $request->validate(Mirrors::validationRules(), [
            'rules.required' => 'Add at least one rule: how often, and how long its history is kept.',
            'rules.*.keep_days.*' => 'Say how long to keep the history of each rule: from 1 day to 10 years.',
            'rules.*.at.*' => 'A time like 04:00; for every hour, a minute from 0 to 59.',
        ]);

        return Mirrors::normalize($validated['rules']);
    }

    private function back(string $bucket): RedirectResponse
    {
        return redirect()->route('buckets.show', ['bucket' => $bucket, 'tab' => 'mirror']);
    }
}
