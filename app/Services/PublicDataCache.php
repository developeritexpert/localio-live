<?php

namespace App\Services;

use Closure;
use Illuminate\Cache\MemcachedStore;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Only for rebuildable, non-personalized data. The default file store owns locks and expiry. */
final class PublicDataCache
{
    private const GENERATION = 'localio:editorial:v1';
    private const OFFLINE = 'localio.memcached.offline';

    public static function invalidateEditorial(): void
    {
        cache()->forget(self::GENERATION);
        if (app()->bound('request')) {
            request()->attributes->remove('localio.lookup.'.self::GENERATION);
        }
    }

    public static function editorial(string $key, int $seconds, Closure $load)
    {
        if (DB::transactionLevel() > 0) {
            return $load();
        }

        $generation = pageLookup(self::GENERATION, fn () => cache()->rememberForever(
            self::GENERATION, fn () => bin2hex(random_bytes(12))
        ));

        return self::remember("$generation:$key", $seconds, $load);
    }

    public static function remember(string $key, int $seconds, Closure $load)
    {
        $key = 'localio:data:v1:'.hash('sha256', $key);
        $memory = self::memory($key);
        if ($memory) {
            try {
                $entry = $memory->get($key);
                if ($entry !== null && $entry['until'] > now()->timestamp) {
                    return $entry['value'];
                }
                $store = $memory->getStore();
                if ($store instanceof MemcachedStore && !in_array($store->getMemcached()->getResultCode(),
                    [\Memcached::RES_SUCCESS, \Memcached::RES_NOTFOUND], true)) {
                    self::offline();
                    $memory = null;
                }
            } catch (Throwable $e) {
                self::offline();
                $memory = null;
            }
        }

        $entry = cache()->get($key);
        if ($entry === null) {
            $lock = cache()->lock($key.':fill', 10);
            if ($lock->get()) {
                try {
                    $entry = cache()->get($key);
                    if ($entry === null) {
                        $value = $load();
                        $entry = ['until' => now()->timestamp + $seconds, 'value' => $value];
                        cache()->put($key, $entry, $seconds);
                    }
                } finally {
                    $lock->release();
                }
            } else {
                // Wait briefly for the file copy, then serve this request without competing writes.
                for ($i = 0; $i < 10 && $entry === null; $i++) {
                    usleep(20000);
                    $entry = cache()->get($key);
                }
                if ($entry === null) {
                    return $load();
                }
            }
        }

        // A promotion must never restart a file entry's freshness window.
        $ttl = min(60, $entry['until'] - now()->timestamp);
        if ($memory && $ttl > 0) {
            try {
                if (strlen(serialize($entry)) <= 700 * 1024 && !$memory->put($key, $entry, $ttl)) {
                    self::offline();
                }
            } catch (Throwable $e) {
                self::offline();
            }
        }

        return $entry['value'];
    }

    private static function memory(string $key)
    {
        if (!app()->bound('config') || config('cache.app_data_store') !== 'memcached'
            || (app()->bound('request') && request()->attributes->get(self::OFFLINE))) {
            return null;
        }

        try {
            $memory = cache()->store('memcached');
            $store = $memory->getStore();
            if ($store instanceof MemcachedStore && strlen($store->getPrefix().$key) > 250) {
                return null;
            }
            return $memory;
        } catch (Throwable $e) {
            self::offline();
            return null;
        }
    }

    private static function offline(): void
    {
        if (app()->bound('request')) {
            request()->attributes->set(self::OFFLINE, true);
        }
    }
}
