# Localio public HTML pilot

Local implementation only. No production HIT or savings established. Existing disclosure remains independent. Deploy with all new flags off. Treat the paths below as a maximum pilot inventory, never as permission to activate them together.

## Scope and rollout order

Set PUBLIC_EDGE_<GROUP>=true and PUBLIC_EDGE_<GROUP>_PATHS to the exact path. Defaults are false and empty. To expand, comma-separate tested paths within the same group. Support is deliberately bounded to 20 new paths combined, plus the existing PUBLIC_DISCLOSURE_EDGE pilot. A duplicate, malformed or oversized active inventory disables new eligibility. PUBLIC_EDGE_TTL defaults to 60 seconds (integer 1-300). Keep 60. Disclosure stays at 60. Keep existing LOCALIO_CF_ZONE_ID and LOCALIO_CF_PURGE_TOKEN private and zone-restricted to Cache Purge. Syntax checks cannot prove upstream permissions.

|Group|Pilot URL path|Checks beyond the guest policy|
|---|---|---|
|BUSINESS|/en-us/gamehoster|Active business with matching published translation|
|CATEGORY|/en-us/web-hosting|Active parent and localized slug|
|SUBCATEGORY|/en-us/game-server-hosting|Active child and localized slug|
|FEATURE|/en-us/web-hosting/ddos-protection|Active category and feature resolved by controller|
|CATEGORIES|/en-us/categories|Index view and allowed sidebar/review widgets|
|TOP|/en-us/top-rated|Unfiltered ranking only|
|ALTERNATIVES|/en-us/gamehoster/alternatives|Published source and alternatives widget|
|COMPARISONS|/en-us/gamehoster/comparisons|Public directory only, expensive origin|
|PAIR|/en-us/game-server-hosting-comparison/gamehoster-vs-greybull|Published localized ordered slugs and comparison category|
|HOME|/en-us|Explicit locale only|
|LEGAL|/en-us/privacy-policy|Privacy view only|

AddLocaleAutomatically resolves the explicit path before root country detection. New guest documents require matching route locale, session language and application locale. A synthetic German client on the US paths returned identical visible text and href lists. No other market is approved. Keep root geolocation, session-writing comparison builder, alternate routes, redirects, aliases, search, query strings including paging, registration, login, OTP, dashboards, APIs, private forms, standalone reviews, FAQ and discussion pages outside the list. The latter include interactive or unverified state. Never add a path whose response varies by device, IP, experiment, promotion audience or private data.

DisclosureSession keeps Laravel's web stack but supplies an unstarted store for candidates. Final eligibility requires the resolved view, anonymous snapshots, no session changes except locale, blank CSRF, null user/tracking markers and no cookies or response variation. The Livewire snapshot is public and signed. Authorization must still be enforced on every action. Snapshot checks are guardrails, not a sanitizer for future template edits. Re-review new forms, components, personalized fields and request-dependent links before release. Search input, form submission and known same-origin writes acquire the private localized session token on demand. Existing login, tracking and guest prompts remain in place. No shared session cookie or per-request cache key. Existing app-data caches, drivers and queues are unchanged.

## Cloudflare Free

Two consolidated Cache Rules. Replace overlapping eligibility rules after saving the working disclosure pair. Apply these last in this order. For each stage retain only disclosure and the approved paths in BOTH sets. Ensure there is no other HTML cache rule, Worker, custom key, transform or stale-serving override for these paths. Check expressions in the zone editor and Trace first. If a field is unavailable or a condition fails, keep bypass in place. Never simplify the private guard.

1. Bypass cache. No TTL override. All ordinary requests start bypassed. PURGE is deliberately excluded.

```
(http.host eq "localio.com" and http.request.uri.path in {"/en-us/affiliate-disclosure" "/en-us/gamehoster" "/en-us/web-hosting" "/en-us/game-server-hosting" "/en-us/web-hosting/ddos-protection" "/en-us/categories" "/en-us/top-rated" "/en-us/gamehoster/alternatives" "/en-us/gamehoster/comparisons" "/en-us/game-server-hosting-comparison/gamehoster-vs-greybull" "/en-us" "/en-us/privacy-policy"} and http.request.method ne "PURGE")
```

2. Eligible for cache. This later rule overrides bypass only for the following requests. Edge TTL uses origin cache-control if present and bypasses if absent. Browser TTL respects origin. Keep default key. No status TTL or force-cache override.

```
(http.host eq "localio.com" and http.request.uri.path in {"/en-us/affiliate-disclosure" "/en-us/gamehoster" "/en-us/web-hosting" "/en-us/game-server-hosting" "/en-us/web-hosting/ddos-protection" "/en-us/categories" "/en-us/top-rated" "/en-us/gamehoster/alternatives" "/en-us/gamehoster/comparisons" "/en-us/game-server-hosting-comparison/gamehoster-vs-greybull" "/en-us" "/en-us/privacy-policy"} and
 (http.request.method eq "PURGE" or
  (ssl and http.request.method eq "GET"
   and raw.http.request.uri eq http.request.uri.path
   and http.request.uri eq http.request.uri.path
   and http.request.uri.query eq ""
   and http.cookie eq ""
   and not http.request.headers.truncated
   and len(http.request.headers["accept"]) eq 1
   and not (lower(http.request.headers["accept"][0]) contains "json")
   and (http.request.headers["accept"][0] eq "*/*"
        or lower(http.request.headers["accept"][0]) eq "text/html"
        or starts_with(lower(http.request.headers["accept"][0]), "text/html,"))
   and not any(lower(http.request.headers.names[*])[*] in {"cookie" "authorization" "proxy-authorization" "range" "content-type" "x-livewire" "x-livewire-navigate" "x-requested-with" "x-inertia" "x-pjax" "x-original-url" "x-rewrite-url" "x-forwarded-host" "x-original-host" "x-forwarded-prefix" "x-http-method" "x-method-override" "x-http-method-override" "hx-request" "turbo-frame" "x-csrf-token" "x-xsrf-token"}))))
```

The PURGE match supports Cloudflare's internal URL invalidation. It grants no public API privileges. Cache Rules run before the origin. Laravel alone cannot protect a warm HIT. See [Cache Rules](https://developers.cloudflare.com/cache/how-to/cache-rules/), [settings](https://developers.cloudflare.com/cache/how-to/cache-rules/settings/), [CDN directives](https://developers.cloudflare.com/cache/concepts/cdn-cache-control/) and [purge limits](https://developers.cloudflare.com/cache/how-to/purge-cache/).

## Freshness and dependencies

|Write family|Invalidation|
|---|---|
|Business, translation, market, pricing, reviews, ratings, features, affiliates, comparisons, FAQs, discussions, ranking and home data|All configured listing/detail, comparison and home URLs, including indirect dependencies|
|Shared categories, languages, country mappings, static translations, settings, navigation, footer, promotions|All configured URLs including disclosure|
|Policy tables|Privacy pilot. Existing disclosure saved/deleted listener remains immediate after commit for disclosure edits|
|Tracking clicks, sessions, authentication tokens|No blanket eviction|

Laravel QueryExecuted observes conventional unprefixed DML, including builder imports. Group unions are bounded per connection/savepoint. Commit promotes entries, rollback discards them. Termination sends at most one batch for new groups with 1s connect and 2s total timeout. Existing disclosure observer is separate. No retries or secrets logged. Nonstandard SQL, external changes, missed dependencies, long-running workers, racing fills, stale underlying data and API failures can leave stale HTML. TTL bounds one edge fill only. Confirm origin freshness independently. Use manual single-file purge for external edits. Before sensitive removals bypass and purge first, verify no HIT, then edit. No global flush.

## Operator runbook

1. Back up rules and flags. Check deployed slugs, visibility and credentials privately. Deploy code with new groups disabled. Rebuild config and route caches with the normal release process. Refresh affected compiled views if needed. No migrations, dependency, driver or scheduler changes. Do not change SiteGround Dynamic Cache or Memcached. Keep probe and diagnostics off. Verify disclosure.
2. Keep Cloudflare bypass on the next pilot. Enable only its flag and path, rebuild config. Confirm HTTPS origin private no-store/no-cache, max-age=0, no appended 172800, no Set-Cookie, no SiteGround HIT on repeated requests. Check Cloudflare-CDN-Cache-Control at origin since Cloudflare can consume it. Require public max-age=60 only for verified guests and no-store for private requests. Ensure Apache original-request exception matches any expansion. Stop if SiteGround caches HTML.
3. Add the path to eligibility, purge that URL, then run `bash tests/verify_public_edge.sh /en-us/gamehoster 60` from a trusted workstation. Repeat for each approved URL including /en-us/affiliate-disclosure with an authorized matching edit. Script prompts for manual purges and an edit. It checks reverse ordering, synthetic private headers, anonymous MISS/HIT, digest, expiry and purge. Use a quiet interval and same PoP. Verify content and admin save timestamp independently. A competing refill or unrelated expiry makes timing inconclusive. Never paste credentials or HAR files.
4. Separately test two actual accounts in isolated profiles, both orders and a fresh guest. Confirm real session, remembered user, locale, vendor, admin and pending OTP requests always bypass. Check login, logout, registration, reCAPTCHA, desktop/mobile search, FAQ votes, reports, reviews, discussions, favorites, comparisons, recent history, country switching, filter/page links, promotions, affiliate destinations, analytics, titles, canonical, hreflang, JSON-LD and robots. Verify no initial token fetch, one private token before first protected interaction, no 419/500 and no private state crossing profiles. Test noncanonical paths, HEAD, AJAX and Livewire separately. Stop on any private HIT.
5. Track anonymous eligibility, HIT ratio, origin requests, latency, CPU, PHP executions and errors per hour before expanding. Roll back a group by removing its eligibility first while keeping bypass, purging exact URLs, disabling its flag, rebuilding config and checking private responses. Emergency stop disables rule 2 with bypass retained and purges the inventory. Restore previous code and disclosure rules after verifying private behavior. Flags alone cannot evict existing HITs.

## Local implementation measurements

One pre-change capture and a matched warm file-cache replay per path with flags off / on. Each request ran in a fresh CLI process against local read-only MySQL with an isolated session store. Times cover language initialization and HTTP kernel handling after bootstrap. No network latency, real CDN or production Memcached. Use the matched pair for comparisons because cached data expired between runs. CPU is process user and system time. Values are single samples, not latency percentiles.

|Group|User ms off/on|System ms|Peak MiB|SQL count|SQL ms|Wall ms|HTML bytes|
|---|---|---|---|---|---|---|---|
|business|118.38/136.65|59.19/24.15|40/40|112/112|111.79/82.2|261.49/219.99|820775/823758|
|category|119.23/124.8|32.78/45.81|42/42|53/53|124.79/113.61|261.57/268.08|1161049/1164020|
|subcategory|108.93/130.9|30.66/25.77|40/40|55/55|102.41/106.84|227.9/249.41|1124496/1127467|
|feature|116.19/95.9|24.94/39.96|40/40|52/52|80.81/72.37|205.69/193.3|780288/783299|
|categories|139.33/139.26|37.63/19.99|44/42|17/17|139.43/113.27|302.73/260.14|1153703/1156714|
|top|79.12/123.3|25.02/18.28|40/40|29/29|66.25/70.84|164.11/205.53|679577/682548|
|alternatives|104.43/110.58|29.56/25.33|34/34|93/93|81.21/92.55|197.75/208.68|467809/470740|
|comparisons|289.31/301.92|221.77/209.03|212/212|108/108|555.21/564.17|819.54/837.6|725327/728258|
|home|43.58/61.72|11.87/3.25|32/32|8/8|4.38/5.03|58.61/68.89|398010/401021|
|legal|33.69/34.08|18.84/13.05|30/30|5/5|6.57/3.29|57.42/49.66|442209/445220|
|disclosure|47.45/41.34|7.96/8.78|30/30|5/5|3.87/3.78|58.18/53.08|394983/394983|
|pair|107.65/128.58|30.68/32.07|44/44|44/44|63.73/57.81|189.61/205.66|2076512/2079483|

All matched SQL counts stayed equal. More response inspection and approximately 3 KB of inline interaction logic per new document can cost origin CPU. The public comparisons directory still peaked at 212 MiB. A HIT avoids one HTML origin execution. It does not eliminate tracking, protected writes or every asset request. The isolated Chrome harness observed zero initial refreshes and one shared refresh on simultaneous search and simulated Livewire activity at 390 and 1400 pixels. Total real-browser request counts are unverified.

At 40% eligible and 50% HIT, 20% of candidate HTML executions are avoided. At 80% and 90%, 72% are avoided. Multiply by HTML share for whole-account estimates, and CPU-weight each route for CPU savings. At ten times quota, reaching quota needs a 90% overall reduction. A bounded pilot cannot promise this.

Local checks include php tests/public_edge_checks.php, php tests/disclosure_edge_checks.php, php tests/logout_checks.php and bash tests/public_page_cache_matrix.sh. Use a clean local environment with no cached production configuration. FAQ concurrency tests require a disposable database. Config/route cache tests and page measurements used temporary paths. The operator script is separate and must never run in automated local tests.

