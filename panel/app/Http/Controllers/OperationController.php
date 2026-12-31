<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Models\Operation;
use App\Models\User;
use App\Operations\Failure;
use App\Operations\Operations;
use App\Operations\Workers;
use App\Operations\ZipNames;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The long work on buckets: what runs, what is waiting, how the rest ended. Admins see everything;
 * a user, what they started on the buckets assigned to them.
 */
class OperationController extends Controller
{
    public function __construct(private Operations $operations) {}

    public function index(Request $request): View
    {
        return view('operations', [
            'operations' => Operation::query()->visibleTo($request->user())->with('user')->latest('id')->paginate(25),
            'unfinishedMirrors' => $this->operations->unfinishedMirrors()->pluck('id'),
            'workersAlive' => Workers::alive(),
            'isAdmin' => $request->user()->isAdmin(),
        ]);
    }

    /**
     * What the pages poll: the operations of this person to show on every page, how many run, and
     * the ones asked for by id (the rows of the list).
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids', '')), ctype_digit(...)), 0, 100);

        return response()->json([
            'operations' => self::recent($user)->map->toStatus()->values(),
            'listed' => $ids === [] ? [] : Operation::query()->visibleTo($user)->whereKey($ids)->latest('id')->get()->map->toStatus()->values(),
            'active' => Nav::activeOperations($user),
        ]);
    }

    /**
     * The operations of this person that run, or have ended and were not closed yet.
     *
     * @return Collection<int, Operation>
     */
    public static function recent(User $user): Collection
    {
        try {
            return Operation::query()->visibleTo($user)->where('user_id', $user->getKey())
                ->whereNull('dismissed_at')
                ->where(fn ($query) => $query->active()->orWhere('finished_at', '>=', now()->subDay()))
                ->latest('id')->limit(5)->get();
        } catch (QueryException) {
            return new Collection; // before the migrations: every page asks
        }
    }

    public function cancel(Request $request, Operation $operation): JsonResponse|RedirectResponse
    {
        $this->authorizeFor($request, $operation);

        if ($operation->isActive()) {
            $this->operations->cancel($operation);
            Audit::action('operations.cancel', null, ['bucket' => $operation->bucket, 'operation' => $operation->id]);
        }

        return $this->answer($request, $operation, 'The operation is being stopped.');
    }

    public function retry(Request $request, Operation $operation): JsonResponse|RedirectResponse
    {
        $this->authorizeFor($request, $operation);
        abort_if($operation->isForAdmins() && ! $request->user()->isAdmin(), 403);

        try {
            $started = $this->operations->retry($operation);
        } catch (Failure $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors(['error' => $e->getMessage()]);
        }
        if ($started) {
            Audit::action('operations.retry', null, ['bucket' => $operation->bucket, 'operation' => $operation->id]);
        }

        return $this->answer($request, $operation, 'The operation was started again.');
    }

    /** Close it in the panel at the bottom of the pages; it stays in the list. */
    public function dismiss(Request $request, Operation $operation): JsonResponse|RedirectResponse
    {
        $this->authorizeFor($request, $operation);
        if (! $operation->isActive()) {
            $operation->forceFill(['dismissed_at' => now()])->save();
        }

        return $this->answer($request, $operation, '');
    }

    public function download(Request $request, Operation $operation): BinaryFileResponse
    {
        $this->authorizeFor($request, $operation);
        abort_unless($operation->isDownloadable(), 404, 'This ZIP is not on the server any more. Prepare it again.');

        // From the disk, in pieces when the browser asks for them: a broken download goes on.
        return response()->download($operation->zipPath(), ZipNames::file($operation->bucket, (string) ($operation->payload['prefix'] ?? '')), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Take an ended operation off the list, with the ZIP it made. */
    public function destroy(Request $request, Operation $operation): RedirectResponse
    {
        $this->authorizeFor($request, $operation);

        if ($operation->isActive()) {
            return back()->withErrors(['error' => 'Stop the operation before removing it from the list.']);
        }
        if ($this->operations->unfinishedMirrors()->whereKey($operation->id)->exists()) {
            return back()->withErrors(['error' => 'This mirror is not deleted yet: try again, and it leaves the list when it is.']);
        }
        $operation->delete();

        return redirect()->route('operations.index')->with('status', 'Removed from the list.');
    }

    /** Not found rather than forbidden, like the buckets of other people. */
    private function authorizeFor(Request $request, Operation $operation): void
    {
        abort_unless($operation->isVisibleTo($request->user()), 404);
    }

    private function answer(Request $request, Operation $operation, string $status): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['operation' => $operation->refresh()->toStatus()])
            : back()->with('status', $status ?: null);
    }
}
