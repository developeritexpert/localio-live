# Localio file-cache operations

## Deployment and rollback

The command is auto-discovered by the existing console kernel. The scheduled
event is opt-in. Keep CACHE_DRIVER and APP_DATA_CACHE_STORE unchanged.

1. Deploy the command, kernel and cache configuration together. Keep scheduling
   disabled for the first check. Use the normal release process to rebuild
   cached configuration if applicable. Do not run cache:clear or optimize:clear.
2. Verify the CLI and web processes share a local, writable, canonical
   storage/framework/cache/data directory dedicated to Laravel FileStore.
   The command rejects symlinked roots and custom paths. Verify the existing
   scheduler runs every minute. Check free inodes for the cursor and logs.
3. Run the following as the application user. Inspect the JSON and confirm
   no errors. A dry run leaves both entries and the saved position unchanged.

~~~sh
php artisan cache:prune-files --dry-run --scan=500 --delete=200 --seconds=1
php artisan cache:prune-files --scan=500 --delete=200 --seconds=1
~~~

4. Start with these settings after the small batch succeeds. Rebuild cached
   configuration with php artisan config:cache if normally used. Confirm
   php artisan schedule:list includes cache:prune-files. No additional cron.

~~~dotenv
FILE_CACHE_PRUNE_ENABLED=true
FILE_CACHE_PRUNE_SCAN=3000
FILE_CACHE_PRUNE_DELETE=1200
FILE_CACHE_PRUNE_SECONDS=2
~~~

5. Watch storage/logs/file-cache-prune.log and SiteGround CPU and inode counts.
   Include this log in existing log rotation. A busy lock skips a run. Errors,
   repeated missing output or lack of progress warrant investigation. Disable
   FILE_CACHE_PRUNE_ENABLED and refresh cached configuration to stop future
   batches. An in-flight batch will finish. Expired values regenerate on demand.

## Capacity and tuning

Each minute permits at most 3,000 matching files, 1,200 expired files and
1,024 hash buckets. The two-second budget is checked between buckets and
entries. Individual filesystem calls, sorting a single bucket, saving state
and booting Laravel can take longer. Overrides accept positive integers up to
50,000 scans, 20,000 expired files and 30 seconds. Dry runs also stop at the
expired-file limit. The next field reports the next bucket, wrapped marks
a completed pass. Files inserted behind the cursor wait until the next pass.

Theoretical daily ceilings are 4,320,000 scans and 1,728,000 deletions at
1,440 successful runs. At full deletion capacity 847,000 eligible files take
at least 706 minutes. File age alone does not establish eligibility. There
is no measured production creation rate in the repository.

Compare hourly inode changes with summed deleted and directories counts.
Approximate net growth before cleanup as the inode delta plus removals,
allowing for other site activity. During backlog recovery target measured
removals above that rate with 25% headroom. Confirm falling usage across a
full pass and stable usage after recovery. Start with 15 minutes of CPU
monitoring and compare equivalent traffic periods. cpu_ms covers the sweep
only when getrusage is available. Check host CPU including scheduler boot.
Avoid repeated recursive counts on a busy host.

If deletion consistently caps out and CPU permits, raise DELETE to 1800.
If scans cap out first, try SCAN=4500. Change one limit at a time. If
latency or CPU increases materially, halve the batch and use one second.
If most entries remain valid, investigate key creation and retention.
High permanent or active usage cannot be fixed by expiration cleanup.

## Safety and concurrency

Only lowercase SHA-1 filenames under matching two-level hash directories
qualify. The command reads 12 bytes under a nonblocking exclusive flock,
checks the ten-digit Unix expiry and a PHP serialization prefix, and never
unserializes values. It skips permanent 9999999999 entries, recent writes,
entries expired less than five minutes ago, busy files, symlinks and hard
links. The prefix is a format check, not full payload verification. File
locks share the store and use the same expiry format. Expired leases no
longer protect work that has outlived its configured lock timeout.

Scheduler overlap prevention is backed by a separate advisory lock on the
parent cache directory for manual and scheduled invocations. Requires Linux
local filesystem flock semantics. The cursor in framework/cache/.file-prune-cursor
under storage is replaced atomically. A crash can replay one batch. If the
cursor is corrupt, stop cleanup, inspect and archive only that cursor, then
resume from bucket 0000. Do not replace the cache tree during a sweep.

An inode and device recheck immediately before unlink narrows races. PHP
cannot atomically compare the open inode and unlink a pathname. Laravel
writers that already opened the old file before waiting on its lock can
write to an unlinked inode and lose that cache fill. A concurrent forget
and recreation in the final check-to-unlink window can also lose a new
entry. Noncooperating writers and hostile directory swaps are outside the
lock guarantee. Restrict filesystem write access to trusted application
processes. Use a quiescent maintenance window if zero lost writes is required.

Only use --empty-dirs with web, queue and scheduled writers stopped.
Laravel may check a directory before opening a file. Removing that directory
between those steps can break a write. The option uses nonrecursive rmdir
on empty hash directories older than five minutes in the current window.
Newly emptied directories wait for a later pass. Directory operations
are separately bounded by the bucket and time limits. Never remove the root.

## Static key audit

The hashed filenames do not identify the originating service. These are
candidates ranked by potential cardinality, not measured production shares.

| Source | Growth mechanism | Recommendation |
| --- | --- | --- |
| app/Models/Feature.php | feat_slug:v1 combines language, category and arbitrary slug hash. Misses last 600 seconds and hits 86400. Crawler variations can create distinct files. | First candidate for a dedicated Memcached-only lookup store, including negative results. Preserve miss protection and test outage DB load. |
| app/Livewire/CategoryPage.php | cat_popular_comp_v1 and cat_searchable_v3 vary by category, language and country. cat_avail_feats_v3 includes category ID lists. TTLs 120 to 300 seconds. | Consider small public ID lists and category metadata after measuring serialized size. |
| app/Services/AffiliatedBusinessService.php | Generation, category, language, country and limit multiply combinations. | Consider public results only. Keep invalidation generations authoritative. |
| app/Services/PublicDataCache.php and ContentTemplateService.php | Editorial invalidation rotates keys, leaving old templates and localized content until expiry. | Measure generation churn. Existing optional Memcached promotion still creates file copies and uses file fill locks. |
| PublicReferenceData, PublicHeaderData, TopRatedProduct and home page | Mostly bounded language and country combinations. | Lower inode priority. Memcached may help repeated reads. |
| AuthenticationController and API throttles | Per-identity and IP counters can grow with traffic. | Keep security counters, locks, sessions, generation keys and private data out of an evictable public-data migration. |

To attribute production writes, sample Laravel KeyWritten events in staging
or a bounded diagnostic window, aggregate by known key family only and
count distinct keys separately from updates. PublicDataCache hashes the
logical key before writing, so measure its callers before hashing. Avoid
logging raw keys, identities or one line per request. No store changes or
per-request instrumentation are part of this release.
