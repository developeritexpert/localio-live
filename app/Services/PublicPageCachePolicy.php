<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PublicPageCachePolicy
{
    public const PILOT = '/en-us/affiliate-disclosure';

    // Inspect the final response after queued cookies and Livewire middleware.
    public function finalizeDisclosure(\Illuminate\Foundation\Http\Events\RequestHandled $event): void
    {
        $request = $event->request;
        if ($request->getPathInfo() !== self::PILOT) {
            return;
        }

        $response = $event->response;
        $headers = $response->headers;
        $headers->set('Cloudflare-CDN-Cache-Control', 'no-store');
        $headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
        if ($request->attributes->get('localio.disclosure') !== true
            || $response->getStatusCode() !== 200 || !$response instanceof \Illuminate\Http\Response
            || !str_starts_with(strtolower($headers->get('Content-Type', '')), 'text/html')
            || $headers->has('Set-Cookie') || $headers->getCookies()
            || $headers->has('Location') || $headers->has('Vary')
            || !$request->hasSession() || $request->session()->isStarted() || $request->session()->token() !== null
            || array_diff(array_keys($request->session()->all()), ['lang_code', 'lang_id', 'lang_name'])
            || app()->getLocale() !== 'en-us' || self::candidateLocale($request) !== 'en-us'
            || !self::hasPurgeCredentials()) {
            return;
        }

        $html = $response->getContent();
        if (!str_contains($html, 'name="csrf-token" content=""')
            || substr_count($html, 'window.userId = null;') !== 2
            || !str_contains($html, 'window.userTrackToken = null;')
            || !str_contains($html, 'data-csrf=""')
            || !str_contains($html, 'name="_token" value=""')
            || str_contains($html, $request->session()->getId())
            || substr_count($html, 'wire:snapshot=') !== 2
            || substr_count($html, '&quot;name&quot;:&quot;header-search-bar&quot;') !== 2) {
            return;
        }

        $headers->set('Cloudflare-CDN-Cache-Control', 'public, max-age=60, must-revalidate');
    }

    private static function hasPurgeCredentials(): bool
    {
        $zone = config('public_pages.zone');
        $token = config('public_pages.purge_token');

        // Laravel's filled(false) is true, including for an unquoted false in .env.
        return is_string($zone) && preg_match('/\A[a-f0-9]{32}\z/', $zone)
            && is_string($token) && preg_match('/\A[!-~]+\z/', $token);
    }

    public static function purgeDisclosure(): void
    {
        if (!self::hasPurgeCredentials()) {
            return;
        }

        try {
            $result = \Illuminate\Support\Facades\Http::withToken(config('public_pages.purge_token'))
                ->withoutRedirecting()->connectTimeout(1)->timeout(2)
                ->post('https://api.cloudflare.com/client/v4/zones/'.config('public_pages.zone').'/purge_cache',
                    ['files' => ['https://localio.com'.self::PILOT]]);
            if ($result->successful() && $result->json('success') === true) {
                return;
            }
        } catch (\Throwable) {
            // The edit has committed. Never log credentials or the upstream response.
        }
        logger()->warning('Disclosure URL purge failed. Check the 60-second edge TTL.');
    }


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
