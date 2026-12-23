<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use App\Models\Language;
use App\Services\InterestTracker;

class CacheLanguages extends Command
{
    protected $signature = 'cache:languages';
    protected $description = 'Store languages table data in Redis';

    public function handle()
    {
        if (!InterestTracker::canUseRedis()) {
            $this->warn('Redis is unavailable; skipping languages Redis cache.');
            return self::SUCCESS;
        }

        try {
            // Fetch data from the database
            $languages = Language::all();

            // Store in Redis as JSON
            Redis::set('laravel_database_languages', $languages->toJson());

            $this->info('Languages table data cached successfully in Redis.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            if (InterestTracker::isRedisUnavailableException($e)) {
                InterestTracker::tripRedisBackoff($e);
                $this->warn('Redis is unavailable; skipping languages Redis cache.');
                return self::SUCCESS;
            }
            throw $e;
        }
    }
}
