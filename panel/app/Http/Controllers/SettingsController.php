<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Auth\EmailCodes;
use App\Models\SsoIdentity;
use App\Models\SsoProvider;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Fortify\Fortify;

class SettingsController extends Controller
{
    /**
     * Two-factor setup: Fortify exposes POST /user/two-factor-authentication (after password confirm).
     * The QR is rendered in the view via User::twoFactorQrCodeSvg() (Fortify’s QR URL returns JSON, not an image).
     */
    /** The sections of the Settings page of your own account. */
    public const SECTIONS = ['account', 'security', 'tokens'];

    /** Fortify and the passkeys report these: their page is Sign-in and security. */
    private const SECURITY_STATUSES = [
        'recovery-codes-generated', 'two-factor-authentication-disabled', 'two-factor-authentication-enabled',
        'two-factor-authentication-confirmed', 'passkey-registered', 'passkey-deleted',
    ];

    public function show(Request $request): View
    {
        $user = $request->user();
        $section = $this->section($request);

        $tokens = $user
            ->tokens()
            ->orderByDesc('created_at')
            ->get();

        $twoFactorManualSecret = null;
        if ($user->two_factor_secret && ! $user->hasEnabledTwoFactorAuthentication()) {
            $twoFactorManualSecret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        }

        $recoveryCodes = null;
        $recoveryCodesExhausted = false;
        if ($user->hasEnabledTwoFactorAuthentication() && $user->two_factor_recovery_codes) {
            $codes = $user->recoveryCodes();
            $recoveryCodesExhausted = count($codes) === 0;
            // Only pass codes to the view right after regeneration (one-time display).
            if ($request->session()->get('status') === Fortify::RECOVERY_CODES_GENERATED) {
                $recoveryCodes = $codes;
            }
        }

        $passkeys = $user->passkeys()->latest()->get();
        $identities = $this->identities($user);
        $emailCodes = [
            'enabled' => $user->usesEmailCodes(),
            'pending' => app(EmailCodes::class)->isPending($request->session(), 'setup'),
        ];

        return view('settings', compact('section', 'tokens', 'twoFactorManualSecret', 'recoveryCodes', 'recoveryCodesExhausted', 'passkeys', 'identities', 'emailCodes') + ['settingsSection' => $section]);
    }

    private function section(Request $request): string
    {
        $section = $request->query('section');
        if (! in_array($section, self::SECTIONS, true)) {
            $section = match (true) {
                $request->session()->has('sanctum_token_plain') => 'tokens',
                in_array($request->session()->get('status'), self::SECURITY_STATUSES, true) => 'security',
                default => 'account',
            };
        }

        return $section === 'tokens' && ! $request->user()->isAdmin() ? 'account' : $section;
    }

    public function storeToken(Request $request): RedirectResponse
    {
        // The API is for admins.
        abort_unless($request->user()->isAdmin(), 403, 'API tokens are for admins.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $plainTextToken = $request->user()->createToken($validated['name'])->plainTextToken;

        return redirect()
            ->route('settings.show', ['section' => 'tokens'])
            ->with('status', 'API token created.')
            ->with('sanctum_token_plain', $plainTextToken);
    }

    public function destroyToken(Request $request, int $tokenId): RedirectResponse
    {
        $deleted = $request->user()->tokens()->where('id', $tokenId)->delete();

        if ($deleted === 0) {
            return redirect()
                ->route('settings.show', ['section' => 'tokens'])
                ->withErrors(['token' => 'Token not found.']);
        }

        return redirect()
            ->route('settings.show', ['section' => 'tokens'])
            ->with('status', 'API token revoked.');
    }

    /**
     * Sends the code that proves the mailbox before codes by email are switched on.
     */
    public function sendEmailCode(Request $request, EmailCodes $codes): RedirectResponse
    {
        if (($problem = $codes->send($request->user(), $request->session(), 'setup')) !== null) {
            return back()->withErrors(['code' => $problem]);
        }

        return back()->with('status', "We sent a code to {$request->user()->email}.");
    }

    public function enableEmailCodes(Request $request, EmailCodes $codes): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);
        $user = $request->user();

        if (! $codes->check($user, $request->session(), 'setup', $data['code'])) {
            throw ValidationException::withMessages(['code' => 'The code is not right.']);
        }

        $user->forceFill(['email_two_factor_at' => now()])->save();
        Audit::access('auth.two-factor-enabled', $user, ['method' => 'email']);

        return back()->with('status', 'Codes by email are on: you will be asked for one after your password.');
    }

    public function disableEmailCodes(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['email_two_factor_at' => null])->save();
        Audit::access('auth.two-factor-disabled', $request->user(), ['method' => 'email']);

        return back()->with('status', 'Codes by email are off.');
    }

    /**
     * Forgets a provider of single sign-on for this account: signing in with it links the account again.
     */
    public function destroyIdentity(Request $request, SsoIdentity $identity): RedirectResponse
    {
        abort_unless((string) $identity->user_id === (string) $request->user()->getKey(), 404);

        $identity->delete();
        Audit::access('auth.sso-unlinked', $request->user(), ['provider' => $identity->provider]);

        return back()->with('status', 'Sign-in removed.');
    }

    /**
     * @return list<array{id: int, provider: string, email: ?string, last_login_at: ?Carbon}>
     */
    private function identities(User $user): array
    {
        $names = SsoProvider::query()->pluck('name', 'slug');
        $environment = SsoProvider::fromEnvironment();

        return $user->ssoIdentities()->orderBy('provider')->get()
            ->map(fn (SsoIdentity $identity): array => [
                'id' => $identity->id,
                'provider' => $environment?->slug === $identity->provider ? $environment->name : ($names[$identity->provider] ?? $identity->provider),
                'email' => $identity->email,
                'last_login_at' => $identity->last_login_at,
            ])
            ->values()
            ->all();
    }
}
