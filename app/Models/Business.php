<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Business extends Model
{
    use HasFactory;

    protected $hidden = ['admin_business_url'];

    // Older imports stored the submitted website only in permanent_url.
    public function adminWebsiteUrl(): ?string
    {
        foreach ([$this->admin_business_url, $this->permanent_url] as $value) {
            $url = trim((string) $value);
            if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
                return $url;
            }
        }

        return null;
    }

    protected $fillable = [
        'affiliate_partner',
        'meta_title',
        'status',
        'meta_description',
        'category_id',
        'permanent_url',
        'affiliate_link',
        'active_all_countries',
        'icon_id',
        'business_images',
        'screenshot_urls',
        'image_id',
        'year_found',
        'languages_supported',
        'created_by',
        'is_affiliate',
        'affiliate_priority',
        'primary_keywords',
        'secondary_keywords',
        'long_tail_keywords',
        'high_intent_keywords',
        'pro_cons_intro',
        'pro_cons_summary',
        'admin_rating',
        'screenshot_categories',
        'screenshot_display_category',
        'admin_business_url',
        'is_claimed',
        'website',
    ];
    protected $attributes = [
        'affiliate_priority' => 10,
    ];
    protected $casts = [
        'is_affiliate' => 'integer',
        'affiliate_priority' => 'integer',
        'admin_rating' => 'float',
        'business_images' => 'array',
        'screenshot_urls' => 'array',
        'screenshot_categories' => 'array',
    ];

    protected $table = 'businesses';
    protected $lang_code, $lang_id;

    // Many-to-Many Relationship with Countries
    public function countries()
    {
        return $this->belongsToMany(Country::class);
    }
    public function supportedLanguages()
    {
        return $this->belongsToMany(Language::class, 'business_languages')
            ->withTimestamps();
    }
    public function languages()
    {
        return $this->belongsToMany(Language::class, 'business_languages');
    }
    public function isAvailableInLanguage($langId)
    {
        return $this->languages()->where('language_id', $langId)->exists();
    }

    public function isAvailableInCountry($countryId)
    {
        return $this->countries()->where('country_id', $countryId)->exists();
    }
   // One-to-Many Relationship with BusinessTranslations
   public function translations()
   {
       return $this->hasMany(BusinessTranslation::class, 'business_id');
   }

    // One-to-Many Relationship with BusinessWebsites
    public function websites()
    {
        return $this->hasMany(BusinessWebsite::class);
    }
    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
    public function subCategories()
    {
        return $this->belongsToMany(Category::class, 'business_sub_category', 'business_id', 'category_id')
            ->whereNotNull('categories.parent_id');
    }
    public function products()
    {
        return $this->belongsToMany(Product::class, 'business_product');
    }
    public function reviews()
    {
        return $this->hasMany(Review::class, 'business_id');
    }
    public function wishlists()
    {
        return $this->hasMany(Wishlist::class);
    }
    public function pricingOptions()
    {
        return $this->belongsToMany(PricingOption::class, 'business_pricing_option');
    }
    public function features()
    {
        return $this->belongsToMany(Feature::class, 'business_feature');
    }

    public function offerProducts()
    {
        return $this->hasMany('App\\Models\\BusinessOfferProduct', 'business_id')->orderBy('sort_order', 'asc');
    }

    public function hasOfferPlans(): bool
    {
        return $this->offerProducts()->where('has_plans', true)->whereHas('plans')->exists();
    }
    public function proCons()
    {
        return $this->hasMany(BusinessProCon::class);
    }

    /**
     * Resolve category IDs allowed for pros & cons from a primary category ID.
     * Includes only the primary category and (when primary is a subcategory) its parent category.
     */
    public static function resolveAllowedProConCategoryIds(?int $primaryCategoryId): array
    {
        if (empty($primaryCategoryId)) {
            return [];
        }

        $category = Category::select(['id', 'parent_id'])->find((int) $primaryCategoryId);
        if (!$category) {
            return [(int) $primaryCategoryId];
        }

        return array_values(array_unique(array_filter([
            (int) $category->id,
            $category->parent_id ? (int) $category->parent_id : null,
        ])));
    }

    /**
     * Category IDs from which this business's pros & cons may come (primary category + its parent).
     * Secondary subcategories and unrelated parent categories are always excluded.
     */
    public function getAllowedProConCategoryIds(): array
    {
        if (empty($this->category_id)) {
            return [];
        }

        if ($this->relationLoaded('category') && $this->category) {
            return array_values(array_unique(array_filter([
                (int) $this->category->id,
                $this->category->parent_id ? (int) $this->category->parent_id : null,
            ])));
        }

        return self::resolveAllowedProConCategoryIds((int) $this->category_id);
    }

    /**
     * Return manual BusinessProCon items restricted to this business's primary/parent category.
     */
    public function getAllowedProCons(?string $type = null)
    {
        $allowedCatIds = $this->getAllowedProConCategoryIds();
        if (empty($allowedCatIds)) {
            return collect();
        }

        $this->loadMissing(['proCons.categoryProCon']);

        return $this->proCons->filter(function ($item) use ($allowedCatIds, $type) {
            if ($type !== null && $item->type !== $type) {
                return false;
            }
            if (!$item->categoryProCon || !(bool) $item->categoryProCon->status) {
                return false;
            }
            return in_array((int) $item->categoryProCon->category_id, $allowedCatIds, true);
        })->sortByDesc(fn($item) => $item->weight ?? 5)->values();
    }

    /**
     * Aggregated user-submitted pros & cons from published/active reviews restricted to allowed categories.
     */
    public function getAggregatedReviewProCons()
    {
        $allowedCatIds = $this->getAllowedProConCategoryIds();
        if (empty($allowedCatIds)) {
            return collect();
        }

        return \Illuminate\Support\Facades\DB::table('review_pro_cons')
            ->join('reviews', 'review_pro_cons.review_id', '=', 'reviews.id')
            ->join('category_pro_cons', 'review_pro_cons.category_pro_con_id', '=', 'category_pro_cons.id')
            ->where('reviews.business_id', $this->id)
            ->whereIn('reviews.status', ['published', 'active'])
            ->where('category_pro_cons.status', 1)
            ->whereIn('category_pro_cons.category_id', $allowedCatIds)
            ->select(
                'category_pro_cons.id',
                'category_pro_cons.type',
                'category_pro_cons.text',
                'category_pro_cons.description',
                \Illuminate\Support\Facades\DB::raw('COUNT(review_pro_cons.review_id) as review_count'),
                \Illuminate\Support\Facades\DB::raw('COUNT(review_pro_cons.review_id) as reviews_count')
            )
            ->groupBy('category_pro_cons.id', 'category_pro_cons.type', 'category_pro_cons.text', 'category_pro_cons.description')
            ->orderByDesc('review_count')
            ->get();
    }

    /**
     * Resolve display pros & cons respecting the 10-review threshold, primary/parent category
     * restriction, and the rule that displayed cons can never exceed displayed pros (0 pros => 0 cons).
     *
     * @return array{pros: \Illuminate\Support\Collection, cons: \Illuminate\Support\Collection, aggregated: \Illuminate\Support\Collection}
     */
    public function resolveDisplayProsCons(?int $approvedReviewCount = null, bool $includeFallbackReviewCount = false): array
    {
        $reviewCount = $approvedReviewCount ?? (int) $this->approved_reviews_count;

        $mapManual = function ($items, ?int $fallbackCount = null) {
            return $items->map(function ($item) use ($fallbackCount) {
                $obj = (object) [
                    'id'          => $item->id,
                    'type'        => $item->type,
                    'text'        => $item->text,
                    'description' => !empty($item->description) ? $item->description : optional($item->categoryProCon)->description,
                    'weight'      => $item->weight ?? 5,
                ];
                if ($fallbackCount !== null) {
                    $obj->review_count = $fallbackCount;
                    $obj->reviews_count = $fallbackCount;
                }
                return $obj;
            })->values();
        };

        $capCons = function ($pros, $cons) {
            $proCount = $pros->count();
            return $proCount > 0 ? $cons->take($proCount)->values() : collect();
        };

        if ($reviewCount < 10) {
            $pros = $mapManual($this->getAllowedProCons('pro'));
            $cons = $pros->isNotEmpty()
                ? $capCons($pros, $mapManual($this->getAllowedProCons('con')))
                : collect();

            return [
                'pros'       => $pros,
                'cons'       => $cons,
                'aggregated' => collect(),
            ];
        }

        $aggregated = $this->getAggregatedReviewProCons();
        $pros = $aggregated->where('type', 'pro')->values();
        $cons = $aggregated->where('type', 'con')->values();

        if ($aggregated->isEmpty()) {
            $fallbackCount = $includeFallbackReviewCount ? 1 : null;
            $allowedPros = $this->getAllowedProCons('pro');
            if ($allowedPros->isNotEmpty()) {
                $pros = $mapManual($allowedPros, $fallbackCount);
                $cons = $mapManual($this->getAllowedProCons('con'), $fallbackCount);
            } else {
                $pros = collect();
                $cons = collect();
            }
        }

        return [
            'pros'       => $pros,
            'cons'       => $capCons($pros, $cons),
            'aggregated' => $aggregated,
        ];
    }
    public function offerings()
    {
        return $this->hasMany(BusinessOffering::class);
    }
    public function limitedFeatures()
{
    return $this->features()->limit(4);
}

    public function categoryTopic(){
        return $this->belongsToMany(BusinessCategoryTopic::class);
    }

    // In Business.php
    public function getCategoryTopicsAttribute()
    {
        return $this->category?->categoryTopics;
    }

    // In Business.php
    public function topicDescriptions()
    {
        return $this->hasMany(BusinessTopicDescription::class);
    }


    public function getEffectiveWebsiteUrl($countryId = null)
    {
        $countryId = $countryId ?: (function_exists('getCurrentCountry') ? getCurrentCountry() : null);

        if ($countryId) {
            $countryWebsite = $this->relationLoaded('websites')
                ? $this->websites->firstWhere('country_id', $countryId)
                : $this->websites()->where('country_id', $countryId)->first();

            if ($countryWebsite) {
                // If country explicitly has affiliate disabled (0), it is non-affiliated for this country
                if (isset($countryWebsite->is_affiliate) && !$countryWebsite->is_affiliate) {
                    return null;
                }
                if (!empty($countryWebsite->website_url)) {
                    return $countryWebsite->website_url;
                }
            }
        }

        if ($this->is_affiliate || !empty($this->affiliate_link)) {
            return $this->affiliate_link ?: $this->permanent_url;
        }

        return $this->permanent_url ?: $this->affiliate_link;
    }

    public function getTrackedUrl($locale = null)
    {
        $loc = $locale ?: (session('lang_code') ?: (request()->route('locale') ?: (request()->segment(1) ?: 'en-us')));

        $countryId = null;
        if (function_exists('getCurrentCountry')) {
            $countryId = getCurrentCountry();
        }

        $targetUrl = $this->getEffectiveWebsiteUrl($countryId);
        if (!$targetUrl) {
            return null;
        }

        $slug = $this->translation->slug ?? ($this->translations->first()->slug ?? \Illuminate\Support\Str::slug($this->name));

        return url('/' . strtolower($loc) . '/go/' . $slug);
    }

    public function isAffiliatedForCountry($countryId = null)
    {
        $countryId = $countryId ?: (function_exists('getCurrentCountry') ? getCurrentCountry() : null);

        if ($countryId) {
            $countryWebsite = $this->relationLoaded('websites')
                ? $this->websites->firstWhere('country_id', $countryId)
                : $this->websites()->where('country_id', $countryId)->first();

            if ($countryWebsite) {
                return !empty($countryWebsite->is_affiliate);
            }
        }

        return !empty($this->is_affiliate) || !empty($this->affiliate_link);
    }


    public function faqs()
    {
        return $this->hasMany(BusinessFaq::class,'business_id')->active()->ordered();
    }
    public function discussions()
    {
        return $this->hasMany(BusinessDiscussion::class, 'business_id')
        ->where('status', 'active')
        ->orderBy('is_pinned', 'desc')
        ->latest();
    }

    public function faqCategories()
    {
        return $this->hasMany(BusinessFaqCategory::class, 'business_id')->active()->ordered();
    }

    public function allFaqs()
    {
        return $this->hasMany(BusinessFaq::class)->ordered();
    }

    public function user()
    {
        return $this->hasOne(User::class, 'business_id');
    }

    public function integration()
    {
        return $this->hasOne(BusinessIntegration::class);
    }

    public function usps()
    {
        return $this->hasMany(BusinessUsp::class)->orderBy('sort_order');
    }

    public function getIsAffiliateAttribute($value)
    {
        if (!empty($value)) {
            return 1;
        }
        if (!empty($this->affiliate_link)) {
            return 1;
        }
        if ($this->relationLoaded('websites')) {
            return $this->websites->contains(fn ($w) => (int) $w->is_affiliate === 1) ? 1 : 0;
        }
        if ($this->exists && method_exists($this, 'websites') && $this->websites()->where('is_affiliate', 1)->exists()) {
            return 1;
        }
        return 0;
    }

    public function isAffiliated()
    {
        return (bool) $this->is_affiliate;
    }

    /**
     * Get active (approved) user reviews count.
     */
    public function getApprovedReviewsCountAttribute()
    {
        if (isset($this->attributes['approved_reviews_count'])) {
            return (int) $this->attributes['approved_reviews_count'];
        }
        if (isset($this->attributes['active_reviews_count'])) {
            return (int) $this->attributes['active_reviews_count'];
        }
        if ($this->relationLoaded('reviews')) {
            return $this->reviews->whereIn('status', ['published', 'active'])->count();
        }
        return $this->reviews()->whereIn('status', ['published', 'active'])->count();
    }

    /**
     * Get active (approved) user reviews average rating.
     */
    public function getApprovedUserRatingAttribute()
    {
        $approvedReviews = $this->relationLoaded('reviews')
            ? $this->reviews->whereIn('status', ['published', 'active'])
            : $this->reviews()->whereIn('status', ['published', 'active']);
        return $approvedReviews->count() > 0 ? round($approvedReviews->avg('rating'), 1) : null;
    }



    /**
     * Get effective business display rating.
     * When business has >= 10 reviews: uses user reviews average.
     * When business has < 10 reviews: uses admin_rating if set, otherwise null.
     */
    public function getDisplayRatingAttribute(): ?float
    {
        $approvedCount = $this->approved_reviews_count;
        if ($approvedCount >= 10) {
            if (array_key_exists('avg_rating', $this->attributes) && $this->attributes['avg_rating'] !== null) {
                return round((float) $this->attributes['avg_rating'], 1);
            }
            if (array_key_exists('average_rating', $this->attributes) && $this->attributes['average_rating'] !== null) {
                return round((float) $this->attributes['average_rating'], 1);
            }
            $avg = $this->relationLoaded('reviews')
                ? $this->reviews->whereIn('status', ['published', 'active'])->avg('rating')
                : $this->reviews()->whereIn('status', ['published', 'active'])->avg('rating');
            return $avg !== null ? round((float) $avg, 1) : null;
        }
        if ($this->admin_rating !== null && (float)$this->admin_rating > 0) {
            return round((float)$this->admin_rating, 1);
        }
        return null;
    }

    /**
     * Numeric rating metric used for sorting so unrated businesses always rank after rated ones.
     */
    public function resolveSortRating(): float
    {
        $rating = $this->display_rating;
        return ($rating !== null && $rating > 0) ? (float) $rating : -1.0;
    }

    /**
     * Apply the minimum rating filter using the 10-review / admin_rating display rule.
     */
    public static function applyDisplayRatingFilter($query, float $minRating)
    {
        return $query->where(function ($q) use ($minRating) {
            $q->where(function ($subQ) use ($minRating) {
                $subQ->whereHas('reviews', function ($rq) {
                    $rq->whereIn('status', ['published', 'active']);
                }, '>=', 10)
                ->whereHas('reviews', function ($rq) use ($minRating) {
                    $rq->select('business_id')
                        ->whereIn('status', ['published', 'active'])
                        ->groupBy('business_id')
                        ->havingRaw('AVG(rating) >= ?', [$minRating]);
                });
            })->orWhere(function ($adminQ) use ($minRating) {
                $adminQ->has('reviews', '<', 10, 'and', function ($rq) {
                    $rq->whereIn('status', ['published', 'active']);
                })
                ->whereNotNull('admin_rating')
                ->where('admin_rating', '>=', $minRating);
            });
        });
    }

    /**
     * Limit query to businesses that have a visible rating (display_rating > 0):
     * either admin_rating > 0 or >= 10 published/active reviews with AVG(rating) > 0.
     * Uses a cached ID list for the 10+ reviews branch to avoid per-row correlated subqueries.
     */
    public function scopeHasDisplayRating($query)
    {
        $reviewRatedIds = \Illuminate\Support\Facades\Cache::remember('biz_ids_10_plus_reviews_v1', 300, function () {
            return \Illuminate\Support\Facades\DB::table('reviews')
                ->whereIn('status', ['published', 'active'])
                ->groupBy('business_id')
                ->havingRaw('COUNT(*) >= 10 AND AVG(rating) > 0')
                ->pluck('business_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        });

        return $query->where(function ($q) use ($reviewRatedIds) {
            if (!empty($reviewRatedIds)) {
                $q->where('businesses.admin_rating', '>', 0)
                  ->orWhereIntegerInRaw('businesses.id', $reviewRatedIds);
            } else {
                $q->where('businesses.admin_rating', '>', 0);
            }
        });
    }

    /**
     * Whether rating stars and number should be shown.
     */
    public function getShouldShowRatingAttribute(): bool
    {
        return $this->display_rating !== null && (float)$this->display_rating > 0;
    }

    /**
     * Whether review count (e.g. (5)) should be shown.
     * Never shown when approved reviews < 10.
     */
    public function getShouldShowReviewCountAttribute(): bool
    {
        return $this->approved_reviews_count >= 10;
    }

    /**
     * Whether detailed user ratings (criteria bars & recommend %) should be shown.
     * Never shown when approved reviews < 10.
     */
    public function getShouldShowDetailedRatingsAttribute(): bool
    {
        return $this->approved_reviews_count >= 10;
    }

    /**
     * Check if business has an uploaded custom logo.
     */
    public function hasLogo()
    {
        $raw = $this->attributes['icon_id'] ?? null;
        if (empty($raw)) {
            return false;
        }
        $defaults = [
            'front/img/default_business_logo.svg',
            'front/img/logo.svg',
            'front/img/default.png',
            'images/default.png',
            'front/img/top-rate-img2.svg',
            'front/img/big-asana.png',
            'front/img/sftare-img1.svg',
            'front/img/poplr-zero.svg',
            'front/img/lyt-rd-grey.svg',
            'front/img/slider1_img.svg',
            'front/img/slider2_img.svg',
            'front/img/slider3_img.svg',
            'business_icon/1746103824_3H8UUe4f7h.png',
            'business_icon/1746103787_c7J7kSWbJN.png',
            'business_icon/1746103760_rpmXVNYcF2.png',
            'business_icon/1746103678_aBqoscEoLL.png',
            'business_icon/1748244192_NT3NodH2Zg.png',
        ];
        return !in_array($raw, $defaults, true);
    }

    public function getHasLogoAttribute()
    {
        return $this->hasLogo();
    }

    /**
     * Get first initial of the business name in uppercase.
     */
    public function getInitialAttribute()
    {
        $name = '';
        if ($this->relationLoaded('translations') && $this->translations->isNotEmpty()) {
            $name = $this->translations->first()->name ?? '';
        } elseif (method_exists($this, 'translations') && $this->translations()->exists()) {
            $name = $this->translations()->first()?->name ?? '';
        }
        if (empty($name) && !empty($this->name)) {
            $name = $this->name;
        }
        $name = trim($name);
        return $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : 'B';
    }

    /**
     * Get business icon/logo with fallback to null if not set.
     */
    public function getIconIdAttribute($value)
    {
        if (!empty($value) && !in_array($value, [
            'front/img/default_business_logo.svg',
            'front/img/logo.svg',
            'front/img/default.png',
            'images/default.png',
            'front/img/top-rate-img2.svg',
            'front/img/big-asana.png',
            'front/img/sftare-img1.svg',
            'front/img/poplr-zero.svg',
            'front/img/lyt-rd-grey.svg',
            'front/img/slider1_img.svg',
            'front/img/slider2_img.svg',
            'front/img/slider3_img.svg',
            'business_icon/1746103824_3H8UUe4f7h.png',
            'business_icon/1746103787_c7J7kSWbJN.png',
            'business_icon/1746103760_rpmXVNYcF2.png',
            'business_icon/1746103678_aBqoscEoLL.png',
            'business_icon/1748244192_NT3NodH2Zg.png',
        ], true)) {
            return $value;
        }
        return null;
    }

    /**
     * Check if business has approved user reviews (for showing detailed rating bars).
     */
    public function getHasUserReviewsAttribute()
    {
        return $this->approved_reviews_count >= 10;
    }


    /**
     * Resolve Option 3 and Option 4 labels for the "At a glance" box.
     * Checks subcategory first (overwriting parent), then falls back to parent category.
     */
    public function getGlanceLabels(?int $langId = null): array
    {
        $langId = $langId ?? (function_exists('getCurrentLanguageID') ? getCurrentLanguageID() : 1);
        $option3 = null;
        $option4 = null;

        // 1. Check primary category or subcategory
        $primaryCat = $this->relationLoaded('category') ? $this->category : ($this->category_id ? \App\Models\Category::find($this->category_id) : null);

        // 2. Check attached subcategories
        $subCategories = $this->relationLoaded('subCategories') ? $this->subCategories : $this->subCategories()->get();

        // Priority 1: If primary category is a subcategory, check it first
        if ($primaryCat && $primaryCat->parent_id) {
            $labels = $primaryCat->getGlanceLabels($langId);
            $option3 = $labels['option_3'];
            $option4 = $labels['option_4'];
        }

        // Priority 2: Check attached subcategories that belong to primary category (child subcategories)
        if (($option3 === null || $option4 === null) && $primaryCat && $subCategories->isNotEmpty()) {
            foreach ($subCategories as $subCat) {
                if ((int)$subCat->parent_id === (int)$primaryCat->id) {
                    $subLabels = $subCat->getGlanceLabels($langId);
                    if ($option3 === null && !empty($subLabels['option_3'])) {
                        $option3 = $subLabels['option_3'];
                    }
                    if ($option4 === null && !empty($subLabels['option_4'])) {
                        $option4 = $subLabels['option_4'];
                    }
                    if ($option3 !== null && $option4 !== null) break;
                }
            }
        }

        // Priority 3: Primary category itself (e.g. Web hosting or Website builders)
        if (($option3 === null || $option4 === null) && $primaryCat) {
            $parentLabels = $primaryCat->getGlanceLabels($langId);
            if ($option3 === null && !empty($parentLabels['option_3'])) {
                $option3 = $parentLabels['option_3'];
            }
            if ($option4 === null && !empty($parentLabels['option_4'])) {
                $option4 = $parentLabels['option_4'];
            }
        }

        // Priority 4: Any other attached subcategories (last resort fallback)
        if (($option3 === null || $option4 === null) && $subCategories->isNotEmpty()) {
            foreach ($subCategories as $subCat) {
                $subLabels = $subCat->getGlanceLabels($langId);
                if ($option3 === null && !empty($subLabels['option_3'])) {
                    $option3 = $subLabels['option_3'];
                }
                if ($option4 === null && !empty($subLabels['option_4'])) {
                    $option4 = $subLabels['option_4'];
                }
                if ($option3 !== null && $option4 !== null) break;
            }
        }

        return [
            'option_3' => $option3 ?: null,
            'option_4' => $option4 ?: null,
        ];
    }

    /**
     * Business Claiming & Team Management Relationships
     */
    public function claims()
    {
        return $this->hasMany(BusinessClaim::class);
    }

    public function members()
    {
        return $this->hasMany(BusinessMember::class);
    }

    public function activeMembers()
    {
        return $this->hasMany(BusinessMember::class)->where('status', BusinessMember::STATUS_ACTIVE);
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'business_members')
            ->withPivot(['role', 'job_title', 'work_email', 'permissions', 'status'])
            ->withTimestamps();
    }

    public function reviewReplies()
    {
        return $this->hasMany(BusinessReviewReply::class);
    }

    public function correctionRequests()
    {
        return $this->hasMany(BusinessCorrectionRequest::class);
    }

    public function reviewInvitations()
    {
        return $this->hasMany(BusinessReviewInvitation::class);
    }

    /**
     * Resolve the normalized domain of this business for email domain validation.
     * E.g. "https://www.bluehost.com/special" -> "bluehost.com"
     */
    public function getWebsiteDomainAttribute(): string
    {
        $candidate = trim((string)($this->website ?: ($this->permanent_url ?: ($this->affiliate_link ?: ''))));

        if (empty($candidate)) {
            // Check screenshot_urls if available
            if (!empty($this->screenshot_urls) && is_array($this->screenshot_urls)) {
                $candidate = trim((string)$this->screenshot_urls[0]);
            }
        }

        if (empty($candidate)) {
            return '';
        }

        if (!preg_match('#^https?://#i', $candidate)) {
            $candidate = 'https://' . $candidate;
        }

        $host = parse_url($candidate, PHP_URL_HOST);
        if (!$host) {
            return '';
        }

        // Lowercase and strip leading 'www.'
        $host = strtolower(trim($host));
        return preg_replace('/^www\./', '', $host);
    }

    /**
     * Check if a given email's domain matches this business.
     * e.g. "john@bluehost.com" matches domain "bluehost.com"
     */
    public function matchesEmailDomain(?string $email): bool
    {
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $parts = explode('@', strtolower(trim($email)));
        $emailDomain = end($parts);
        $emailDomain = preg_replace('/^www\./', '', $emailDomain);

        $bizDomain = $this->website_domain;
        if (empty($bizDomain)) {
            return false;
        }

        return $emailDomain === $bizDomain || str_ends_with($emailDomain, '.' . $bizDomain);
    }

    /**
     * Restrict frontend queries to active businesses that have populated JSON/content fields.
     */
    public function scopeFrontendVisible($query, ?int $langId = null)
    {
        $table = $this->getTable();
        return $query->where($table . '.status', 1)
            ->whereExists(function ($sub) use ($table, $langId) {
                $sub->selectRaw('1')
                    ->from('business_translations as bt_vis')
                    ->whereColumn('bt_vis.business_id', $table . '.id');
                if ($langId !== null) {
                    $sub->whereIn('bt_vis.lang_id', array_values(array_unique([$langId, 1])));
                }
                $sub->where(function ($cq) {
                    $cq->where(function ($sq) {
                        $sq->whereNotNull('bt_vis.short_description')
                           ->where('bt_vis.short_description', '!=', '');
                    })->orWhere(function ($dq) {
                        $dq->whereNotNull('bt_vis.description')
                           ->where('bt_vis.description', '!=', '');
                    });
                });
            });
    }
}
