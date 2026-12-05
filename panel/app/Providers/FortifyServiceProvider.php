<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Auth\RedirectToSecondFactor;
use App\Auth\SecondFactor;
use App\Http\Responses\LogoutResponse;
use App\Models\SsoProvider;
use App\Models\User;
use App\Sso\SsoSession;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::loginView(function (Request $request) {
            $ssoOnly = SsoProvider::isTheOnlyWayIn();

            return view('auth.login', [
                'providers' => SsoProvider::usable(),
                'ssoOnly' => $ssoOnly,
                // Everyone administers Johnny: with single sign-on only the password stays behind ?local=1.
                'passwordSignIn' => ! $ssoOnly || $request->boolean('local'),
            ]);
        });
        Fortify::twoFactorChallengeView(function (Request $request) {
            $methods = ($user = User::query()->find($request->session()->get('login.id'))) === null ? [] : SecondFactor::methods($user);

            return view('auth.two-factor-challenge', ['methods' => $methods]);
        });
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView('auth.reset-password');
        Fortify::confirmPasswordView(fn (Request $request) => view('auth.confirm-password', [
            'provider' => SsoSession::of($request, $request->user()),
            'passkeys' => (bool) $request->user()?->passkeys()->exists(),
        ]));

        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', (string) $request->input('email'))->first();

            return $user !== null && Hash::check((string) $request->input('password'), $user->password) ? $user : null;
        });

        // After the password: an authenticator app, a passkey or security key, or a code by email.
        $this->app->bind(RedirectIfTwoFactorAuthenticatable::class, RedirectToSecondFactor::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', fn (Request $request) => Limit::perMinute(10)->by(
            ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
        ));
    }
}
