<?php

namespace App\Http\Controllers\Admin;

use App\Access\Accounts;
use App\Access\Role;
use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Settings → Users: who can sign in, as an admin or as a user of some buckets.
 */
class UserController extends Controller
{
    use PasswordValidationRules;

    public function __construct(private Accounts $accounts) {}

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

        $user = $this->accounts->create($input, $request->user());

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

        try {
            $failed = $this->accounts->update($user, $input + ['buckets' => $input['buckets'] ?? []], $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $redirect = redirect()->route('users.edit', $user)->with('status', 'Saved.');

        return $failed === []
            ? $redirect
            : $redirect->withErrors(['buckets' => 'The access of these keys could not be revoked on the buckets taken away: '.implode(', ', $failed).'. Revoke it from the bucket page.']);
    }

    public function sendResetLink(User $user): RedirectResponse
    {
        return redirect()->route('users.edit', $user)->with('status', $this->sendLink($user)
            ? "A link to set a new password was sent to {$user->email}."
            : 'The link could not be sent: check Settings → Email.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $deleteKeys = $request->boolean('delete_keys');
        $email = $user->email;

        try {
            $failed = $this->accounts->delete($user, $request->user(), $deleteKeys);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $redirect = redirect()->route('users.index')->with('status', "{$email} can no longer sign in.".($deleteKeys ? ' Their access keys were deleted.' : ''));

        return $failed === [] ? $redirect : $redirect->withErrors(['user' => 'These keys could not be deleted: '.implode(', ', $failed).'.']);
    }

    /** @return list<string> */
    private function assignableBuckets(): array
    {
        return $this->accounts->assignableBuckets();
    }

    private function sendLink(User $user): bool
    {
        return $this->accounts->sendLink($user);
    }
}
