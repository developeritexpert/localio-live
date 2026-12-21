# Localio public-page cache readiness

## Stage 4A

The default for PUBLIC_PAGE_CANDIDATES is false. The flag only enables inspection in the existing locale middleware. A successful match puts the URL language and country in the current request's localio.public_page_candidate_locale attribute. It does not authorize storage, bypass web middleware, alter rendering, or change response headers. The existing session writes, CSRF cookies, personalized layout and Livewire protections remain.

Only the seven allowlisted legal routes can match. The URL must use the configured app origin, canonical locale and exact route path. Missing country mappings, query strings, cookies, authenticated users, existing session data beyond the initial CSRF token and non-HTML requests are excluded. This is a preliminary request check. A later response can still set cookies, contain a token, or become personalized.

## SiteGround findings and remaining gate

[SiteGround's Dynamic Cache documentation](https://www.siteground.com/kb/siteground-dynamic-caching-configuration/) lists default request-cookie exclusions including wpSGCacheBypass=1. It does not list laravel_session, Laravel remember-me cookies or XSRF-TOKEN. No account-specific bypass for Localio is verified. The production SKIP_CACHE_SET_COOKIE sample shows a response storage problem. It does not establish whether an incoming Laravel session cookie prevents a cache HIT. On a HIT, Laravel cannot run this policy.

Before any shared HTML rollout, obtain SiteGround confirmation for the actual configured session cookie, remember-me cookies, existing sessions, query keys and custom bypass support. Do not assume the WordPress marker is appropriate for Laravel. Check whether an authenticated response could be stored on a cold cache as well as whether a warm guest entry can be served to a signed-in visitor. Confirm how targeted purges and expiry work. Cloudflare DYNAMIC alone says nothing about SiteGround HIT status.

On an authorized isolated staging host, use independent cookie jars for a guest and two users. Warm an approved guest URL with repeated GETs. Verify x-proxy-cache HIT, identical public content, no Set-Cookie, CSRF tokens, private data or personalized snapshots. Request the same URL with each actual login, session-only, remember-me and preference cookie combination. Require confirmed bypass for stateful visitors and correct account-specific UI. Repeat after logout, expiry, language switching, and in reverse order with signed-in requests first. Include direct links, query parameters, and pre-existing sessions. Record only sanitized headers and outcomes. A single MISS does not prove bypass.

Until verified, retain private responses. Reverting Stage 4A requires only disabling observation or reverting its source changes. No shared entries are created by this stage.

## Local checks

Run `php tests/public_page_policy_checks.php` with the flag at its default on a loopback Localio MySQL copy with en-us and another mapped locale. The script uses an array session and cache, a rolled-back transaction and in-process configuration. It does not exercise SiteGround or Cloudflare.
