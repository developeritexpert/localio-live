# Localio public data cache

## Decision

Deploy in file mode first. The largest measured gain came from eager loading websites on alternatives. The new default-template cache reduces queries across unrelated URLs. Memcached is optional and did not consistently beat local file performance. A hit still runs PHP and Laravel. These changes alone cannot guarantee compliance with SiteGround execution or CPU limits.

## Runtime changes and freshness

| File | Change and scope | Expiry and invalidation |
| --- | --- | --- |
| config/cache.php | APP_DATA_CACHE_STORE defaults to file. Only the exact value memcached opts in. The old CONTENT_MEMCACHED flag is retired, including for dictionaries. Added short native client connect, poll, send and receive options when the extension is present. | Rebuild cached configuration on changes. |
| app/Services/PublicDataCache.php | Single read-through service for public lookup data. File remains the authoritative fallback, also in memory mode. | See below. |
| app/Helpers/helpers.php | Existing publicContentCache delegates to the service. PublicReferenceData still caches active languages, countries and country mappings by generation and language where applicable. Static dictionaries cache by generation and language before substitution. | Reference data 900 s, existing model hooks after commit. Dictionaries 21600 s, existing static text controller invalidation. |
| app/Services/ContentTemplateService.php | Cache active default template or absence by field, section and language. Keep business, category and explicit assignments ahead of defaults. Skip this new lookup cache for non-GET and admin-dashboard subpaths. | 120 s and editorial generation. |
| app/Providers/AppServiceProvider.php | Rotate a file-backed editorial generation on Eloquent saves and deletes for ContentTemplate, TopProductContent, CategoryPageContent, HeaderContent, FooterContent and LearnMoreContent. | After commit, including fallback languages. Skip editorial cache in transactions. |
| resources/views/user_layout/master.blade.php | Move shared logos, footer, navigation text and learn-more data only. Key includes language and country. | 600 s and editorial generation. |
| app/Http/Controllers/User/CategoryController.php | Cache all-categories images and localized page copy by language. | 60 s and editorial generation. |
| app/Livewire/CategoryPage.php | Reuse available feature names by sorted category set and language. The query has no country, user, sort or page predicate. | Existing 120 s TTL for pivot, business, feature and translation writes. |
| app/Livewire/TopRatedProduct.php | Move language-specific text, FAQs and page settings only. | 300 s and editorial generation. |
| app/Http/Controllers/User/ProductController.php | Same top-product settings key as Livewire. Eager load websites for both comparison result queries. | Settings 300 s, websites per request. |
| app/Livewire/BusinessAlternatives.php | Eager load websites once for affiliate checks in sorting. Preserve the model's all-country affiliate check and country-specific URL selection. | Per request only. |

Tests changed in tests/public_reference_checks.php, tests/faq_review_fallback_checks.php and tests/import_resource_checks.php to select the new store and account for the hashed key. New tests/public_data_cache_checks.php covers both simulated and native modes. docs/import-rollout.md now uses the new switch.

Keys use localio:data:v1 plus a SHA-256 digest of the full lookup key. The memory client skips keys over 250 bytes including the Laravel prefix and values over 700 KiB serialized. Large values stay on disk. A file-backed lock lasts 10 s. Contenders recheck the file every 20 ms for up to 200 ms, then may compute once without overwriting the winner. Slow fills can still duplicate work. A null result is wrapped like any other value. Memory promotion lasts at most 60 s and checks the original absolute deadline on reads. A failed memory read or write disables further attempts for that request. Database callbacks run outside memory exception handlers. A writable file store remains necessary. No global flush or cache tags.

Keep these separate:

- The default store owns login and OTP counters, API throttles, all nine scheduler mutexes, generation markers and other application state. InterestTracker keeps its explicit file and Redis behavior. No changes to sessions, CSRF, authorization, queues, HTML headers or vendor files.
- Category header data has explicit file invalidation. Feature slug mappings, settings, host-dependent searchable data, homepage graphs, top-rated filters and ranking queries stay on their existing paths. A local homepage file exceeded 4 MB. Eager loading adds memory proportional to website rows. Watch high-cardinality categories.
- No new shared result sets for reviews, business publication, comparisons, pagination, sort order, filters or authenticated state. Existing caches may still delay changes. Bulk SQL, imports and scheduled writes bypassing model events rely on the relevant TTL unless they invoke existing invalidators. For immediate freshness, call the matching invalidator after commit in future bulk writers. No new business or review write hooks. An existing logout path in AuthenticationController calls cache:clear and can evict file counters, locks and generation markers. Review separately before changing authentication.
- Expired file entries under old generation keys may accumulate. Monitor disk space and inodes. Avoid broad cleanup of live cache directories.

## Local results

WSL PHP 8.3, local MySQL in rolled-back PDO transactions, array sessions, loopback Memcached 1.6.14. Fresh PHP process per request. Kernel timing includes language setup and rendering, excludes bootstrap, browser and network. Console bootstrap differs from web-only composers. One cold application-cache sample and median of three warm samples. Database and OS buffers were not reset. The original baseline reused some file entries so only warm baseline numbers are comparable. Afterward each mode and route had its own verified file directory and prefix.

Each cell shows SQL count / cumulative SQL ms / kernel ms, rounded. Peak is warm PHP MiB before / file / memory. Hits count warm public-data cache hit events across both tiers in memory mode, not server-wide hit rates.

| Path | Before warm | File cold | File warm | Memory cold | Memory warm | Peak | Hits |
|---|---|---|---|---|---|---|---|
| /en-us | 8/13/110 | 44/43/199 | 8/6/100 | 44/42/210 | 8/6/110 | 54/54/54 | 5 |
| /en-us/seo | 62/144/289 | 90/167/415 | 52/119/283 | 90/163/409 | 52/119/284 | 60/60/58 | 16 |
| /en-us/categories | 56/174/1001 | 81/167/1115 | 54/135/963 | 81/160/1067 | 54/136/974 | 106/106/104 | 6 |
| /en-us/web-hosting/vps-hosting/ddr4-ram | 63/100/269 | 92/202/484 | 56/71/234 | 92/191/455 | 56/76/237 | 62/62/60 | 13 |
| /en-us/cardapio-ai | 116/93/274 | 141/103/377 | 107/67/235 | 141/116/389 | 107/70/241 | 62/62/60 | 14 |
| /en-us/gpu-hosting-comparison/trooper-vs-alphaxiv | 89/87/262 | 98/93/360 | 64/68/237 | 98/98/324 | 64/69/233 | 62/62/60 | 13 |
| /en-us/cardapio-ai/alternatives | 13128/4857/6098 | 118/156/468 | 88/123/345 | 118/150/460 | 88/138/380 | 62/58/56 | 10 |
| /en-us/top-rated | 30/93/233 | 85/244/926 | 30/93/224 | 85/250/892 | 30/96/227 | 62/62/60 | 9 |
| /en-sc/cardapio-ai/faqs | 115/65/161 | 137/80/231 | 106/59/154 | 137/77/228 | 106/67/166 | 34/34/32 | 13 |

All nine returned 200 and matched baseline normalized visible text and sampled title, canonical and JSON-LD hashes. Top-rated /2, ?maxPrice=10 and /seo produced different content under a shared cache and matched across modes. No browser, production load or sustained concurrency test. Small wall-time changes may be noise. Local shared reference SQL went from 5 cold to 0 warm, including a simulated outage. All-categories remains expensive. Profile CategorySidebar hydration and aggregation separately before changing ranking or publication logic.

## Local setup and checks

Use Ubuntu 22.04 in WSL, a local-only database and a development configuration. Never copy production credentials. The installed extension was for PHP 8.5 while the project CLI ran 8.3. The native checks used temporary matching modules. For a persistent local install review the package manager's proposed changes first. An existing local daemon was already on 11211. Leave it alone. Use a free, independent port with UDP disabled.

```sh
php -v
php8.3 --ri memcached
ss -lntup | grep -E '11211|11349'
# Only if missing on the development machine
sudo apt install php8.3-memcached memcached
# Start in a dedicated terminal as an ordinary user. Ctrl-C stops this instance.
memcached -l 127.0.0.1 -p 11349 -U 0 -m 48
```

In another WSL terminal verify the listener and run the standalone checks. No daemon is needed except for the last command. No changes to CI are needed.

```sh
ss -lntup | grep 11349
php8.3 --ri memcached
php8.3 tests/public_data_cache_checks.php
php8.3 tests/public_reference_checks.php
php8.3 tests/business_detail_checks.php
php8.3 tests/category_listing_checks.php
php8.3 tests/faq_review_fallback_checks.php
php8.3 tests/public_data_cache_checks.php --memcached
```

For manual browser testing only, use a separate local environment with MEMCACHED_HOST=127.0.0.1, MEMCACHED_PORT=11349, a unique local CACHE_PREFIX, APP_DATA_CACHE_STORE=memcached and verified local DB settings. Refresh local configuration if cached. Test the paths above via php8.3 artisan serve --host=127.0.0.1 and repeat with APP_DATA_CACHE_STORE=file and the disposable daemon stopped. Check real records on staging for language fallback, category navigation, template edits, ratings, pagination, login, OTP and private sessions. Avoid creating test records on production.

## Production deployment and rollback

1. Record SiteGround hourly CPU, executions, request mix, error rates, slow pages and remaining quota. Confirm writable file cache, sufficient disk space and the current values of the three global drivers. Verify the web PHP Memcached module in Site Tools PHP Manager for this site and PHP version. CLI alone is insufficient. Confirm the configured host, port and unique existing cache prefix. Do not change the global prefix to test this release.
2. Ship all runtime files together through the normal deployment. Leave APP_DATA_CACHE_STORE absent or set it to file. Keep CACHE_DRIVER=file, SESSION_DRIVER=file and QUEUE_CONNECTION=sync. No schema, dependency, cron or server changes. The existing workflow rebuilds configuration. After a later flag-only edit use php artisan config:cache. Do not use cache:clear or optimize:clear.
3. Verify settings and run a single short-lived write/read probe only against the approved SiteGround instance. It uses a random key and removes only that key.

```sh
php artisan tinker --execute='dump(config("cache.default"),config("cache.app_data_store"),config("session.driver"),config("queue.default"),extension_loaded("memcached"),config("cache.stores.memcached.servers"));'
php artisan schedule:list
php artisan tinker --execute='$s=cache()->store("memcached"); $k="localio:probe:".bin2hex(random_bytes(12)); try { dump($s->put($k,"ok",30),$s->get($k)==="ok"); } finally { $s->forget($k); }'
curl -sS -o /dev/null -w '%{http_code} %{time_total}\n' https://localio.com/en-us/cardapio-ai/alternatives
```

4. Verify the actual public URLs, navigation, two locales, authenticated views and form submissions. Check existing scheduler output without manually starting jobs. Compare like traffic periods in file mode. Only if the web extension, prefix and probe are verified, optionally trial APP_DATA_CACHE_STORE=memcached, rebuild configuration and repeat. Check real web cache activity through available host metrics. The service falls back silently, so successful pages alone do not prove memory hits. Compare CPU per 1000 requests, p95, 5xx, cache errors, evictions, file use and executions separately. Do not wait through a quota emergency. Escalate sustained traffic pressure to the hosting provider.
5. If memory mode regresses, set APP_DATA_CACHE_STORE=file, run php artisan config:cache and verify again. This retains the data optimizations. To undo a query or rendering regression, restore the prior runtime files as a unit using the release process, including the prior configuration and its original CONTENT_MEMCACHED setting. Rebuild config and refresh compiled views through the standard deployment. No global cache flush.

## Scheduled work reviewed separately

No scheduler or worker code changed. Keep the every-minute worker and its overlap protection for now. ProcessBatchResultZip already limits work and uses a shared import lock. BatchZipImportService scans imp_* directories and status files. BatchWorkQueue reads task manifests including completed tasks and potentially large ID arrays. BusinessImportQueue checks queued records. Zero completed ZIPs does not establish zero work or account for the historical CPU peak.

Measure idle and busy runtime, manifest count, queued-row lookup time, oldest pending job, lock skips and peak memory. Check that 03:45 cleanup removes only expired terminal work. If scanning dominates, separate pending manifests from history with crash recovery, and verify the queue query plan before considering indexes. Measure AI, moderation and translation polling together on the half hour, moderation and translation dispatch, case detection and 04:00 sitemap generation. Consider staggered work only if telemetry confirms contention. No frequency change recommended from the supplied logs alone.
