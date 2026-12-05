<?php

namespace App\Http\Responses;

use App\Sso\SsoSession;
use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * After signing out here, people who came through a provider set up for it are signed out there too.
 */
class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): Response
    {
        $providerUrl = $request->attributes->get(SsoSession::END_SESSION_URL);

        if (is_string($providerUrl) && $providerUrl !== '') {
            return redirect()->away($providerUrl);
        }

        return $request->wantsJson()
            ? new JsonResponse('', 204)
            : redirect(Fortify::redirects('logout', '/'));
    }
}
