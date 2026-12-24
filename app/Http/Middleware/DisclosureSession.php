<?php

namespace App\Http\Middleware;

use App\Services\PublicPageCachePolicy;
use App\Services\PublicEdgePages;
use Closure;
use Illuminate\Session\Middleware\StartSession;

final class DisclosureSession extends StartSession
{
    public function handle($request, Closure $next)
    {
        $type = $request->getPathInfo() === PublicPageCachePolicy::PILOT
            ? (config('public_pages.disclosure') === true && PublicPageCachePolicy::candidateLocale($request) ? 'disclosure' : null)
            : PublicEdgePages::candidate($request);
        if (!$type || $request->hasSession() || session()->isStarted() || session()->all() !== []) {
            return parent::handle($request, $next);
        }

        // ShareErrorsFromSession and locale helpers need a store. Never start,
        // read from disk, save, generate a CSRF token or issue a session cookie.
        $request->setLaravelSession(app('session.store'));
        $request->attributes->set('localio.edge', $type);

        return $next($request);
    }
}
