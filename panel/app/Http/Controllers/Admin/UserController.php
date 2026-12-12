<?php

namespace App\Http\Controllers\Admin;

use App\Access\KeyAccess;
use App\Access\Role;
use App\Actions\Fortify\PasswordValidationRules;
use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\BucketMirror;
use App\Models\User;
use App\Notify\Alert;
use App\Notify\Notifier;
use App\Services\JohnnyCliService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Settings → Users: who can sign in, as an admin or as a user of some buckets.
 */
class UserController extends Controller
{
    use PasswordValidationRules;

    public function __construct(
        private JohnnyCliService $johnny,
        private KeyAccess $keyAccess,
    ) {}

    public function index(Request $request): View
    {
        $users = User::query()->orderByRaw("role = 'admin' desc")->orderBy('name')->get();
        $buckets = DB::table('bucket_user')->get()->groupBy('user_id')->map(fn ($rows) => $rows->pluck('bucket')->sort()->values()->all());
        $keys = DB::table('key_owners')->select('user_id', DB::raw('count(*) as n'))->groupBy('user_id')->pluck('n', 'user_id');

        return view('admin.users.index', [
            'users' => $users,
            'buckets' => $buckets,
            'keys' => $keys,
            'me' => $request->user(),
            'roles' => Role::labels(),
        ]);
    }

    public function create(): View
    {
        return view('admin.users.form', [
            'user' => null,
            'roles' => Role::labels(),
            'allBuckets' => $this->assignableBuckets(),
            'assigned' => [],
            'ownedKeys' => 0,
            'isSelf' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in(Role::all())],
            'password' => [Rule::requiredIf(! $request->boolean('send_link')), 'nullable', ...array_slice($this->passwordRules(), 1)],
            'send_link' => ['nullable', 'boolean'],
            'buckets' => ['nullable', 'array'],
            'buckets.*' => ['string', 'max:255'],
        ]);

        $user = new User([
            'name' => $input['name'],
            'email' => Str::lower(trim($input['email'])),
            'role' => $input['role'],
        ]);
        // With a link by email, nobody knows this password until the person sets their own.
        $user->password = filled($input['password'] ?? null) ? $input['password'] : Str::password(40);
        $user->email_verified_at = now();
        $user->save();

        $buckets = array_values(array_intersect($this->assignableBuckets(), $input['buckets'] ?? []));
        $user->setBuckets($buckets);

        // The account itself is in the audit log as users.created (with its role); the buckets are not.
        if ($buckets !== []) {
            Audit::action('users.buckets-changed', $user, ['added' => $buckets]);
        }
        Notifier::send(new Alert('user.created', "{$user->email} was added as ".($user->isAdmin() ? 'an admin' : 'a user'), 'By '.$request->user()->email.'.', route('users.edit', $user), ['email' => $user->email, 'role' => $user->role]));

        $status = "{$user->email} can sign in now.";
        if ($request->boolean('send_link')) {
            $status = $this->sendLink($user)
                ? "{$user->email} was sent a link to set their password."
                : "{$user->email} was created, but the link could not be sent: check Settings → Email, or set a password here.";
        }

        return redirect()->route('users.edit', $user)->with('status', $status);
    }

    public function edit(Request $request, User $user): View
    {
        return view('admin.users.form', [
            'user' => $user,
            'roles' => Role::labels(),
            'allBuckets' => $this->assignableBuckets(),
            'assigned' => DB::table('bucket_user')->where('user_id', $user->getKey())->pluck('bucket')->all(),
            'ownedKeys' => count($user->ownedKeyIds()),
            'isSelf' => $user->is($request->user()),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $isSelf = $user->is($request->user());

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
            'role' => ['required', Rule::in(Role::all())],
            'password' => ['nullable', ...array_slice($this->passwordRules(), 1)],
            'buckets' => ['nullable', 'array'],
            'buckets.*' => ['string', 'max:255'],
        ]);

        // Your own role stays: an admin never locks the panel out of its last admin.
        if ($isSelf && $input['role'] !== $user->role) {
            return back()->withErrors(['role' => 'You cannot change your own role: ask another admin.'])->withInput();
        }

        $user->fill([
            'name' => $input['name'],
            'email' => Str::lower(trim($input['email'])),
            'role' => $input['role'],
        ]);
        if (filled($input['password'] ?? null)) {
            $user->password = $input['password'];
        }
        $passwordChanged = $user->isDirty('password');
        $user->save();

        if ($passwordChanged) {
            Audit::action('users.password-set', $user);
        }

        // Buckets taken away: the keys this person made lose their access there.
        $before = DB::table('bucket_user')->where('user_id', $user->getKey())->pluck('bucket')->all();
        $after = array_values(array_intersect($this->assignableBuckets(), $input['buckets'] ?? []));
        $removed = array_values(array_diff($before, $after));
        $user->setBuckets($after);

        $failed = [];
        foreach ($removed as $bucket) {
            $failed = [...$failed, ...$this->keyAccess->revokeOnBucket($user, $bucket)];
        }

        $added = array_values(array_diff($after, $before));
        if ($added !== [] || $removed !== []) {
            Audit::action('users.buckets-changed', $user, array_filter(['added' => $added, 'removed' => $removed]));
        }

        $redirect = redirect()->route('users.edit', $user)->with('status', 'Saved.');

        return $failed === []
            ? $redirect
            : $redirect->withErrors(['buckets' => 'The access of these keys could not be revoked on the buckets taken away: '.implode(', ', array_unique($failed)).'. Revoke it from the bucket page.']);
    }

    public function sendResetLink(User $user): RedirectResponse
    {
        return redirect()->route('users.edit', $user)->with('status', $this->sendLink($user)
            ? "A link to set a new password was sent to {$user->email}."
            : 'The link could not be sent: check Settings → Email.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            return back()->withErrors(['user' => 'You cannot delete your own account.']);
        }

        $deleteKeys = $request->boolean('delete_keys');
        $failed = [];

        $owned = $user->ownedKeyIds();

        if ($deleteKeys) {
            foreach ($owned as $keyId) {
                if ($this->johnny->isSystemKey($keyId) || ! $this->johnny->deleteKey($keyId)->successful()) {
                    $failed[] = $keyId;
                } else {
                    $this->keyAccess->forget($keyId);
                }
            }
        }

        $email = $user->email;
        if ($deleteKeys) {
            Audit::action('users.keys-deleted', $user, ['deleted' => count($owned) - count($failed), 'failed' => count($failed)]);
        }
        $user->tokens()->delete();
        $user->delete();

        $redirect = redirect()->route('users.index')->with('status', "{$email} can no longer sign in.".($deleteKeys ? ' Their access keys were deleted.' : ''));

        return $failed === [] ? $redirect : $redirect->withErrors(['user' => 'These keys could not be deleted: '.implode(', ', $failed).'.']);
    }

    /** @return list<string> every bucket but Johnny's own */
    private function assignableBuckets(): array
    {
        // Mirrors are for admins only.
        return array_values(array_diff($this->johnny->listAllBucketNamesFromGarage(), JohnnyCliService::PROTECTED_BUCKETS, array_keys(BucketMirror::mirrorBuckets())));
    }

    private function sendLink(User $user): bool
    {
        try {
            return Password::sendResetLink(['email' => $user->email]) === Password::RESET_LINK_SENT;
        } catch (Throwable) {
            return false;
        }
    }
}
