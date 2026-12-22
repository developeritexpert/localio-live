<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PublicPageCachePolicy
{
    public const PILOT = '/en-us/affiliate-disclosure';

    // A candidate is never authorization to publish the response.
    public static function candidateLocale(Request $request): ?string
    {
        if (!$request->routeIs('affiliate-disclosure') || $request->route('locale') !== 'en-us'
            || !self::anonymousHtmlRequest($request, self::PILOT) || $request->user()) {
            return null;
        }

        return 'en-us';
    }

    public static function anonymousHtmlRequest(Request $request, string $path): bool
    {
        if ($request->getRealMethod() !== 'GET' || $request->getRequestUri() !== $path
            || !$request->isSecure() || $request->headers->get('host') !== 'localio.com'
            || $request->query->count() || $request->cookies->count()
            || $request->ajax() || $request->expectsJson() || $request->isJson()
            || !in_array('text/html', $request->getAcceptableContentTypes(), true)) {
            return false;
        }

        foreach (['Cookie', 'Authorization', 'Proxy-Authorization', 'X-Livewire', 'X-Livewire-Navigate',
            'X-Inertia', 'X-PJAX', 'Range', 'X-HTTP-Method-Override', 'X-CSRF-TOKEN', 'X-XSRF-TOKEN'] as $header) {
            if ($request->headers->has($header)) {
                return false;
            }
        }

        return true;
    }

    public static function blockers(Response $response): array
    {
        $headers = $response->headers;
        $reasons = [];
        if ($response->getStatusCode() !== 200 || !preg_match('~^text/html(?:;|$)~i', $headers->get('Content-Type', ''))) {
            $reasons[] = 'status_or_type';
        }
        if ($headers->getCookies() || $headers->has('Set-Cookie')) {
            $reasons[] = 'cookie';
        }
        if ($headers->hasCacheControlDirective('private') || $headers->hasCacheControlDirective('no-store')
            || $headers->hasCacheControlDirective('no-cache') || $headers->has('Pragma')) {
            $reasons[] = 'private_headers';
        }

        return $reasons;
    }
}
