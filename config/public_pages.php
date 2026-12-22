<?php

return [
    // Diagnostics only. No application HTML is enabled for shared caching.
    'diagnostics' => env('PUBLIC_PAGE_CACHE_DIAGNOSTICS', false),
    'probe_enabled' => env('PUBLIC_PAGE_CACHE_PROBE_ENABLED', false),
    'probe_id' => env('PUBLIC_PAGE_CACHE_PROBE_ID', ''),
];
