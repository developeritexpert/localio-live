<?php

namespace App\Http\Controllers;
use App\Services\InterestTracker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Language;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Session;

use Illuminate\Support\Facades\Crypt;



class ActivityController extends Controller
{
    //

    private $tracker;
   

    public function __construct(InterestTracker $tracker)
    {
        $this->tracker = $tracker;

    }

    private const TRACK_TOKEN_TTL_SECONDS = 86400; // 24 hours

    public static function signUserId(int $userId, ?int $expiresAt = null): string
    {
        $exp = $expiresAt ?? (now()->timestamp + self::TRACK_TOKEN_TTL_SECONDS);
        $sig = hash_hmac('sha256', "localio:track:{$userId}:{$exp}", (string) config('app.key'));
        return "{$exp}.{$sig}";
    }

    public static function verifySignedUserId(int $userId, string $token): bool
    {
        if (!str_contains($token, '.')) {
            return false;
        }
        [$expStr, $sig] = explode('.', $token, 2);
        if (!ctype_digit($expStr) || strlen($sig) !== 64) {
            return false;
        }
        $exp = (int) $expStr;
        if ($exp < now()->timestamp) {
            return false;
        }
        $expected = hash_hmac('sha256', "localio:track:{$userId}:{$exp}", (string) config('app.key'));
        return hash_equals($expected, $sig);
    }

    public function track(Request $request)
    {
        try {
            $validated = $request->validate([
                'user_id' => 'nullable|integer|min:1',
                'user_track_token' => 'nullable|string|max:96',
                'session_id' => 'required|string',
                'activity' => 'required|array',
                'activity.type' => 'required|string',
                'activity.product_id' => 'nullable|integer',
                'activity.category_id' => 'nullable|string',
                'activity.business_id' => 'nullable|integer',
                'activity.duration' => 'nullable|integer',
                'activity.metadata' => 'nullable|array'
            ]);

            $sanctumUser = Auth::guard('sanctum')->user();
            $requestedUserId = $validated['user_id'] ?? null;
            if ($sanctumUser) {
                $verifiedUserId = (int) $sanctumUser->id;
            } elseif ($requestedUserId !== null) {
                $token = (string) ($validated['user_track_token'] ?? '');
                if ($token === '' || !self::verifySignedUserId((int) $requestedUserId, $token)) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Unauthorized tracking user identity.',
                    ], 403);
                }
                $verifiedUserId = (int) $requestedUserId;
            } else {
                $verifiedUserId = null;
            }

            $activity = $validated['activity'];

            // Extract and decrypt lang_code from cookie
            $encrypted = Cookie::get('lang_code');
            $langCode = 'en-us'; // default
            
            if ($encrypted) {
                try {
                    $cookieVal = Crypt::decryptString($encrypted);
                    $langCode = str_contains($cookieVal, '|') ? explode('|', $cookieVal)[1] : $cookieVal;
                } catch (\Throwable $e) {
                    // fallback stays as 'en-us'
                }
            }
            
            // AppServiceProvider already loads active languages for HTTP requests.
            $language = app()->bound('languages') ? app('languages')->firstWhere('lang_code', $langCode) : null;
            $language ??= pageLanguage($langCode);
            $country = $language->name ?? 'Unknown';

            // Inject lang_code, lang_id, and country into metadata
            if (!isset($activity['metadata']) || !is_array($activity['metadata'])) {
                $activity['metadata'] = [];
            }
            $activity['metadata']['lang_code'] = $langCode;
            $activity['metadata']['lang_id'] = $language->id ?? null;
            $activity['metadata']['country'] = $country;

            $tracked = $this->tracker->trackActivity(
                $verifiedUserId,
                $validated['session_id'],
                $activity
            );

            if ($tracked === false) {
                return response()->json(['status' => 'error', 'message' => 'Tracking temporarily unavailable.']);
            }

            return response()->json(['status' => 'success']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid tracking payload.',
            ], 422);
        } catch (\Throwable $th) {
            \Log::error('Activity tracking failed', [
                'exception' => get_class($th),
                'message' => $th->getMessage(),
            ]);
            return response()->json(['status' => 'error', 'message' => 'Tracking temporarily unavailable.']);
        }
    }

    public function getPersonalizedDeals(Request $request)
    {
        $user = Auth::user();
    
        if (!$user) {
            return response()->json(['deals' => [], 'error' => 'User not authenticated'], 401);
        }
    
        $userId = $user->id;
    
        // Get user interests
        $interests = $this->tracker->getUserInterests($userId);
        
 
        
        // Get personalized deals based on interests
        $deals = $this->tracker->getPersonalizedDeals($interests, $userId);
    
        // Ensure deals are properly formatted
        $formattedDeals = collect($deals)->map(function ($deal) {
            // Check if deal is already formatted (has 'product_price_id' key)
            if (isset($deal['product_price_id'])) {
                return $deal; // Already formatted
            }
            
            // If not formatted, it's raw model data - format it
            $product = $deal->product ?? null;
            if (!$product) {
                return null; // Skip if no product
            }
    
            return [
                'product_price_id' => $deal->id,
                'original_price' => $deal->price,
                'discounted_price' => $deal->discount_price,
                'currency' => $deal->currency,
                'discount_expiration_date' => $deal->discount_expiration_date,
                'product' => [
                    'id' => $product->id,
                    'name' => $product->name ?? 'Unknown Product',
                    'image' => $product->product_image,
                    'categories' => $product->categories ? $product->categories->pluck('name')->toArray() : [],
                ],
                'businesses' => $product->businesses ? $product->businesses->map(function ($b) {
                    $websiteUrl = $b->websites->first()?->website_url;
                    $reviews = $b->reviews;
                    $totalReviews = $reviews->count();
                    $averageRating = $totalReviews ? round($reviews->avg('rating'), 1) : null;

                    return [
                        'id' => $b->id,
                        'icon_id' => $b->icon_id,
                        'name' => $b->translations->first()?->name ?? $b->name ?? 'Unknown Business',
                        'description' => $b->translations->first()?->description ?? null,
                        'logo' => $b->icon_id ? asset($b->icon_id) : null,
                        'link' => $websiteUrl ?? $b->affiliate_link ?? $b->permanent_url,
                        'reviews' => [
                            'count' => $totalReviews,
                            'average' => $averageRating,
                        ],
                    ];
                })->toArray() : [],

                'is_personalized' => !empty($interests)
            ];
        })->filter()->values(); // Remove null entries and reindex
    
        return response()->json([
            'success' => true,
            'deals' => $formattedDeals,
            'debug' => [
                'interests' => $interests,
                'user_id' => $userId,
                'total_deals' => $formattedDeals->count()
            ]
        ]);
    }


    public function deleteUserInterestDeal(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['deleted' => false, 'message' => 'User not authenticated.'], 401);
        }

        $validated = $request->validate([
            'deal_id' => 'required|integer|min:1',
            'interest_type' => 'required|in:product,category,business',
        ]);

        $deleted = $this->tracker->deleteSpecificDeal(
            $user->id,
            (int) $validated['deal_id'],
            $validated['interest_type']
        );

        return response()->json([
            'deleted' => (bool) $deleted,
            'message' => $deleted ? 'Deal removed successfully.' : 'Deal not found.'
        ]);
    }
    
}
