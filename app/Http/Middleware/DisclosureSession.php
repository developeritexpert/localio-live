<?php

namespace App\Http\Middleware;

use App\Services\PublicPageCachePolicy;
use Closure;
use Illuminate\Session\Middleware\StartSession;

final class DisclosureSession extends StartSession
{
    public function handle($request, Closure $next)
    {
        if ($request->getPathInfo() !== PublicPageCachePolicy::PILOT
            || $request->hasSession()
            || PublicPageCachePolicy::candidateLocale($request) !== 'en-us'
            || session()->isStarted() || session()->all() !== []) {
            return parent::handle($request, $next);
        }

        // ShareErrorsFromSession and locale helpers need a store. Never start,
        // read from disk, save, generate a CSRF token or issue a session cookie.
        $request->setLaravelSession(app('session.store'));
        $request->attributes->set('localio.disclosure', true);

        return $next($request);
    }
}
