<?php

namespace App\Http\Controllers\Api;

use App\Access\Accounts;
use App\Access\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Accounts through the API: admins and users, and the buckets of each user.
 */
class UserApiController extends Controller
{
    public function __construct(private Accounts $accounts) {}

    public function index(): JsonResponse
    {
        $users = User::query()->orderBy('id')->get();

        return response()->json(['data' => $users->map(fn (User $user) => Accounts::present($user))->values()]);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => Accounts::present($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in(Role::all())],
            'password' => [Rule::requiredIf(! $request->boolean('send_link')), 'nullable', 'string', Password::default()],
            'send_link' => ['nullable', 'boolean'],
            'buckets' => ['nullable', 'array'],
            'buckets.*' => ['string', 'max:255'],
        ]);

        if ($unknown = $this->unknownBuckets($input['buckets'] ?? [])) {
            return $unknown;
        }

        $user = $this->accounts->create($input, $request->user());
        $linkSent = $request->boolean('send_link') ? $this->accounts->sendLink($user) : null;

        return response()->json(['data' => Accounts::present($user) + array_filter(['link_sent' => $linkSent], fn ($v) => $v !== null)], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
            'role' => ['sometimes', Rule::in(Role::all())],
            'password' => ['sometimes', 'nullable', 'string', Password::default()],
            'buckets' => ['sometimes', 'nullable', 'array'],
            'buckets.*' => ['string', 'max:255'],
        ]);

        if ($unknown = $this->unknownBuckets($input['buckets'] ?? [])) {
            return $unknown;
        }

        $failed = $this->accounts->update($user, $input, $request->user());

        return $this->answer($user, $failed);
    }

    /**
     * Assign exactly these buckets: `{"buckets": ["media", "site-backups"]}`.
     */
    public function buckets(Request $request, User $user): JsonResponse
    {
        $input = $request->validate([
            'buckets' => ['present', 'array'],
            'buckets.*' => ['string', 'max:255'],
        ]);

        if ($user->isAdmin()) {
            return response()->json(['message' => 'An admin reaches every bucket: buckets are assigned to users.'], 422);
        }
        if ($unknown = $this->unknownBuckets($input['buckets'])) {
            return $unknown;
        }

        return $this->answer($user, $this->accounts->setBuckets($user, $input['buckets']));
    }

    public function resetLink(User $user): JsonResponse
    {
        return $this->accounts->sendLink($user)
            ? response()->json(['message' => "A link to set a new password was sent to {$user->email}."])
            : response()->json(['message' => 'The link could not be sent: check the email settings of the panel.'], 502);
    }

    public function destroy(Request $request, User $user): JsonResponse|Response
    {
        $failed = $this->accounts->delete($user, $request->user(), $request->boolean('delete_keys'));

        return $failed === []
            ? response()->noContent()
            : response()->json(['message' => 'The account is deleted, but these keys could not be.', 'keys' => $failed], 207);
    }

    /**
     * @param  list<string>  $failed
     */
    private function answer(User $user, array $failed): JsonResponse
    {
        $body = ['data' => Accounts::present($user->fresh())];
        if ($failed !== []) {
            $body['warning'] = 'The access of these keys could not be revoked on the buckets taken away.';
            $body['keys'] = $failed;
        }

        return response()->json($body);
    }

    /**
     * @param  array<int, string>  $buckets
     */
    private function unknownBuckets(array $buckets): ?JsonResponse
    {
        $unknown = array_values(array_diff($buckets, $this->accounts->assignableBuckets()));

        return $unknown === [] ? null : response()->json([
            'message' => 'These buckets cannot be assigned (unknown, the default bucket, or a mirror): '.implode(', ', $unknown).'.',
            'errors' => ['buckets' => $unknown],
        ], 422);
    }
}
