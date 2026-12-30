<?php

$groups = [];
foreach ([
    'business', 'category', 'subcategory', 'feature', 'categories',
    'top', 'alternatives', 'comparisons', 'pair', 'home', 'legal',
    'business_faqs', 'reviews', 'discussions', 'static',
] as $type) {
    $key = 'PUBLIC_EDGE_'.strtoupper($type);
    $groups[$type] = ['enabled'=>env($key, false), 'paths'=>env($key.'_PATHS', '')];
}

return [
    'groups' => $groups,
    // Route groups still have their own switches. Disable to roll back to inventory-only fallback.
    'tag_purge' => env('PUBLIC_EDGE_TAG_PURGE', true),
    // Bypass preparation and synthetic validation only. Real HTML stays private.
    'siteground' => env('SITEGROUND_PUBLIC_HTML_CACHE', false),
    'ttl' => env('PUBLIC_EDGE_TTL', 60),
    // Optional overrides for reviewed, explicitly inventoried documents only.
    'document_ttls' => [
        'static' => env('PUBLIC_EDGE_STATIC_TTL'),
        'legal' => env('PUBLIC_EDGE_LEGAL_TTL'),
    ],
    'disclosure' => env('PUBLIC_DISCLOSURE_EDGE', false),
    'zone' => env('LOCALIO_CF_ZONE_ID'),
    'purge_token' => env('LOCALIO_CF_PURGE_TOKEN'),
    'diagnostics' => env('PUBLIC_PAGE_CACHE_DIAGNOSTICS', false),
    'probe_enabled' => env('PUBLIC_PAGE_CACHE_PROBE_ENABLED', false),
    'probe_id' => env('PUBLIC_PAGE_CACHE_PROBE_ID', ''),
];
