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
        $isPilot = $request->getPathInfo() === PublicPageCachePolicy::PILOT;
        if ($isPilot && config('public_pages.diagnostics') === true
            && in_array($request->getRealMethod(), ['GET', 'HEAD'], true)) {
            try {
                $request->attributes->set('localio.edge_diag', PublicPageCachePolicy::diagnosePilotRequest(
                    $request,
                    $request->hasSession(),
                    session()->isStarted(),
                    session()->all() === []
                ));
            } catch (\Throwable) {
                // Temporary diagnostics must never interrupt request handling.
            }
        }

        $type = $isPilot
            ? (config('public_pages.disclosure') === true && PublicPageCachePolicy::candidateLocale($request) ? 'disclosure' : null)
            : PublicEdgePages::candidate($request);
        if (!$type || $request->hasSession() || session()->isStarted() || session()->all() !== []) {
            return parent::handle($request, $next);
        }

        // ShareErrorsFromSession and locale helpers need a store. Never start,
        // read from disk, save, generate a CSRF token or issue a session cookie.
        $request->setLaravelSession(app('session.store'));
        $request->attributes->set('localio.edge', $type);

        $response = $next($request);
        // Capture application policy before Livewire applies its browser back-button headers.
        if ($response->headers->get('Cache-Control') !== 'no-cache, private'
            || $response->headers->has('Pragma') || $response->headers->has('Expires')) {
            $request->attributes->set('edge.cacheVeto', true);
        }

        return $response;
    }
}
