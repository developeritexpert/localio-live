<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Cache;
use App\Models\UserActivity;
use App\Models\UserInterest;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class InterestTracker
{
    public const REDIS_BACKOFF = 'activity:redis:unavailable';
    public const PENDING_DELETES = 'activity:redis:pending_deletes';
    private const BACKOFF_CONNECTION_SECONDS = 60;
    private const BACKOFF_MISSING_CLIENT_SECONDS = 300;
    private static bool $redisUnavailableInProcess = false;
    private $redis;

    public static function isRedisClientAvailable(): bool
    {
        $client = config('database.redis.client', 'phpredis');
        if ($client === 'phpredis') {
            return extension_loaded('redis') && class_exists(\Redis::class);
        }
        if ($client === 'predis') {
            return class_exists(\Predis\Client::class);
        }
        return false;
    }

    public static function isRedisUnavailableException(\Throwable $error): bool
    {
        if ($error instanceof \RedisException
            || $error instanceof \Predis\Connection\ConnectionException
            || $error instanceof \Predis\PredisException) {
            return true;
        }

        $msg = $error->getMessage();
        if ($error instanceof \Error && (
            str_contains($msg, 'Class "Redis" not found')
            || str_contains($msg, "Class 'Redis' not found")
            || str_contains($msg, 'Class "Predis\\')
            || str_contains($msg, 'Call to undefined method Redis')
            || str_contains($msg, 'Call to undefined function redis')
        )) {
            return true;
        }

        return str_contains($msg, 'getaddrinfo')
            || str_contains($msg, 'php_network_getaddresses')
            || str_contains($msg, 'Connection refused')
            || str_contains($msg, 'Connection timed out')
            || str_contains($msg, 'Operation timed out')
            || str_contains($msg, 'No such file or directory');
    }

    public static function canUseRedis(): bool
    {
        if (self::$redisUnavailableInProcess) {
            return false;
        }

        $local = Cache::store('file');
        if ($local->has(self::REDIS_BACKOFF)) {
            self::$redisUnavailableInProcess = true;
            return false;
        }

        if (!self::isRedisClientAvailable()) {
            self::tripRedisBackoff(null, 'configured Redis client is not installed', self::BACKOFF_MISSING_CLIENT_SECONDS);
            return false;
        }

        return true;
    }

    public static function tripRedisBackoff(?\Throwable $error = null, ?string $reason = null, ?int $seconds = null): void
    {
        self::$redisUnavailableInProcess = true;
        $isMissingClient = $reason !== null
            || ($error instanceof \Error && str_contains($error->getMessage(), 'not found'));
        $ttl = $seconds ?? ($isMissingClient ? self::BACKOFF_MISSING_CLIENT_SECONDS : self::BACKOFF_CONNECTION_SECONDS);

        $local = Cache::store('file');
        $alreadyBackedOff = $local->has(self::REDIS_BACKOFF);
        $local->put(self::REDIS_BACKOFF, true, $ttl);

        if (!$alreadyBackedOff) {
            Log::warning('Redis unavailable; pausing Redis operations for ' . $ttl . ' seconds.', [
                'client' => config('database.redis.client', 'phpredis'),
                'reason' => $reason ?? ($error ? get_class($error) : 'unknown'),
            ]);
        }
    }

    public static function resetBackoffState(): void
    {
        self::$redisUnavailableInProcess = false;
    }

    public static function queuePendingRedisDelete(string $redisKey): void
    {
        $local = Cache::store('file');
        $pending = $local->get(self::PENDING_DELETES, []);
        if (!is_array($pending)) {
            $pending = [];
        }
        $pending[$redisKey] = now()->timestamp;
        $local->forever(self::PENDING_DELETES, $pending);
    }

    public static function flushPendingRedisDeletes($redis): void
    {
        $local = Cache::store('file');
        $pending = $local->get(self::PENDING_DELETES);
        if (empty($pending) || !is_array($pending)) {
            return;
        }

        $keys = array_keys($pending);
        $redis->del($keys);
        $local->forget(self::PENDING_DELETES);
    }

    public static function scanKeys($redis, string $pattern, int $count = 100): array
    {
        $cursor = '0';
        $keys = [];
        $iterations = 0;
        do {
            $result = $redis->scan($cursor, ['MATCH' => $pattern, 'COUNT' => $count]);
            if (!is_array($result) || count($result) < 2) {
                break;
            }
            [$cursor, $batch] = $result;
            if (is_array($batch) && !empty($batch)) {
                foreach ($batch as $k) {
                    $keys[$k] = true;
                }
            }
            $iterations++;
        } while ((string) $cursor !== '0' && $cursor !== false && $iterations < 50);

        return array_keys($keys);
    }

    private function redis()
    {
        return $this->redis ??= Redis::connection();
    }

    /**
     * Main tracking method with proper duplicate prevention
     */
    public function trackActivity($userId, $sessionId, $activityData)
    {
        // Skip tracking for irrelevant activities
        if (!$this->shouldTrackActivity($activityData)) {
            return;
        }

        $activity = [
            'user_id' => $userId,
            'session_id' => $sessionId,
            'activity_type' => $activityData['type'],
            'product_id' => $activityData['product_id'] ?? null,
            'category_id' => $activityData['category_id'] ?? null,
            'business_id' => $activityData['business_id'] ?? null,
            'duration' => $activityData['duration'] ?? 0,
            'timestamp' => now()->timestamp,
            'metadata' => $activityData['metadata'] ?? []
        ];

        $driver = config('activity.driver', 'redis');
        if ($driver === 'mysql') {
            return (new MysqlActivityRecorder())->record($activity, $userId ? $this->calculateScores($activity) : []);
        }
        if ($driver !== 'redis') return false;

        // Keep backoff independent of Redis so unavailable Redis never causes per-request connection storms.
        if (!self::canUseRedis()) {
            return false;
        }

        try {
            $duplicate = $this->isDuplicateActivity($userId, $sessionId, $activityData);
        } catch (\Throwable $error) {
            if (!self::isRedisUnavailableException($error)) {
                throw $error;
            }
            self::tripRedisBackoff($error);
            return false;
        }
        if ($duplicate) {
            return;
        }

        $key = "user_activity:{$userId}:{$sessionId}";

        try {
            // Store in Redis for temporary tracking
            $redis = $this->redis();
            $redis->lpush($key, json_encode($activity));
            $redis->expire($key, 86400);
        } catch (\Throwable $error) {
            if (!self::isRedisUnavailableException($error)) {
                throw $error;
            }
            self::tripRedisBackoff($error);
            return false;
        }

        // Store in database
        UserActivity::create($activity);

        // Update interest scores (non-fatal if Redis drops mid-request after DB insert)
        try {
            $this->updateInterestScores($userId, $activity);
        } catch (\Throwable $error) {
            if (!self::isRedisUnavailableException($error)) {
                throw $error;
            }
            self::tripRedisBackoff($error);
        }

        return true;
    }

    private function shouldTrackActivity($activityData)
    {
        $hasProduct = !empty($activityData['product_id']);
        $hasBusiness = !empty($activityData['business_id']);
        $rawCategory = $activityData['category_id'] ?? null;
        $hasValidCategory = !empty($rawCategory) && strtolower(trim((string) $rawCategory)) !== 'all';

        // Must have at least one valid relevant ID
        if (!$hasProduct && !$hasBusiness && !$hasValidCategory) {
            return false;
        }

        // Don't track very short engagement times
        if (($activityData['type'] ?? null) === 'engagement' &&
            isset($activityData['duration']) &&
            $activityData['duration'] < 10) {
            return false;
        }

        return true;
    }

    private function isDuplicateActivity($userId, $sessionId, $activityData)
    {
        // Create unique activity signature
        $signature = md5(serialize([
            'user_id' => $userId,
            'session_id' => $sessionId,
            'type' => $activityData['type'],
            'product_id' => $activityData['product_id'] ?? null,
            'category_id' => $activityData['category_id'] ?? null,
            'business_id' => $activityData['business_id'] ?? null,
        ]));

        $duplicateKey = "activity_duplicate:{$signature}";
        
        // Reserve the existing five-minute window in one atomic Redis command.
        return !$this->redis()->set($duplicateKey, 1, 'EX', 300, 'NX');
    }

    private function updateInterestScores($userId, $activity)
    {
        if (!$userId) return;

        $scores = $this->calculateScores($activity);
        if (empty($scores)) {
            return;
        }

        $redis = $this->redis();
        // Ensure any deletions performed while Redis was down are purged before incrementing.
        self::flushPendingRedisDeletes($redis);
        $updated = false;
        foreach ($scores as $type => $items) {
            foreach ($items as $itemId => $score) {
                if (!is_numeric($score) || $score <= 0) {
                    continue;
                }

                $key = "user_interest:{$userId}:{$type}:{$itemId}";
                // Atomic increment avoids an extra GET round-trip per interest item.
                $redis->incrbyfloat($key, (float) $score);
                $redis->expire($key, 2592000); // 30 days
                $updated = true;
            }
        }

        if ($updated) {
            // Schedule sync job with delay to batch updates
            \App\Jobs\SyncUserInterests::dispatch($userId)->delay(now()->addMinutes(2));
        }
    }
    
    private function calculateScores($activity)
    {
        $scores = [];
        
        $weights = [
            'view' => 1,
            'click' => 2,
            'engagement' => 3,
            'wishlist' => 5,
            'purchase' => 10,
            'share' => 3
        ];

        $baseScore = $weights[$activity['activity_type']] ?? 1;

        // Engagement bonus
        if ($activity['activity_type'] === 'engagement' && $activity['duration'] > 0) {
            $engagementBonus = min($activity['duration'] / 60, 2); // Max 2x bonus
            $baseScore *= (1 + $engagementBonus);
            
            // High engagement ratio bonus
            if (isset($activity['metadata']['engagement_ratio']) && 
                $activity['metadata']['engagement_ratio'] > 0.5) {
                $baseScore *= 1.2;
            }
        }

        // Assign scores to different interest types
        if (!empty($activity['product_id'])) {
            $scores['product'][$activity['product_id']] = $baseScore;
        }
        if (!empty($activity['category_id'])) {
            $scores['category'][$activity['category_id']] = $baseScore * 0.7;
        }
        if (!empty($activity['business_id'])) {
            $scores['business'][$activity['business_id']] = $baseScore * 0.8;
        }

        return $scores;
    }

    public function getUserInterests($userId, $type = null, $limit = 20)
    {
        if (!$userId) return [];

        if (config('activity.driver', 'redis') === 'redis' && self::canUseRedis()) {
            try {
                $redis = $this->redis();
                self::flushPendingRedisDeletes($redis);
                $pattern = $type ? "user_interest:{$userId}:{$type}:*" : "user_interest:{$userId}:*:*";
                $keys = self::scanKeys($redis, $pattern);

                $interests = [];
                foreach ($keys as $key) {
                    $score = $redis->get($key);
                    if ($score > 0.5) { // Only meaningful scores
                        $parts = explode(':', $key);
                        if (count($parts) >= 4) {
                            $interests[] = [
                                'type' => $parts[2],
                                'id' => $parts[3],
                                'score' => (float) $score
                            ];
                        }
                    }
                }

                usort($interests, fn($a, $b) => $b['score'] <=> $a['score']);
                return array_slice($interests, 0, $limit);
            } catch (\Throwable $error) {
                if (!self::isRedisUnavailableException($error)) {
                    throw $error;
                }
                self::tripRedisBackoff($error);
            }
        }

        // Database fallback when Redis is unavailable so personalized deals keep working.
        return UserInterest::where('user_id', $userId)
            ->when($type, fn($q) => $q->where('interest_type', $type))
            ->where('score', '>', 0.5)
            ->orderByDesc('score')
            ->limit($limit)
            ->get(['interest_type', 'interest_id', 'score'])
            ->map(fn($row) => [
                'type' => $row->interest_type,
                'id' => (string) $row->interest_id,
                'score' => (float) $row->score,
            ])
            ->values()
            ->all();
    }

    /**
     * Clear Redis interest/activity data scoped strictly to a single user.
     */
    public function clearUserData($userId)
    {
        if (!$userId) {
            return ['No user specified', ['user_id' => $userId]];
        }

        if (config('activity.driver', 'redis') === 'redis' && self::canUseRedis()) {
            try {
                $redis = $this->redis();
                $patterns = [
                    "user_interest:{$userId}:*:*",
                    "user_activity:{$userId}:*",
                ];

                foreach ($patterns as $pattern) {
                    $keys = self::scanKeys($redis, $pattern);
                    if (!empty($keys)) {
                        $redis->del($keys);
                    }
                }
            } catch (\Throwable $error) {
                if (!self::isRedisUnavailableException($error)) {
                    throw $error;
                }
                self::tripRedisBackoff($error);
            }
        }

        return ['Cleared Redis data for user', ['user_id' => $userId]];
    }

    public function deleteSpecificDeal($userId, $dealId, $interestType)
    {
        $key = "user_interest:{$userId}:{$interestType}:{$dealId}";
        if (config('activity.driver', 'redis') === 'redis' && self::canUseRedis()) {
            try {
                $redis = $this->redis();
                $redis->del($key);
            } catch (\Throwable $error) {
                if (!self::isRedisUnavailableException($error)) {
                    throw $error;
                }
                self::tripRedisBackoff($error);
                self::queuePendingRedisDelete($key);
            }
        } elseif (config('activity.driver', 'redis') === 'redis') {
            // Queue tombstone so the deleted interest cannot reappear when Redis recovers.
            self::queuePendingRedisDelete($key);
        }

        return UserInterest::where('user_id', $userId)
            ->where('interest_id', $dealId)
            ->where('interest_type', $interestType)
            ->delete();
    }
    

    // Your existing deal methods remain the same...
    public function getPersonalizedDeals($interests, $userId, $limit = 20)
    {
        // Return empty if no interests provided - don't fall back to other deals
        if (empty($interests)) {
            return collect([]);
        }
    
        $productIds = [];
        $categoryIds = [];
        $businessIds = [];
    
        foreach ($interests as $interest) {
            switch ($interest['type']) {
                case 'product':
                    $productIds[] = $interest['id'];
                    break;
                case 'category':
                    $categoryIds[] = $interest['id'];
                    break;
                case 'business':
                    $businessIds[] = $interest['id'];
                    break;
            }
        }
    
        // Only proceed if we have at least one type of interest
        if (empty($productIds) && empty($categoryIds) && empty($businessIds)) {
            return collect([]);
        }
    
        $dealsQuery = \App\Models\ProductPrice::with([
                'product.businesses.reviews',
                'product.businesses.websites',
                'product.businesses.translations',
                'product.categories',
            ])
            ->whereNotNull('discount_price')
            ->where('discount_expiration_date', '>', now())
            ->where(function ($query) use ($productIds, $categoryIds, $businessIds) {
                $hasConditions = false;
                
                // Only add conditions if we have IDs for that type
                if (!empty($productIds)) {
                    $query->whereIn('product_id', $productIds);
                    $hasConditions = true;
                }
        
                if (!empty($categoryIds)) {
                    if ($hasConditions) {
                        $query->orWhereHas('product.categories', function ($q) use ($categoryIds) {
                            $q->whereIn('categories.id', $categoryIds);
                        });
                    } else {
                        $query->whereHas('product.categories', function ($q) use ($categoryIds) {
                            $q->whereIn('categories.id', $categoryIds);
                        });
                        $hasConditions = true;
                    }
                }
        
                if (!empty($businessIds)) {
                    if ($hasConditions) {
                        $query->orWhereHas('product.businesses', function ($q) use ($businessIds) {
                            $q->whereIn('businesses.id', $businessIds);
                        });
                    } else {
                        $query->whereHas('product.businesses', function ($q) use ($businessIds) {
                            $q->whereIn('businesses.id', $businessIds);
                        });
                    }
                }
            })
            ->orderByRaw('RAND()')
            ->limit($limit);
    
        $deals = $dealsQuery->get();
    
        // NO fallback deals - only return what matches user interests
        
        return $deals->map(function ($deal) {
            $product = $deal->product;
        
            return [
                'product_price_id' => $deal->id,
                'original_price' => $deal->price,
                'discounted_price' => $deal->discount_price,
                'currency' => $deal->currency,
                'discount_expiration_date' => $deal->discount_expiration_date,
                'product' => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'image' => $product->product_image,
                    'categories' => $product->categories->pluck('name')->toArray(),
                ],
                'businesses' => $product->businesses->map(function ($b) {
                    $websiteUrl = $b->websites->first()?->website_url;
                    
                    $reviews = $b->reviews;
                    $totalReviews = $reviews->count();
                    $averageRating = $totalReviews ? round($reviews->avg('rating'), 1) : null;
    
                    return [
                        'id' => $b->id,
                        'icon_id' => $b->icon_id,
                        'name' => $b->translations->first()?->name,
                        'description' =>$b->translations->first()?->description,
                        'logo' => $b->icon_id,
                        'link' => $websiteUrl 
                                    ?? $b->affiliate_link 
                                    ?? $b->permanent_url,
                        'reviews' => [
                            'count' => $totalReviews,
                            'average' => $averageRating,
                        ],
                    ];
                })->toArray(),
                'is_personalized' => true
            ];
        })->values();
    }
    

    // public function getFallbackDeals($limit)
    // {
    //     return \App\Models\ProductPrice::with(['product.business', 'product.category'])
    //         ->whereNotNull('discount_price')
    //         ->where('discount_expiration_date', '>', now())
    //         ->orderBy('discount_expiration_date')
    //         ->limit($limit)
    //         ->get();
    // }
}