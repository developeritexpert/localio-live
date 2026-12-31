# Localio static sitemaps

The scheduler, generator and publication are off by default. Nothing in this procedure requires a new cron job, a queue worker, a database migration, a global cache purge or an origin security exception.

## Rollout after approval

1. Back up the existing public XML and the active release. Confirm no older scheduled generator or custom sitemap cron is running. Ship the release with the three flags below false. The previous XML remains in place but stops receiving synchronous updates. Keep this transition short. Preserve the production root .htaccess. The deployment archive excludes root .htaccess, storage, public sitemap XML and the live pointer.
2. Verify the actual scheduler PHP binary has PDO SQLite, XMLReader, getrusage, flock, symlink, link, rename and an effective 80 MiB CLI heap allowance. Verify MySQL accepts SET SESSION MAX_EXECUTION_TIME=350. Use a private local POSIX filesystem with working SQLite locking, hard links and atomic same-directory rename. The scheduler and web server must share the same files. Check space and inodes for two complete versions, a draft, retired links and a single scratch database with its journal. Do not put the SQLite file in public storage.
3. On a staging copy with the same SiteGround document root, verify public/.htaccess is honored for XML even when an old physical public/sitemap.xml exists. Test with the host's actual symlink and open_basedir restrictions. The web server must read the XML through public/sitemap-live without exposing storage/app/sitemaps or requiring a PHP handler. If NGINX intercepts the old file or the server rejects the link, leave publication off. Do not replace the production root rewrite or weaken security.
4. Use the existing environment/config refresh procedure with these initial build settings.

```dotenv
SITEMAPS_ENABLED=true
SITEMAPS_PUBLISH=false
SITEMAPS_PURGE=false
```

5. From the Laravel root run the following once and let the existing schedule advance the checkpoints. The status command inspects private state. The tick command advances one slice and is safe under the same lock.

```sh
php artisan sitemap:generate init
php artisan schedule:list
php artisan sitemap:generate status
```

6. When the phase is ready, inspect storage/app/sitemaps/<draft>/sitemap.xml and its children. Validate counts, localized URLs, the 5-review controls, missing translation controls, redirects and representative HTML with the production-equivalent routes. Check pending markers. Changes committed during preparation will be processed in a follow-up generation. Avoid switching during large imports. Check ongoing capacity against the expected write rate and freshness requirement.
7. Only with separate rollout approval, set SITEMAPS_PUBLISH=true and refresh config. The scheduler rechecks the draft, then atomically renames the local pointer. To use optional targeted Cloudflare purges, set SITEMAPS_PURGE=true before that switch and verify existing LOCALIO_CF_ZONE_ID and LOCALIO_CF_PURGE_TOKEN with zone cache purge permission. Keep it false if credentials or caching behavior are unverified. No cache rule changes are required by the application.
8. Compare the public index with the staged SHA-256 digest and fetch a child and an absent child. Check status, XML MIME, cookies, cache headers and absence of PHP execution in hosting logs. Repeat after TTL expiry. Inspect scheduler logs and status for pending work, rate limiting, or a paused worker. Confirm the public robots.txt already references only https://localio.com/sitemap.xml. After explicit approval submit only that index to Google and Bing.
9. Keep old numbered static files for legacy references until access logs and cache lifetime justify separate archival. Legacy files are never globbed into the new index or deleted by the generator.

## Failure and rollback

- Three consecutive failed ticks pause the worker. Inspect the application error and disk, runtime limits, permissions and database availability. Correct the cause and run `php artisan sitemap:generate resume`. An interrupted append is restarted at the last committed byte offset. Missing committed data or corruption needs recovery from a consistent backup. Never delete a live target directory.
- While enabled, run `php artisan sitemap:generate rollback` to pause and switch to the previous local snapshot. The first rollback falls back to the preserved public/sitemap.xml when no prior version exists. Check the index and its children. Invalidate only the exact changed XML URLs and central URL if shared caches require it. A cached index from a newer version can reference a file absent from a rollback target.
- To retain the rollback, keep the worker paused. To resume the newer release after verifying it, run `php artisan sitemap:generate restore` and then `php artisan sitemap:generate resume`. Disabling generation alone leaves the current pointer intact. Do not reactivate old synchronous observers or run two publishers.

## Boundaries

* One worker. Five-minute initial coalescing per source family. Successful Laravel SQL mutations queue after commit, including query-builder and pivot writes. Old/new slugs are covered by rescanning the affected family across applicable locales. Simple bound inserts and selected ID-based updates narrow the work to affected language IDs or businesses. Mixed scopes, more than 64 IDs, ambiguous SQL and changes affecting cross-language slug resolution fall back to a family scan. A single translation change can still require many chunks. Daily reconciliation probes source availability and rotates through up to five locale/family pairs. Direct external SQL, unusual raw SQL, disabled listeners or a crash between database commit and marker creation can wait for reconciliation. This is not a transactional outbox or a database snapshot.
* At most four 250-row source or XML chunks per invocation. Other phases handle at most 100 links per chunk and 100 garbage files per cleanup pass. Work admission stops at 340 ms process CPU, 2.4 seconds elapsed, 68 MiB PHP allocation or 21 logged application statements before the next operation. An overrun check before checkpointing rejects work at 490 ms CPU or 2.95 seconds. These are cooperative time controls. A blocking filesystem operation, SQL call, PHP startup or kernel scheduling cannot be preempted at an exact subsecond deadline. SQL LIMIT bounds returned candidates, not all rows examined. Measure CLI startup and host CPU separately from MySQL and scheduled dispatch.
* Temporary sorting and deduplication use one private SQLite file reused for each locale/family. The cap is 131072 SQLite pages (512 MiB at 4096 bytes/page) plus journal. Reserve at least 128 MiB free beyond expected usage. The locale safety check stops above 250 active locales. One central index supports up to 50000 files, about 500 million URLs only when all buckets fill completely. There is a warning from 40000 files, a working catalog cap of 100000 names including retired files, and a 50000000-byte uncompressed ceiling for each XML document. Never introduce a nested index.
* The switch is atomic for the local pointer only. Previously indexed removed children remain reachable for seven days from activation. Unchanged XML children reuse their prior inodes. The previous version survives cleanup. Origin Cache-Control requests shared TTLs of 300 seconds for the index and 3600 for children. Verify actual Cloudflare behavior. After activation the catalog is scanned in 250-name chunks, up to four chunks per tick. Up to 30 exact XML URLs are submitted per purge request with backoff on failure. Propagation, host cache overrides, old HTML, bypasses and multi-request consistency cannot be guaranteed.
* New records and locales use existing sources automatically. New route families need an eligibility definition and write dependencies. No HTTP calls to individual pages are made by the generator. The route and SQL checks cannot prove every request returns 200. Exact localized translations are required. Product details count translated approved reviews, reviews pages count all approved reviews. No review threshold is imposed on alternative or comparison listings. Only directly associated features are emitted. Comparison listings use the localized comparisons slug. No pair permutations or fallback translations are invented. Expert guide articles require an active article, active parent and exact published translations of both. The article route precedes generic feature routes. Deals use localized title and description keys. Top-rated category URLs require localized top-rated text and a published category slug that does not resolve to pagination or a fixed subpage. No generic updated_at or generated timestamp is used as lastmod. The HTML and hreflang code is untouched.

## SiteGround SSH preflight

Run from the Laravel project root with the same PHP binary used by the scheduler. These first checks are read-only. They do not boot Laravel, print cron entries, show origin addresses or load .env.

```sh
pwd
command -v php
php -v | head -1
php -r '
foreach (["pdo_sqlite","sqlite3","xmlreader","pdo_mysql"] as $e)
    echo $e," ",extension_loaded($e)?"yes":"no",PHP_EOL;
foreach (["flock","link","symlink","rename","getrusage","ini_set","disk_free_space","proc_open"] as $f)
    echo $f," ",function_exists($f)?"yes":"no",PHP_EOL;
echo "memory_limit ",ini_get("memory_limit"),PHP_EOL;
if (in_array("sqlite",PDO::getAvailableDrivers(),true))
    echo "SQLite ",(new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(),PHP_EOL;
'
df -h public storage/app
df -i public storage/app
stat -c '%d %A %n' public storage/app public/sitemap.xml
for d in public storage/app; do test -w "$d" && echo "$d writable"; done
test -r artisan && test -r vendor/autoload.php && echo "Laravel CLI files present"
crontab -l 2>/dev/null | grep -q 'schedule:run' && echo "Scheduler entry seen" || echo "Check Site Tools cron list"
grep -n 'sitemap:generate' app/Console/Kernel.php
grep -n 'sitemap' public/.htaccess
sha256sum public/sitemap.xml
curl -fsS --max-time 15 https://localio.com/sitemap.xml | sha256sum
curl -sSI --max-time 15 https://localio.com/sitemap.xml | grep -Ei '^(HTTP/|content-type:|cache-control:|cf-cache-status:|sg-captcha:|cf-mitigated:)'
```

PDO SQLite is required. The separate sqlite3 extension is optional. A missing shell cron entry may mean Site Tools manages cron. Check the existing every-minute job and its PHP version there. Check account quotas in Site Tools too. Shared filesystem free space can exceed the account allowance. Public curl can reach a cached response or a challenge. An identical hash alone cannot prove Apache delivery or absence of PHP. Never bypass a challenge. Check SiteGround origin access and PHP execution logs during a fresh probe.

### Temporary file test, staging only, after separate permission

This creates a private temporary directory, a hard link, a SQLite file and a short-lived public symlink. The staging document root must use the proposed public/.htaccess and must have no live pointer. Only probe XML is exposed. Run on a staging hostname you control. This test uses no production data. Replace the hostname first.

```sh
export STAGING_URL='https://your-staging-host.example'
(
set -eu
test ! -e public/sitemap-live && test ! -L public/sitemap-live
base=$(mktemp -d "$PWD/storage/app/sitemap-probe.XXXXXXXX")
probe="sitemap-probe-$(php -r 'echo bin2hex(random_bytes(8));').xml"
cleanup() {
  if [ "$(readlink public/sitemap-live || true)" = "$base/xml" ]; then unlink public/sitemap-live; fi
  if [ "$(readlink "$base/pointer" || true)" = "$base/xml" ]; then unlink "$base/pointer"; fi
  rm -f -- "$base/xml/$probe" "$base/source" "$base/check.sqlite"
  rmdir "$base/xml" "$base"
}
mkdir "$base/xml"
trap cleanup EXIT
chmod 755 "$base" "$base/xml"
printf '<probe>%s</probe>\n' "$probe" > "$base/source"
php -r '
$d=$argv[1];
$db=new PDO("sqlite:".$d."/check.sqlite");
$db->exec("create table probe(id integer)");
$db=null;
if (!link($d."/source",$d."/xml/".$argv[2]) ||
    !symlink($d."/xml",$d."/pointer") ||
    !rename($d."/pointer","public/sitemap-live")) exit(1);
' "$base" "$probe"
curl -fsS --max-time 15 "$STAGING_URL/$probe" | cmp - "$base/source"
echo "Probe contents matched"
)
```

The probe requires an idle staging publisher. Do not run it alongside activation. Confirm the request reached the staging origin with no PHP execution or session. If the host cannot confirm that, leave publication disabled.

### Laravel boot checks after the approved release

These commands boot the application and may write normal bootstrap logs or framework caches. They do not launch the scheduler or request generation.

```sh
php artisan schedule:list | grep -E 'sitemap:generate|batch-results:process'
php artisan list --raw | grep '^sitemap:generate'
```

The sitemap schedule should be absent with the generator disabled and present every minute after enabling. Never run schedule:run as a diagnostic because other due jobs can execute.
