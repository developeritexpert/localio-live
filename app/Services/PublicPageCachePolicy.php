<?php

namespace App\Services;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PublicPageCachePolicy
{
    public const PILOT = '/en-us/affiliate-disclosure';
    private const FORBIDDEN_HEADERS = [
        'Cookie', 'Authorization', 'Proxy-Authorization', 'X-Livewire', 'X-Livewire-Navigate',
        'X-Requested-With', 'Content-Type', 'X-Original-URL', 'X-Rewrite-URL',
        'X-Forwarded-Prefix', 'X-Original-Host', 'X-HTTP-Method', 'X-Method-Override', 'HX-Request',
        'Turbo-Frame', 'X-Inertia', 'X-PJAX', 'Range', 'X-HTTP-Method-Override', 'X-CSRF-TOKEN', 'X-XSRF-TOKEN',
    ];
    private const DIAG_WINDOW_SECONDS = 60;
    private const DIAG_MAX_PER_WINDOW = 5;
    private const DIAG_MAX_TOTAL = 20;

    // Inspect the final response after queued cookies and Livewire middleware.
    public function finalizeDisclosure(\Illuminate\Foundation\Http\Events\RequestHandled $event): void
    {
        $request = $event->request;
        $disclosure = $request->getPathInfo() === self::PILOT;
        if ($disclosure ? config('public_pages.disclosure') !== true : PublicEdgePages::matchPathType($request->getPathInfo()) === null) {
            if (PublicEdgePages::hasEnabledGroup() && !$request->routeIs('public-cache-probe')) {
                $event->response->headers->set('Cloudflare-CDN-Cache-Control', 'no-store');
            }
            return;
        }

        $response = $event->response;
        $headers = $response->headers;
        $livewireBrowserPolicy = \Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache::$disableBackButtonCache
            && $headers->get('Pragma') === 'no-cache' && $headers->get('Expires') === 'Fri, 01 Jan 1990 00:00:00 GMT'
            && $headers->get('Cache-Control') === 'max-age=0, must-revalidate, no-cache, no-store, private';
        $veto = $request->attributes->get('edge.cacheVeto') || $headers->has('Cloudflare-CDN-Cache-Control')
            || $headers->has('CDN-Cache-Control') || $headers->has('Surrogate-Control')
            || (!$livewireBrowserPolicy && $headers->get('Cache-Control') !== 'no-cache, private');
        $headers->set('Cloudflare-CDN-Cache-Control', 'no-store');
        $headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0, must-revalidate');
        $type = $request->attributes->get('localio.edge');
        if ($veto || !$type
            || $response->getStatusCode() !== 200 || !$response instanceof \Illuminate\Http\Response
            || !str_starts_with(strtolower($headers->get('Content-Type', '')), 'text/html')
            || $headers->has('Set-Cookie') || $headers->getCookies()
            || $headers->has('Location') || $headers->has('Vary')
            || !$request->hasSession() || $request->session()->isStarted() || $request->session()->token() !== null
            || array_diff(array_keys($request->session()->all()), ['lang_code', 'lang_id', 'lang_name'])
            || app()->getLocale() !== $request->segment(1)
            || ($disclosure ? self::candidateLocale($request) !== 'en-us' : !PublicEdgePages::safe($request, $response, $type))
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
            || ($disclosure && substr_count($html, 'wire:snapshot=') !== 2)
            || substr_count($html, '&quot;name&quot;:&quot;header-search-bar&quot;') !== 2) {
            return;
        }

        if ($tags = $request->attributes->get('edge.tags')) {
            $headers->set('Cache-Tag', implode(',', $tags), false);
        }
        $headers->set('Cloudflare-CDN-Cache-Control', 'public, max-age='.($disclosure ? 60 : PublicEdgePages::ttl($type, $request->getPathInfo())).', must-revalidate');
    }

    public static function hasPurgeCredentials(): bool
    {
        $zone = config('public_pages.zone');
        $token = config('public_pages.purge_token');

        // Laravel's filled(false) is true, including for an unquoted false in .env.
        return is_string($zone) && preg_match('/\A[a-f0-9]{32}\z/', $zone)
            && is_string($token) && preg_match('/\A[!-~]+\z/', $token);
    }

    public static function purgeDisclosure(): void
    {
        PublicEdgePurge::send([self::PILOT]);
    }

    // A candidate is never authorization to publish the response.
    public static function candidateLocale(Request $request): ?string
    {
        if (!$request->routeIs('affiliate-disclosure') || $request->route('locale') !== 'en-us'
            || !self::anonymousHtmlRequest($request, self::PILOT, allowWildcard: true) || $request->user()) {
            return null;
        }

        return 'en-us';
    }

    private static function acceptsHtml(Request $request, bool $allowWildcard): bool
    {
        $values = $request->headers->all('Accept');
        if ($allowWildcard && $values === ['*/*']) {
            return true;
        }

        return count($values) === 1 && !str_contains(strtolower($values[0]), 'json')
            && in_array('text/html', $request->getAcceptableContentTypes(), true);
    }

    public static function anonymousHtmlRequest(Request $request, string $path, bool $allowWildcard = false): bool
    {
        if ($request->getRealMethod() !== 'GET' || $request->getRequestUri() !== $path
            || $request->server->get('REQUEST_URI') !== $path || $request->server->get('QUERY_STRING', '') !== ''
            || $request->getHost() !== 'localio.com'
            || !$request->isSecure() || $request->headers->get('host') !== 'localio.com'
            || $request->query->count() || $request->cookies->count()
            || $request->ajax() || $request->expectsJson() || $request->isJson()
            || !self::acceptsHtml($request, $allowWildcard)) {
            return false;
        }

        foreach (self::FORBIDDEN_HEADERS as $header) {
            if ($request->headers->has($header)) {
                return false;
            }
        }

        return self::hasAllowedForwardedHost($request);
    }

    // Only tolerate X-Forwarded-Host when it is absent or a single exact canonical value.
    // Never trusts forwarded headers for URL/host resolution (TrustProxies remains unset).
    private static function hasAllowedForwardedHost(Request $request): bool
    {
        if (!$request->headers->has('X-Forwarded-Host')) {
            return true;
        }

        $values = $request->headers->all('X-Forwarded-Host');
        return count($values) === 1 && $values[0] === 'localio.com';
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

    // Bounded temporary diagnostics gate. Never touches cache/session/database.
    public static function shouldLogDiagnostic(string $storagePath): bool
    {
        $dir = rtrim($storagePath, '/\\').DIRECTORY_SEPARATOR.'logs';
        if (!is_dir($dir) || !is_writable($dir)) {
            return false;
        }

        $handle = @fopen($dir.DIRECTORY_SEPARATOR.'.public-page-cache-diag.json', 'c+');
        if ($handle === false) {
            return false;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return false;
            }

            $raw = stream_get_contents($handle);
            $state = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            $now = time();
            $windowStart = is_array($state) ? (int) ($state['window_start'] ?? 0) : 0;
            $windowCount = is_array($state) ? (int) ($state['window_count'] ?? 0) : 0;
            $totalCount = is_array($state) ? (int) ($state['total_count'] ?? 0) : 0;

            if ($totalCount >= self::DIAG_MAX_TOTAL) {
                return false;
            }
            if ($now - $windowStart >= self::DIAG_WINDOW_SECONDS) {
                $windowStart = $now;
                $windowCount = 0;
            }
            if ($windowCount >= self::DIAG_MAX_PER_WINDOW) {
                return false;
            }

            $next = json_encode([
                'window_start' => $windowStart,
                'window_count' => $windowCount + 1,
                'total_count' => $totalCount + 1,
            ]);
            if ($next === false) {
                return false;
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $next);
            fflush($handle);

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    // Safe boolean/reason-code snapshot for the disclosure pilot before StartSession runs.
    public static function diagnosePilotRequest(
        Request $request,
        ?bool $hasSession = null,
        ?bool $sessionStarted = null,
        ?bool $sessionEmpty = null
    ): array {
        $reasons = [];
        $serverRequestUri = $request->server->get('REQUEST_URI');
        $serverRequestUriString = is_string($serverRequestUri) ? $serverRequestUri : '';
        $presentHeaders = [];
        foreach (self::FORBIDDEN_HEADERS as $header) {
            if ($request->headers->has($header)) {
                $presentHeaders[] = strtolower(str_replace('-', '_', $header)).'_header_present';
            }
        }
        $forwardedHostPresent = $request->headers->has('X-Forwarded-Host');
        $forwardedHostValues = $forwardedHostPresent ? $request->headers->all('X-Forwarded-Host') : [];
        $forwardedHostSingle = $forwardedHostPresent ? count($forwardedHostValues) === 1 : null;
        $forwardedHostFirst = $forwardedHostValues[0] ?? null;
        $forwardedHostExact = $forwardedHostPresent ? ($forwardedHostSingle && $forwardedHostFirst === 'localio.com') : null;
        $forwardedHostValid = self::hasAllowedForwardedHost($request);
        if (!$forwardedHostValid) {
            $presentHeaders[] = 'x_forwarded_host_header_present';
        }
        $forwardedHostEmpty = $forwardedHostPresent ? ($forwardedHostSingle && $forwardedHostFirst === '') : null;
        $forwardedHostHasComma = $forwardedHostPresent
            ? (bool) array_filter($forwardedHostValues, static fn ($v) => is_string($v) && str_contains($v, ','))
            : null;
        $forwardedHostHasPort = $forwardedHostPresent
            ? (bool) array_filter($forwardedHostValues, static fn ($v) => is_string($v) && str_contains($v, ':'))
            : null;
        $forwardedHostCaseInsensitiveCanonical = $forwardedHostPresent
            ? ($forwardedHostSingle && is_string($forwardedHostFirst) && strtolower(trim($forwardedHostFirst)) === 'localio.com')
            : null;

        $checks = [
            'disclosure_enabled' => config('public_pages.disclosure') === true,
            'method_get' => $request->getRealMethod() === 'GET',
            'request_uri_matches_path' => $request->getRequestUri() === self::PILOT,
            'server_request_uri_matches_path' => $serverRequestUri === self::PILOT,
            'server_request_uri_has_public_prefix' => str_starts_with($serverRequestUriString, '/public/'),
            'server_request_uri_has_query' => str_contains($serverRequestUriString, '?'),
            'server_request_uri_has_trailing_slash' => str_ends_with($serverRequestUriString, '/'),
            'server_query_string_empty' => $request->server->get('QUERY_STRING', '') === '',
            'host_matches_canonical' => $request->getHost() === 'localio.com',
            'host_header_matches_canonical' => $request->headers->get('host') === 'localio.com',
            'x_forwarded_host_present' => $forwardedHostPresent,
            'x_forwarded_host_valid' => $forwardedHostValid,
            'x_forwarded_host_single' => $forwardedHostSingle,
            'x_forwarded_host_exact_canonical' => $forwardedHostExact,
            'x_forwarded_host_empty' => $forwardedHostEmpty,
            'x_forwarded_host_has_comma' => $forwardedHostHasComma,
            'x_forwarded_host_has_port' => $forwardedHostHasPort,
            'x_forwarded_host_case_insensitive_canonical' => $forwardedHostCaseInsensitiveCanonical,
            'is_secure' => $request->isSecure(),
            'query_empty' => $request->query->count() === 0,
            'cookies_empty' => $request->cookies->count() === 0,
            'not_ajax' => !$request->ajax(),
            'not_expects_json' => !$request->expectsJson(),
            'not_is_json' => !$request->isJson(),
            'accept_html' => self::acceptsHtml($request, true),
            'forbidden_headers_absent' => $presentHeaders === [],
            'route_is_disclosure' => $request->routeIs('affiliate-disclosure'),
            'route_locale_is_en_us' => $request->route('locale') === 'en-us',
            'authenticated_user' => $request->user() !== null,
            'has_session' => $hasSession,
            'session_started' => $sessionStarted,
            'session_empty' => $sessionEmpty,
            'candidate_locale_ok' => self::candidateLocale($request) === 'en-us',
        ];

        $failureMap = [
            'disclosure_enabled' => 'disclosure_flag_disabled',
            'method_get' => 'method_not_get',
            'request_uri_matches_path' => 'request_uri_mismatch',
            'server_request_uri_matches_path' => 'server_request_uri_mismatch',
            'server_query_string_empty' => 'query_string_not_empty',
            'host_matches_canonical' => 'host_mismatch',
            'host_header_matches_canonical' => 'host_header_mismatch',
            'is_secure' => 'not_https',
            'query_empty' => 'query_params_present',
            'cookies_empty' => 'request_cookies_present',
            'not_ajax' => 'ajax_request',
            'not_expects_json' => 'expects_json',
            'not_is_json' => 'is_json',
            'accept_html' => 'accept_not_html',
            'route_is_disclosure' => 'route_name_mismatch',
            'route_locale_is_en_us' => 'route_locale_mismatch',
            'candidate_locale_ok' => 'candidate_locale_rejected',
        ];
        foreach ($failureMap as $check => $reason) {
            if (!$checks[$check]) {
                $reasons[] = $reason;
            }
        }
        if ($checks['server_request_uri_has_public_prefix']) {
            $reasons[] = 'server_request_uri_public_prefix';
        }
        if ($checks['server_request_uri_has_query']) {
            $reasons[] = 'server_request_uri_has_query';
        }
        if ($checks['server_request_uri_has_trailing_slash']) {
            $reasons[] = 'server_request_uri_trailing_slash';
        }
        if ($checks['authenticated_user']) {
            $reasons[] = 'authenticated_user';
        }
        if ($forwardedHostPresent && !$forwardedHostValid) {
            if ($forwardedHostSingle === false) {
                $reasons[] = 'x_forwarded_host_multiple_values';
            }
            if ($forwardedHostEmpty === true) {
                $reasons[] = 'x_forwarded_host_empty';
            }
            if ($forwardedHostHasComma === true) {
                $reasons[] = 'x_forwarded_host_has_comma';
            }
            if ($forwardedHostHasPort === true) {
                $reasons[] = 'x_forwarded_host_has_port';
            }
            if ($forwardedHostExact === false) {
                $reasons[] = 'x_forwarded_host_noncanonical';
            }
        }
        if ($hasSession === true) {
            $reasons[] = 'existing_session';
        }
        if ($sessionStarted === true) {
            $reasons[] = 'session_started_before_middleware';
        }
        if ($sessionEmpty === false) {
            $reasons[] = 'session_not_empty_before_middleware';
        }
        foreach ($presentHeaders as $headerReason) {
            $reasons[] = $headerReason;
        }

        return [
            'checks' => $checks,
            'reasons' => array_values(array_unique($reasons)),
        ];
    }

    // Safe boolean/reason-code snapshot for the final disclosure response.
    public static function diagnosePilotFinal(Request $request, Response $response): array
    {
        $headers = $response->headers;
        $reasons = [];
        $edgeMarker = $request->attributes->get('localio.edge');
        $hasSession = $request->hasSession();
        $session = $hasSession ? $request->session() : null;
        $sessionStarted = $session ? $session->isStarted() : null;
        $sessionTokenNull = $session ? $session->token() === null : null;
        $sessionAllowedKeysOnly = $session
            ? array_diff(array_keys($session->all()), ['lang_code', 'lang_id', 'lang_name']) === []
            : null;
        $isIlluminateResponse = $response instanceof \Illuminate\Http\Response;
        $html = $isIlluminateResponse ? (string) $response->getContent() : '';
        $sessionId = $session ? $session->getId() : '';

        $checks = [
            'disclosure_enabled' => config('public_pages.disclosure') === true,
            'edge_marker_set' => (bool) $edgeMarker,
            'edge_marker_is_disclosure' => $edgeMarker === 'disclosure',
            'response_status_200' => $response->getStatusCode() === 200,
            'response_is_illuminate_response' => $isIlluminateResponse,
            'response_content_type_html' => str_starts_with(strtolower($headers->get('Content-Type', '')), 'text/html'),
            'response_no_set_cookie' => !$headers->has('Set-Cookie'),
            'response_no_cookies' => !$headers->getCookies(),
            'response_no_location' => !$headers->has('Location'),
            'response_no_vary' => !$headers->has('Vary'),
            'has_session' => $hasSession,
            'session_not_started' => $sessionStarted === false,
            'session_token_null' => $sessionTokenNull === true,
            'session_allowed_keys_only' => $sessionAllowedKeysOnly === true,
            'app_locale_is_en_us' => app()->getLocale() === $request->segment(1),
            'candidate_locale_ok' => self::candidateLocale($request) === 'en-us',
            'authenticated_user' => $request->user() !== null,
            'purge_credentials_valid' => self::hasPurgeCredentials(),
            'html_csrf_meta_empty' => $isIlluminateResponse && str_contains($html, 'name="csrf-token" content=""'),
            'html_user_id_null_twice' => $isIlluminateResponse && substr_count($html, 'window.userId = null;') === 2,
            'html_track_token_null' => $isIlluminateResponse && str_contains($html, 'window.userTrackToken = null;'),
            'html_data_csrf_empty' => $isIlluminateResponse && str_contains($html, 'data-csrf=""'),
            'html_token_input_empty' => $isIlluminateResponse && str_contains($html, 'name="_token" value=""'),
            'html_no_session_id' => $isIlluminateResponse && ($sessionId === '' || !str_contains($html, $sessionId)),
            'html_wire_snapshot_twice' => $isIlluminateResponse && substr_count($html, 'wire:snapshot=') === 2,
            'html_header_search_twice' => $isIlluminateResponse && substr_count($html, '&quot;name&quot;:&quot;header-search-bar&quot;') === 2,
            'cf_cdn_cache_control_public' => str_starts_with($headers->get('Cloudflare-CDN-Cache-Control', ''), 'public'),
        ];

        $failureMap = [
            'disclosure_enabled' => 'disclosure_flag_disabled',
            'edge_marker_set' => 'eligibility_marker_missing',
            'edge_marker_is_disclosure' => 'eligibility_marker_unexpected',
            'response_status_200' => 'response_status_not_200',
            'response_is_illuminate_response' => 'response_type_invalid',
            'response_content_type_html' => 'response_not_html',
            'response_no_set_cookie' => 'response_has_set_cookie_header',
            'response_no_cookies' => 'response_has_cookies',
            'response_no_location' => 'response_has_location',
            'response_no_vary' => 'response_has_vary',
            'has_session' => 'session_missing_at_finalize',
            'session_not_started' => 'session_started_at_finalize',
            'session_token_null' => 'session_token_present_at_finalize',
            'session_allowed_keys_only' => 'session_unexpected_keys',
            'app_locale_is_en_us' => 'app_locale_mismatch',
            'candidate_locale_ok' => 'candidate_locale_rejected_at_finalize',
            'purge_credentials_valid' => 'purge_credentials_invalid',
            'html_csrf_meta_empty' => 'html_csrf_meta_not_empty',
            'html_user_id_null_twice' => 'html_user_id_check_failed',
            'html_track_token_null' => 'html_track_token_check_failed',
            'html_data_csrf_empty' => 'html_data_csrf_not_empty',
            'html_token_input_empty' => 'html_token_input_check_failed',
            'html_no_session_id' => 'html_contains_session_id',
            'html_wire_snapshot_twice' => 'html_wire_snapshot_count_mismatch',
            'html_header_search_twice' => 'html_header_search_count_mismatch',
        ];
        foreach ($failureMap as $check => $reason) {
            if (!$checks[$check]) {
                $reasons[] = $reason;
            }
        }
        if ($checks['authenticated_user']) {
            $reasons[] = 'authenticated_user_at_finalize';
        }

        return [
            'checks' => $checks,
            'reasons' => array_values(array_unique($reasons)),
            'blockers' => self::blockers($response),
        ];
    }
}
