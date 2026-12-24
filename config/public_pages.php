<?php

return [
    'disclosure' => env('PUBLIC_DISCLOSURE_EDGE', false),
    'zone' => env('LOCALIO_CF_ZONE_ID'),
    'purge_token' => env('LOCALIO_CF_PURGE_TOKEN'),
    'diagnostics' => env('PUBLIC_PAGE_CACHE_DIAGNOSTICS', false),
    'probe_enabled' => env('PUBLIC_PAGE_CACHE_PROBE_ENABLED', false),
    'probe_id' => env('PUBLIC_PAGE_CACHE_PROBE_ID', ''),
];
