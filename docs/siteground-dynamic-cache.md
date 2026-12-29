# SiteGround Dynamic Cache readiness

## Release decision

Keep SITEGROUND_PUBLIC_HTML_CACHE=false and PUBLIC_PAGE_CACHE_PROBE_ENABLED=false.
No environment setting in this patch publishes real Laravel HTML at SiteGround.
The existing Cloudflare decision remains with PublicPageCachePolicy and
PublicEdgePages. Keep the current Cloudflare bypass rules and exact purges.

The confirmed host checks wpSGCacheBypass=1 but does not automatically bypass
laravel_session or Authorization. A guest object at /en-us/top-rated is usable
before PHP can inspect either credential. Even a fully migrated browser can
lose just the marker. A client can send a fresh Authorization header on its
first request. A URL exclusion cannot distinguish these from an anonymous GET
for the same path. A warm guest hit breaks authenticated behavior even if
private responses never enter cache. No waiting period fixes this.

## Site Tools exclusion specification

Production requires Dynamic Cache lookup and storage **off for all application
paths on localio.com**, including /, every localized page, healthz and the
optional /__localio-cache-check/{32-lowercase-hex} route. Leave static delivery
and Cloudflare unchanged. If Site Tools lacks a domain-wide bypass, obtain
a support-confirmed exclusion for the root and every descendant. Do not
assume entering / matches descendants. No selective path-only configuration
is safe. No exclusions need changing to deploy with the feature disabled.

For an isolated test host the sole permissible exception is the exact random
probe URL. Exclude every other path. If that exception cannot be expressed,
use an isolated replica serving no real user traffic or stop. The following
is an inventory for support, not pasteable regex. Neither support nor the
public documentation established wildcard, parameter, case or precedence
syntax for this account. Include query variants, all methods and aliases.

Local router snapshot with the optional probe off included 602 registrations
and 586 distinct URI templates. The prefix list includes each base and all
descendants. Remaining entries use Laravel notation. Expand {locale?} for
the empty prefix and every locale, including / itself. Slugs and translated
subpages are dynamic. Unknown paths must default to bypass too.

### Exclude these entire trees

~~~
/admin-dashboard
/admin
/api
/livewire
/auth
/business-discussion
/business-faq
/login
/user
/features
/queries
/claim-business
/{locale?}/claim-business
/{locale?}/user-dashboard
/{locale?}/vendor-dashboard
~~~

### Exclude these remaining route templates

~~~
/category/{id}
/claim-business-search
/clear-register-session
/delete-price/{id}
/exclusive-deals
/faqs/update-line
/fetch-filters
/get-business-category
/get-category-name
/healthz
/loginprocc
/logout
/postback
/refresh-csrf
/review/report
/sanctum/csrf-cookie
/set-admin-active-language/{lang_id}
/set-site-active-language/{lang_id}
/sitemap-{any}.xml
/sitemap.xml
/switch-language/{lang_code}
/text-content-update
/user-register-process
/vendor-register-process
/{locale?}
/{locale?}/Exclusive-Businesses-Deals
/{locale?}/Exclusive-Businesses-Deals/{page}
/{locale?}/Terms-of-service
/{locale?}/about-localio
/{locale?}/add-to-comparison/{productId?}
/{locale?}/affiliate-disclosure
/{locale?}/blog
/{locale?}/categories
/{locale?}/categories/{category_slug}/{subcategory_slug}/{feature_slug}
/{locale?}/categories/{slug}
/{locale?}/categories/{slug}/{page}
/{locale?}/claim-business-search
/{locale?}/clear-comparison
/{locale?}/clear-registration-session
/{locale?}/community-guidelines
/{locale?}/contact
/{locale?}/contact-form-submit
/{locale?}/cookie-policy
/{locale?}/copyright-dmca-policy
/{locale?}/expert-guides
/{locale?}/expert-guides/{cat_slug}/{art_slug}
/{locale?}/expert-guides/{slug}
/{locale?}/feature/review/store
/{locale?}/fetch-product
/{locale?}/go/{slug}
/{locale?}/help-center
/{locale?}/legal-notice
/{locale?}/login
/{locale?}/new-password
/{locale?}/new-password-procc
/{locale?}/opt-procc
/{locale?}/otp-confirm
/{locale?}/password-procc
/{locale?}/privacy-policy
/{locale?}/product-comparison
/{locale?}/products/{slug}
/{locale?}/query-form-submit
/{locale?}/questions-answers/{slug?}
/{locale?}/recover-password
/{locale?}/refresh-csrf
/{locale?}/register
/{locale?}/remove-from-comparison/{productId?}
/{locale?}/review/translation
/{locale?}/reviewer/{id}
/{locale?}/sign-in
/{locale?}/sign-in/details
/{locale?}/site-search
/{locale?}/software/{slug}
/{locale?}/top-rated-products/{any?}
/{locale?}/top-rated/discussion
/{locale?}/top-rated/discussions
/{locale?}/top-rated/faq
/{locale?}/top-rated/faqs
/{locale?}/top-rated/{category?}
/{locale?}/top-rated/{category}/{page}
/{locale?}/top-rated/{page}
/{locale?}/user-dashboard-configuration-email-prefernce-update
/{locale?}/user-dashboard-configuration-update
/{locale?}/user/{id}/{slug?}
/{locale?}/vendor-add-new-list
/{locale?}/vendor-add-product/{product_id?}
/{locale?}/vendor-advertising
/{locale?}/vendor-analytics-reports
/{locale?}/vendor-campaign
/{locale?}/vendor-dashboard-configuration-update
/{locale?}/vendor-edit-list
/{locale?}/vendor-get-listed
/{locale?}/vendor-help
/{locale?}/vendor-how-it-works
/{locale?}/vendor-managing-campaign
/{locale?}/vendor-my-listing
/{locale?}/vendor-overview
/{locale?}/vendor-product-offers
/{locale?}/vendor-profile
/{locale?}/vendor-profile-view
/{locale?}/vendor-register
/{locale?}/vendor-review
/{locale?}/vendor-review-managment
/{locale?}/vendor-total-product-listing
/{locale?}/vendor/request
/{locale?}/wishlist
/{locale?}/wishlist/{id}
/{locale?}/write-review
/{locale?}/{business_slug}/comparisons
/{locale?}/{business_slug}/discussions
/{locale?}/{business_slug}/plans-pricing
/{locale?}/{business_slug}/pricing
/{locale?}/{business_slug}/{alternatives_slug}
/{locale?}/{business_slug}/{alternatives_slug}/{page}
/{locale?}/{business_slug}/{discussions_slug}
/{locale?}/{business_slug}/{faq_slug}
/{locale?}/{business_slug}/{second_segment}
/{locale?}/{category_slug}/{subcategory_slug}/{feature_slug}
/{locale?}/{category_slug}/{subcategory_slug}/{feature_slug}/{page}
/{locale?}/{comparison_slug}/{comparison_businesses}
/{locale?}/{id}
/{locale?}/{slug}
/{locale?}/{slug}/{feature_slug}/{page}
/{locale?}/{slug}/{page}
/{locale?}/{slug}/{reviews_slug}
~~~

## What the flag does

With the flag off there is no extra listener. When true, SiteGroundCache
runs after the Cloudflare decision on RequestHandled. It cannot grant
Cloudflare eligibility. Ordinary HTML stays private and no-store. Only
the existing fixed-output synthetic probe in local, testing or staging
can emit the 300-second test policy. The original probe has its own old
60-second shared policy when enabled without this flag. Keep it off in
production. No page files, new cache store, cron task or purge calls.

After Laravel has encrypted cookies, responses issuing cookies or using
a normal session receive a literal Secure, HttpOnly, SameSite=Lax
wpSGCacheBypass=1 with path / and the configured session domain. The marker
does not authenticate a visitor. It never grants permission to cache.
No user lookup or extra session start is needed.

* Login, registration, OAuth, guest CSRF bootstrap, Livewire actions,
  wishlist, comparison and other web session transitions use this same hook.
  The marker and the new session travel in the same response. A clean
  unstarted public render with no cookies receives no marker.
* Expiry covers the configured session lifetime and longest outgoing cookie.
  An incoming remember_* cookie extends coverage to Laravel's default 400
  days on requests reaching the hook, even without recaller reissue.
  Browser eviction, customized lifetimes and extensions by external apps
  are not guaranteed. Check actual cookie domain, path and browser caps.
* Logout rotates the session and can retain flash data, so keep the marker
  for the replacement guest session. Recaller deletion ends the extra
  remember window. Markers expire naturally without a renewal. An orphaned
  marker can cause further session creation and lower hit rate. Never infer
  logout solely from absence of an authenticated user.
* Before any future pilot, keep the entire origin bypassed during backfill.
  Existing users get the marker only after reaching PHP on session-bearing
  routes. Dormant users, remember-only browsers and clients rejecting
  cookies must always be protected independently before lookup.

## Required before any real-page implementation

Obtain an enforceable pre-lookup and pre-storage gate on every ingress,
including direct origin access. Require the same canonical HTTPS host, raw
path, clean GET, Accept and header policy as PublicPageCachePolicy and the
approved route inventory. Bypass every cookie, Authorization and proxy
credentials, query strings, methods other than GET (including HEAD),
method overrides, Range, AJAX, Livewire navigation and updates, CSRF,
content-type, forwarded/rewrite variants and malformed or ambiguous headers.
Keep every API, session, private and interactive path excluded. Require
distinct locale keys, no path normalization collisions and no stale serving.
None of these additional host guarantees follow from a single bypass cookie.
A Cloudflare-only bypass cannot protect direct access or ensure NGINX bypass.

## Synthetic validation only

Use a nonproduction replica with the canonical localio.com Host and TLS,
isolated through test DNS or curl --resolve to the authorized staging IP.
Do not run against production. Use a new random 32-hex ID, enable both flags
and set PUBLIC_PAGE_CACHE_PROBE_ID in staging. Rebuild normal config and
route caches there if used. Do not use the health endpoint as a cache probe.

1. Bypass Cloudflare for the probe. GET /__localio-cache-check/<id> with
   Accept: text/html. Record Cache-Control, Set-Cookie, Age, x-proxy-cache
   and the random marker in the body. Expect no cookies, Cloudflare no-store
   and public, max-age=0, s-maxage=300, must-revalidate. Require a MISS then
   HIT with identical marker and no second PHP execution. At 301 seconds
   require a new marker. Repeat with browser refresh and verify revalidation.
   If max-age=0 prevents storage, stop. Do not increase browser max-age.
2. With the synthetic object warm, repeat with marker=1 (cookie name
   wpSGCacheBypass), two unrelated synthetic sessions without markers,
   remember-only, Authorization, query, HEAD, POST, JSON, X-Livewire and
   X-CSRF-TOKEN individually. Verify lookup and storage bypass using origin
   logs and x-proxy-cache. A HIT for any protected variant blocks release.
   Never send actual credentials to the probe.
3. With all real paths excluded, exercise login, registration, remember
   restoration, guest CSRF and form submission, reviews, FAQ voting, compare,
   wishlist, locale changes, logout and timeout with two browser profiles.
   Verify no cross-user state and compare canonical, hreflang and JSON-LD.
4. For a future host-supported policy, change a fixture on staging, purge
   only its Cloudflare URL and track versions and Age across both tiers.
   Test expiration under errors and simultaneous cold requests. SiteGround
   has no single-URL purge. If the edge resets age, 300 seconds at each
   layer can approach 600 seconds from original fill even without stale
   serving. An edge purge at second 299 can refill old HTML. Require a fixed
   origin deadline, no sliding renewal, no stale-on-error, and verified
   remaining-lifetime propagation or split the freshness budget between
   layers. Never use this for immediate takedown requirements without a
   verified origin bypass. No full-domain flush is part of this plan.

## Rollback and capacity

Keep all application paths bypassed. Remove the synthetic exception before
turning off both flags and refreshing staging config/routes. Wait for observed
probe expiry. No global clear. Turning off PHP alone cannot evict an existing
proxy object. Existing bypass cookies expire on their own.

Current real-page execution savings are zero. If an isolated origin layer
eventually serves 40% of 10,000 eligible Cloudflare misses/hour, it avoids
4,000 PHP launches/hour. At 0.25 PHP CPU seconds per miss that is about
1,000 CPU seconds/hour. Measure eligible misses, actual hit rate and CPU
on the host. Do not count Cloudflare hits twice.

See [SiteGround Dynamic Cache](https://www.siteground.com/kb/siteground-dynamic-caching-configuration/)
and [RFC 9111 section 5.2.2.10](https://www.rfc-editor.org/rfc/rfc9111.html#section-5.2.2.10).
