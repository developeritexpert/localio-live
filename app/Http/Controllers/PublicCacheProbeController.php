<?php

namespace App\Http\Controllers;

use App\Services\PublicPageCachePolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PublicCacheProbeController
{
    public static function path(): ?string
    {
        $id = config('public_pages.probe_id');
        if (config('public_pages.probe_enabled') !== true || !is_string($id)
            || !preg_match('/\A[a-f0-9]{32}\z/', $id)) {
            return null;
        }

        return '/__localio-cache-check/'.$id;
    }

    public function __invoke(Request $request): Response
    {
        // Check again in case cached routes and configuration were rebuilt separately.
        $path = self::path();
        if (!$path || $request->getPathInfo() !== $path) {
            return response('', 404, ['Cache-Control' => 'private, no-store']);
        }

        // Never render a layout, session, identity, input or authentication result here.
        $public = PublicPageCachePolicy::anonymousHtmlRequest($request, $path);
        return response('<!doctype html><title>Cache check</title><p>'.bin2hex(random_bytes(16)).'</p>', 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => $public ? 'public, max-age=0, s-maxage=60' : 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
