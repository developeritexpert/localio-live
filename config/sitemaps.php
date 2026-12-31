<?php

return [
    'enabled' => env('SITEMAPS_ENABLED', false),
    'publish' => env('SITEMAPS_PUBLISH', false),
    'purge' => env('SITEMAPS_PURGE', false),
    'root' => storage_path('app/sitemaps'),
    'link' => public_path('sitemap-live'),
];
