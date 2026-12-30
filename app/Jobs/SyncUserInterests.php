<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Redis;
use App\Models\UserInterest;
use App\Services\InterestTracker;
use Illuminate\Support\Facades\Log;

class SyncUserInterests implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $userId;

    public function __construct($userId)
    {
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        if (config('activity.driver', 'redis') !== 'redis' || !InterestTracker::canUseRedis()) {
            return;
        }

        try {
            $redis = Redis::connection();
            // Purge interests deleted during a Redis outage before syncing back to MySQL.
            InterestTracker::flushPendingRedisDeletes($redis);
            $pattern = "user_interest:{$this->userId}:*:*";
            $keys = InterestTracker::scanKeys($redis, $pattern);

            if (empty($keys)) {
                return;
            }

            // Process in batches to avoid memory issues
            foreach (array_chunk($keys, 50) as $keyBatch) {
                foreach ($keyBatch as $key) {
                    try {
                        $this->processRedisKey($redis, $key);
                    } catch (\Throwable $e) {
                        if (InterestTracker::isRedisUnavailableException($e)) {
                            InterestTracker::tripRedisBackoff($e);
                            return;
                        }
                        Log::error('Error processing individual Redis key', [
                            'user_id' => $this->userId,
                            'key' => $key,
                            'error' => $e->getMessage()
                        ]);
                    }
                }
            }
        } catch (\Throwable $e) {
            if (InterestTracker::isRedisUnavailableException($e)) {
                InterestTracker::tripRedisBackoff($e);
                return;
            }
            Log::error('SyncUserInterests job failed', [
                'user_id' => $this->userId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            throw $e;
        }
    }

    private function processRedisKey($redis, $key)
    {
        $score = $redis->get($key);
        
        // Validate score
        if ($score === null || $score === false || $score === '' || !is_numeric($score)) {
            return 'skipped';
        }
        
        // Parse key
        $parts = explode(':', $key);
        if (count($parts) < 4) {
            return 'skipped';
        }
        
        $interestType = $parts[2];
        $interestId = $parts[3];
        $numericScore = floatval($score);
        
        // Skip very low scores
        if ($numericScore <= 0.1) {
            return 'skipped';
        }

        // Validate interest type and ID
        if (!in_array($interestType, ['product', 'category', 'business'])) {
            return 'skipped';
        }

        if (!is_numeric($interestId) || $interestId <= 0) {
            return 'skipped';
        }

        // Update or create user interest
        UserInterest::updateOrCreate(
            [
                'user_id' => $this->userId,
                'interest_type' => $interestType,
                'interest_id' => intval($interestId)
            ],
            [
                'score' => $numericScore,
                'last_updated' => now()
            ]
        );
        
        return 'processed';
    }

    /**
     * Handle job failure
     */
    public function failed(\Throwable $exception)
    {
        Log::error('SyncUserInterests job failed permanently', [
            'user_id' => $this->userId,
            'exception' => $exception->getMessage()
        ]);
    }
}