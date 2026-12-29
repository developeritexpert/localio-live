<?php

namespace App\Services;

use App\Http\Controllers\PublicCacheProbeController;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Symfony\Component\HttpFoundation\Cookie;

final class SiteGroundCache
{
    public const BYPASS = 'wpSGCacheBypass';

    public function handle(RequestHandled $event): void
    {
        $request = $event->request;
        $response = $event->response;
        $headers = $response->headers;
        $cookies = $headers->getCookies();

        // A sessionless edge render has an unstarted store and no outgoing cookies.
        // Never resolve the user or start a session just to decide on a bypass.
        if ($cookies || ($request->hasSession() && !$request->attributes->has('localio.edge'))) {
            $headers->set('Cache-Control', 'private, no-store');
            $headers->set('Cloudflare-CDN-Cache-Control', 'no-store');

            $expires = time() + 60 * (int) config('session.lifetime', 720);
            $remember = false;
            foreach ($request->cookies->keys() as $name) {
                if (str_starts_with($name, 'remember_')) {
                    $remember = true;
                }
            }
            foreach ($cookies as $cookie) {
                $expires = max($expires, $cookie->getExpiresTime());
                if (str_starts_with($cookie->getName(), 'remember_')) {
                    $remember = !$cookie->isCleared();
                }
            }
            // A restored recaller need not be reissued. Cover Laravel's default
            // 400-day remember window. Logout still creates a fresh guest session.
            if ($remember) {
                $expires = max($expires, time() + 400 * 86400);
            }
            // RequestHandled runs after encryption, so NGINX sees a literal 1.
            $headers->setCookie(Cookie::create(self::BYPASS, '1', $expires, '/',
                config('session.domain'), true, true, false, Cookie::SAMESITE_LAX));
            return;
        }

        if (!str_starts_with(strtolower($headers->get('Content-Type', '')), 'text/html')) {
            return;
        }

        // SiteGround cannot check Localio credentials before a hit. Never promote
        // real HTML, even when PublicPageCachePolicy authorized Cloudflare.
        $headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
        if (!$request->routeIs('public-cache-probe')) {
            return;
        }

        $headers->set('Cloudflare-CDN-Cache-Control', 'no-store');
        $path = PublicCacheProbeController::path();
        if (app()->environment(['local', 'testing', 'staging']) && $path !== null
            && $response->getStatusCode() === 200 && !$request->hasSession()
            && !$headers->has('Vary') && !$headers->has('Location')
            && PublicPageCachePolicy::anonymousHtmlRequest($request, $path) && !$request->user()) {
            // Only the existing random, non-personalized probe can test this TTL.
            $headers->set('Cache-Control', 'public, max-age=0, s-maxage=300, must-revalidate');
        }
    }
}
