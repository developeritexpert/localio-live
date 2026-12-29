# Public HTML performance findings

## Scope and measurements

Local PHP 8.3 CLI, Laravel HTTP kernel in web mode, loopback MySQL with
read-only transactions, temporary compiled views and file data cache, array
session driver, all public route groups enabled, 300-second TTL and dummy purge
credentials. No production traffic, CDN, purge calls or deployment. No bot
identification was used. The local environment normally has these groups off.

Measurements are medians of three warm renders per revision, in separate
processes. Each request was an HTTPS GET to localio.com with Accept */*, an
explicit en-us URL and no cookie or query. Timing covers Kernel::handle,
including Laravel boot, excluding process launch, termination and transfer.
CPU is getrusage user plus system time for PHP, excluding MySQL CPU. SQL counts
use QueryExecuted. Memory is memory_get_peak_usage in MiB. The comparison
directory was sampled separately. Small timing differences include host noise.
Only the query-count reduction and changed eligibility are deterministic.

All paths below are relative to /en-us. Values show before → after.

| Path | Cloudflare origin permission | CPU ms | SQL | Peak MiB | Wall ms |
| --- | --- | --- | --- | --- | --- |
| /gamehoster | public → public | 303 → 260 | 108 → 108 | 36.11 → 36.12 | 382 → 322 |
| /web-hosting | public → public | 263 → 278 | 53 → 53 | 37.38 → 37.40 | 425 → 448 |
| /game-server-hosting | public → public | 297 → 257 | 55 → 55 | 36.21 → 36.22 | 454 → 416 |
| /web-hosting/ddos-protection | public → public | 262 → 263 | 52 → 52 | 36.41 → 36.43 | 368 → 358 |
| /game-server-hosting-comparison/gamehoster-vs-greybull | public → public | 306 → 305 | 44 → 44 | 41.55 → 41.56 | 414 → 398 |
| /gamehoster/faqs | no-store → public | 308 → 267 | 123 → 110 | 34.13 → 34.14 | 955 → 577 |
| /top-rated | no-store → public | 224 → 199 | 23 → 23 | 36.32 → 36.33 | 337 → 310 |
| /en-us (homepage) | public → public | 157 → 164 | 8 → 8 | 30.73 → 30.74 | 178 → 178 |
| /gamehoster/comparisons | public → public | 833 → 850 | 104 → 91 | 302.17 → 302.17 | 1449 → 1266 |

For all nine paths the before/after normalized visible text, title, named and
property metadata, canonical and alternate links, and JSON-LD scripts matched.
The measurements cover server output. Browser interactions and translated
pages need staging checks. No production URL distribution, zone rules,
cache-status log or SiteGround console was available for attribution.

## Confirmed causes and fixes

* resources/views/livewire/top-rated-product.blade.php:808 renders
  top-rated-more. resources/views/User/product/business_faqs.blade.php:993
  renders add-review. Neither initial state passed the corresponding
  PublicEdgePages.php:458-500 widget checks. Both pages had zero response
  cookies but still returned no-store. Only the initial unfiltered ranking
  and the closed, blank business FAQ form now qualify with those widgets.
* Category.php:325-380 computes listings_count with language and country
  filters. PHP null coalescing evaluated that Eloquent accessor twice on
  each of 13 cards. business_faqs.blade.php:883 and all_comparisons.blade.php:600
  now read it once. The existing zero-count FAQ fallback is preserved.
* Kernel.php:32-39 wraps StartSession with cookie middleware.
  RouteServiceProvider.php:36-53 substitutes DisclosureSession without moving
  that slot and registers RequestHandled after the response middleware.
  DisclosureSession.php:29-41 starts a normal session on rejection. Eligible
  requests get an unstarted store. VerifyCsrfToken.php:9-13 suppresses only
  the automatic XSRF cookie for marked requests. The existing
  partials/prevent_page_expired.blade.php:60-90 obtains private tokens for
  interactive requests. No authentication or CSRF middleware changed.
* PublicPageCachePolicy.php:32-63 keeps ordinary Cache-Control private and
  issues separate Cloudflare permission only for validated guest HTML.
  Set-Cookie, Vary, redirects, non-200 results, active sessions and private
  state fail closed. Lines 92-123 reject all cookies, credentials, AJAX,
  noncanonical URLs and query strings. PublicEdgePages.php:270-283 also
  requires a matching action, enabled group, credentials, TTL and HTML-first
  Accept or an exact wildcard. Missing Accept, JSON and mixed wildcard lists
  remain ineligible. A synthetic cf_clearance cookie, a sort query and an
  application/json request each produced no-store and two response cookies.
  Both affected clean URLs also passed with Accept text/html.
* AddLocaleAutomatically.php:41-78 uses the explicit locale or resolves a
  preference on the root. Keep the root private. routes/web.php:844-846
  returned a 301 and two cookies for /en-us/top-rated-products. An unknown
  slug reached ViewController.php:947-994, made four SQL queries and returned
  404 with no cookies. Neither was cacheable. Correct stale internal links
  or sitemap sources only when actual request paths establish the source.
* PublicEdgePages.php:95-106,230-269 checks the exact inventory first and
  then route groups. The older pilot guide describes an exact list only.
  Group flags can cover many more URLs at Laravel. The deployed Cloudflare
  rule must independently restrict lookups, including on hits.

## Rollout and capacity

1. Inspect the live zone before changing anything. Compare path coverage,
   rule ordering and Accept handling with docs/public-edge.md. Keep bypass
   first and conditional eligibility last with identical approved paths,
   no cookie or authorization, exact clean HTTPS GETs and all header guards.
   Retain origin-controlled edge TTL, bypass when absent, default key,
   browser respect-origin and no status or TTL override. Never ignore the
   entire Cookie header. Cloudflare challenge cookies alone cause bypass
   under the current policy. Their production share is unknown.
2. After staging, test /en-us/top-rated first. Only after verifying FAQ
   freshness and interactions, include /en-us/gamehoster/faqs in both
   path sets if approved. Confirm the corresponding groups are enabled.
   Do not broaden the path lists to every locale-shaped URL. Test repeated
   GETs from one edge location with text/html and */*, verify MISS then HIT
   and increasing Age, then repeat with a cookie, login, authorization,
   query, JSON, custom method and private endpoints. None should HIT.
   Test load-more, compare, wishlist, login, CSRF renewal, FAQ rating/report,
   canonical links and translated routes. Verify exact purge and expiry.
3. Keep 300 seconds. PublicEdgePages.php:263-267 rejects larger values,
   disabling eligibility. PublicEdgePurge.php:87-126 queues business detail
   paths. Lines 161-192 apply broad write invalidation to inventory paths,
   without expanding every locale. FAQ detail paths and route-only rankings
   can depend on TTL. Do not promise immediate invalidation for those pages.
   The separate disclosure TTL remains 60 seconds.
4. For a single cache location and URL with Poisson arrivals at r per second,
   the ideal hit fraction is rT/(1+rT) for TTL T, excluding eviction and purge.
   At one request/hour, 300 seconds gives 7.7% and 900 gives 20%.
   At one/minute the same values give 83.3% and 93.8%. A single visit per
   locale/path gives zero reuse. Replay a complete edge request sample by
   locale, path, cache location and eligibility before revisiting the cap.
   Origin logs alone omit hits. Track HTML separately from static resources.
5. SiteGround Dynamic Cache can serve repeated pages from server memory before
   PHP. Keep the current private origin policy until SiteGround confirms
   pre-lookup bypass for every Localio session and header restriction,
   equivalent cache keys and coordinated purge. Verify x-proxy-cache on
   staging. No custom Nginx, root commands or disk HTML cache are required.
6. Reducing 16,400 executions/hour to 4,000 requires 12,400 avoided launches
   (75.6%). Reducing 14,600 CPU seconds to 4,000 needs 72.6%. Even avoiding
   61% of launches leaves 6,396/hour if origin share equals launch share.
   Estimate incremental savings as newly eligible origin requests multiplied
   by observed reuse. Every 1,000 requests/hour at 60% reuse avoids 600 PHP
   launches/hour. Multiply hits by measured per-route origin CPU for CPU
   savings. Other work and a lack of URL repetition limit the result.
7. Roll back by bypassing the affected paths at Cloudflare first, purging
   only those exact URLs, reverting this patch and restoring prior rule
   membership. Confirm no HIT on private probes. No global cache clear.

References include [Cloudflare CDN cache control](https://developers.cloudflare.com/cache/concepts/cdn-cache-control/),
[Cloudflare cookies](https://developers.cloudflare.com/fundamentals/reference/policies-compliances/cloudflare-cookies/)
and [SiteGround Dynamic Caching](https://www.siteground.com/kb/siteground-dynamic-caching-configuration/).
