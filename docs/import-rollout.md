# Localio import rollout

## Before deployment

Use a staging copy with a separate database, private storage, cache prefix and cron. Keep provider calls disabled during tests. Back up the release and database and let existing import workers finish. Do not run two schedulers. The old ZIP runner could start a second worker during a mixed deployment.

Run the isolated checks from the project root with PHP CLI, pdo_sqlite and zip installed.

    php tests/import_resource_checks.php
    php tests/category_listing_checks.php

The standalone checks use temporary data only. The first uses real queue and database operations with a simulated ZIP result handler. It does not test the hosting provider or provider APIs.

## Release order

1. Upload only the new migration first. Review the SQL and apply that migration to the intended database. It creates two empty tables. Do not run a database reset or seeders.

       php artisan migrate --path=database/migrations/2026_12_21_120000_create_business_imports.php --pretend
       php artisan migrate --path=database/migrations/2026_12_21_120000_create_business_imports.php

2. Release the following files together with the earlier CPU changes. Keep the existing per-minute scheduler. The scheduler user and web user need access to the same storage/app directory and database. Regenerate cached configuration if used and clear compiled views.

       app/Console/Kernel.php
       app/Console/Commands/ProcessBatchResultZip.php
       app/Services/BusinessImportQueue.php
       app/Services/BatchZipImportService.php
       app/Http/Controllers/Admin/ContentGenerationController.php
       app/Helpers/helpers.php
       config/cache.php
       resources/views/Admin/content-generation/businesses.blade.php
       resources/views/Admin/content-generation/batch-jobs.blade.php

3. Check php artisan schedule:list for batch-results:process every minute and daily cleanup. A dedicated queue daemon is unnecessary. Keep CACHE_DRIVER=file, SESSION_DRIVER=file and QUEUE_CONNECTION=sync.
4. For the optional translation cache, confirm Memcached in the web PHP runtime and use a distinct CACHE_PREFIX per environment before enabling APP_DATA_CACHE_STORE=memcached (see [public data cache](public-data-cache.md)). Rebuild cached configuration if applicable. The default is off. Never flush the shared Memcached service.

## Staging acceptance

- At /admin-dashboard/content-generation/businesses verify single JSON, multi-row JSON, pasted JSONL, missing names, duplicate URLs, category mapping and existing-business updates. With 12 valid businesses, refresh after two or more scheduled runs. Verify owner, drafts, counts and no duplicates. Only the most recent five imports and ten skip examples per import are shown.
- Verify the pending count and Submit All with completed, processing and failed fields. Submit a small manual batch, download its JSON, and verify official URLs, content fields and counts.
- At /admin-dashboard/content-generation/batch-jobs use a known staging ZIP with more than ten files. Check progress after closing and reopening the tab, duplicate result handling, invalid entries and final counts. Check plain JSON result uploads separately.
- Let business and ZIP work coexist. Check storage/logs/batch_zip_import.log for alternating slices when both are pending. One run handles up to ten business rows or ten ZIP entries. The 15-second target is checked between units. A single expensive file or row can exceed it. CPU measures PHP process time for the slice, excluding database server and bootstrap costs. Idle runs do not emit a progress line.
- Edit a translation and verify a fresh request displays it in the correct language. Repeat with the optional cache disabled. Compare SiteGround CPU and executions across equivalent online hours, including hours without any imports.

## Failure and rollback

Business chunks commit independently. After three failed attempts the import is marked failed. Earlier committed records remain. Review the import ID and logs before re-uploading. Reconcile existing records before enabling updates. Completed and failed records and remaining payloads expire after seven days through daily cleanup. ZIP progress is checkpointed after each JSON entry and relies on existing result deduplication on crash recovery.

For a cache issue, set APP_DATA_CACHE_STORE=file and refresh cached configuration. For a worker issue, stop new uploads and pause this import command while investigating. Allow the running slice to finish, back up both import tables and storage/app/batch_zip_imports, and restore the previous files together. Keep the new tables until pending work has been reconciled. The old scheduler cannot process the new business queue and may process entire ZIP archives in one run. Rolling back application code does not undo committed business edits.
