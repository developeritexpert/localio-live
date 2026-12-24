<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\Business;
use App\Models\BusinessLanguage;
use App\Models\Category;
use App\Models\Language;
use App\Models\BusinessTranslation;
use App\Models\Feature;
use App\Services\AffiliatedBusinessService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;

class BusinessListing extends Component
{
    use WithFileUploads, WithPagination;

    // Form state
    public $editMode = false;
    public $businessId = null;
    public $isSubmitting = false;
    public $addbusiness = true;

    public $showFeaturesModal = false;
    public $featureBusinessId = null;
    public $featureBusinessName = '';
    public $businessCategoryFeatures = [];
    public $selectedBusinessFeatureIds = [];
    public $featureJsonData = '';

    // Country selection
    public $countryWebsiteUrls = []; // Associative array: countryId => [URLs]
    public $selectedCountryForUrl = null; // Country selected when adding a URL
    public $newWebsiteUrl = ''; // URL entered in input field
    public $showUrlForm = false; // Toggle to show/hide form
    public $editingUrl = null;
    public $editUrlValue = '';
    public $editIsAffiliate = false;
    public $selectedCountries = [];
    public $countrySearch = '';
    public $countries = [];
    public $selectedCountry = null;
    public $selectedCountryName = null;
    public $active_all_countries = 0;

    // Form fields
    public $name = '';
    public $website_url = '';
    public $websiteUrls = [''];
    public $affiliate_partner = '';
    public $affiliate_link = '';
    public $is_affiliate_partner = false;
    public $business_description = '';
    public $features = ['', '', ''];
    public $headquaters = '';
    public $pricingOptions = '';
    public $year_found = '';
    public $languages_supported = '';
    public $support_options = '';
    public $permanent_url = '';
    public $status = 0;
    public $meta_title = '';
    public $meta_description = '';
    public $selected_category = null;


    // Category features
    public $categoryFeatures = [];
    public $selectedFeatures = [];


    // File uploads
    public $iconError = null;
    public $imageError = null;
    public $icon_file = null;
    public $image_file = null;
    public $icon_id = null;
    public $image_id = null;

    // New property for multiple Business image upload
    public $business_images = []; //Add this to fix the error

    public $new_business_images = [];

    // FAQ
    public $pageMode;


    public $showFAQSection = false;
    public $selectedBusinessForFAQ = null;
    public $businessFAQs = [];
    public $faqQuestion = '';
    public $faqAnswer = '';
    public $editingFAQId = null;

    public $faqEditId;
    public $editingFAQ;



    protected function rules()
    {
        return array_merge($this->existingRules ?? [], [
            'faqQuestion' => 'required|string|max:500',
            'faqAnswer'   => 'required|string|max:2000',
            'icon_file'   => 'nullable|mimes:png,svg|max:2048',
            'image_file'  => 'nullable|mimes:jpg,jpeg,png,svg|max:4096',
        ]);
    }
    // Data lists
    protected $paginationTheme = 'bootstrap';
    #[Locked]
    public bool $affiliateOnly = false;
    public ?int $editingPriorityBusinessId = null;
    public $editingPriorityValue = '';
    public string $search = '';
    public string $selectedCategory = '';
    public string $selectedSubCategory = '';
    public int $perPage = 10;
    public string $sort = 'updated_at';
    public string $direction = 'desc';
    public $categories = [];
    public $languages = [];
    public $selectedPricingOptions = [];
    public $lang_id = 1;
    protected $mediaService;
    public $validationErrors = [];
    public $touchedFields = [];
    public $lang_supported = [];
    public $content = '';
    public $editingPermanentUrl = false;
    public $permanentUrlSlug = '';
    public $countryIsAffiliate = true;
    public $is_affiliate = 0;
    public $primary_keywords = '';
    public $secondary_keywords = '';
    public $long_tail_keywords = '';
    public $high_intent_keywords = '';
    // translate form
    public $selectedBusiness = '';
    public $selectedLanguages = [];
    public $sourceLanguages = [];
    public $targetLanguages = [];
    public $fieldsToTranslate = [];
    public $selectAllLanguages = false;
    public $isTranslating = false;
    public $showTranslateModal = false;
    public $selectedBusinessId;
    public $sourceLanguage = null;
    protected $translationService;
    // Ai model
    public $businessDescription = '';
    public $ai_reference_url = '';
    // topic description
    public $categoryTopics = [];
    public $topicDescriptions = [];

    public function mount(bool $affiliateOnly = false): void
    {
        $this->affiliateOnly = $affiliateOnly;
        if ($this->affiliateOnly) {
            $this->sort = 'affiliate_priority';
            $this->direction = 'asc';
        }
    }

    private function ensureAdmin(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->user_type === 'admin', 403);
        if (config('auth.admin_2fa_enabled') && !session('admin_2fa_verified')) {
            abort(403);
        }
    }

    public function startEditingPriority(int $businessId): void
    {
        $this->ensureAdmin();

        $business = Business::select(['id', 'is_affiliate', 'affiliate_priority'])
            ->where('id', $businessId)
            ->where('is_affiliate', 1)
            ->first();

        if (!$business) {
            $this->dispatch('show-toast', ['type' => 'error', 'message' => 'Affiliated business not found.']);
            return;
        }

        $current = (int) ($business->affiliate_priority ?? AffiliatedBusinessService::DEFAULT_PRIORITY);
        $this->editingPriorityBusinessId = (int) $business->id;
        $this->editingPriorityValue = ($current >= AffiliatedBusinessService::MIN_PRIORITY && $current <= AffiliatedBusinessService::MAX_PRIORITY)
            ? $current
            : AffiliatedBusinessService::DEFAULT_PRIORITY;
        $this->resetValidation('editingPriorityValue');
    }

    public function cancelEditingPriority(): void
    {
        $this->editingPriorityBusinessId = null;
        $this->editingPriorityValue = '';
        $this->resetValidation('editingPriorityValue');
    }

    public function savePriority(): void
    {
        $this->ensureAdmin();

        if (!$this->editingPriorityBusinessId) {
            return;
        }

        $this->validate([
            'editingPriorityValue' => [
                'required',
                'integer',
                'between:' . AffiliatedBusinessService::MIN_PRIORITY . ',' . AffiliatedBusinessService::MAX_PRIORITY,
            ],
        ], [
            'editingPriorityValue.required' => 'Enter a priority between 1 and 10.',
            'editingPriorityValue.integer' => 'Priority must be a whole number.',
            'editingPriorityValue.between' => 'Priority must be between 1 and 10.',
        ]);

        $business = Business::where('id', $this->editingPriorityBusinessId)
            ->where('is_affiliate', 1)
            ->first();

        if (!$business) {
            $this->cancelEditingPriority();
            $this->dispatch('show-toast', ['type' => 'error', 'message' => 'Affiliated business not found.']);
            return;
        }

        $business->affiliate_priority = (int) $this->editingPriorityValue;
        $business->save();

        $this->cancelEditingPriority();
        $this->dispatch('show-toast', ['type' => 'success', 'message' => 'Priority updated.']);
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedSelectedCategory()
    {
        $this->selectedSubCategory = '';
        $this->resetPage();
    }

    public function updatedSelectedSubCategory()
    {
        $this->resetPage();
    }

    public function updatedPerPage()
    {
        $this->resetPage();
    }

    public function resetFilters()
    {
        $this->search = '';
        $this->selectedCategory = '';
        $this->selectedSubCategory = '';
        $this->resetPage();
    }

    public function sortBy(string $column)
    {
        $this->direction = $this->sort === $column && $this->direction === 'asc' ? 'desc' : 'asc';
        $this->sort = $column;
        $this->resetPage();
    }

    private function resolveCategoryName(?Category $category, int $langId): string
    {
        if (!$category) {
            return '';
        }

        if ($category->relationLoaded('categoryTranslations')) {
            $trans = $category->categoryTranslations->firstWhere('lang_id', $langId)
                ?? $category->categoryTranslations->firstWhere('lang_id', 1)
                ?? $category->categoryTranslations->first();

            return trim((string) ($trans?->name ?? ''));
        }

        return '';
    }

    private function allowedProConCountSubquery(string $type)
    {
        return DB::table('business_pro_cons as bpc')
            ->join('category_pro_cons as cpc', 'cpc.id', '=', 'bpc.category_pro_con_id')
            ->whereColumn('bpc.business_id', 'businesses.id')
            ->where('bpc.type', $type)
            ->where('cpc.status', 1)
            ->where(function ($q) {
                $q->whereColumn('cpc.category_id', 'businesses.category_id')
                    ->orWhere(
                        'cpc.category_id',
                        '=',
                        DB::raw('(SELECT c_parent.parent_id FROM categories c_parent WHERE c_parent.id = businesses.category_id LIMIT 1)')
                    );
            })
            ->selectRaw('COUNT(*)');
    }

    public function render()
    {
        $langId = (int) ($this->lang_id ?: 1);
        $langIds = array_values(array_unique([$langId, 1]));

        $allCategories = Category::select('id', 'parent_id')
            ->with([
                'categoryTranslations' => fn ($q) => $q
                    ->select('id', 'category_id', 'lang_id', 'name')
                    ->whereIn('lang_id', $langIds),
            ])
            ->get();

        $childIdsByParent = [];
        $filterCategories = [];
        $allSubCategories = [];

        foreach ($allCategories as $cat) {
            $name = $this->resolveCategoryName($cat, $langId);
            $label = $name !== '' ? $name : 'Category #' . $cat->id;
            $option = [
                'id' => (int) $cat->id,
                'parent_id' => $cat->parent_id !== null ? (int) $cat->parent_id : null,
                'name' => $label,
            ];

            if ($cat->parent_id === null) {
                $filterCategories[] = $option;
            } else {
                $parentId = (int) $cat->parent_id;
                $childIdsByParent[$parentId][] = (int) $cat->id;
                $allSubCategories[] = $option;
            }
        }

        usort($filterCategories, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        $selectedCatId = ctype_digit($this->selectedCategory) ? (int) $this->selectedCategory : null;
        $selectedSubId = ctype_digit($this->selectedSubCategory) ? (int) $this->selectedSubCategory : null;

        $filterSubCategories = $selectedCatId
            ? array_values(array_filter($allSubCategories, fn ($s) => $s['parent_id'] === $selectedCatId))
            : $allSubCategories;

        usort($filterSubCategories, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));

        $translationOrder = 'CASE WHEN lang_id = ' . $langId . ' THEN 0 WHEN lang_id = 1 THEN 1 ELSE 2 END';

        $selectColumns = [
            'businesses.id',
            'businesses.category_id',
            'businesses.status',
            'businesses.is_affiliate',
            'businesses.affiliate_link',
            'businesses.admin_business_url',
            'businesses.permanent_url',
            'businesses.updated_at',
        ];
        if ($this->affiliateOnly) {
            $selectColumns[] = 'businesses.affiliate_priority';
            $selectColumns[] = 'businesses.active_all_countries';
            $selectColumns[] = 'businesses.admin_rating';
        }

        $withRelations = [
            'translations' => fn ($q) => $q
                ->select('id', 'business_id', 'lang_id', 'name')
                ->where('lang_id', $langId),
            'category:id,parent_id',
            'category.categoryTranslations' => fn ($q) => $q
                ->select('id', 'category_id', 'lang_id', 'name')
                ->whereIn('lang_id', $langIds),
            'subCategories' => fn ($q) => $q
                ->select('categories.id', 'categories.parent_id'),
            'subCategories.categoryTranslations' => fn ($q) => $q
                ->select('id', 'category_id', 'lang_id', 'name')
                ->whereIn('lang_id', $langIds),
            'websites:id,business_id,is_affiliate',
        ];
        if ($this->affiliateOnly) {
            $withRelations['countries'] = fn ($q) => $q->select('countries.id', 'countries.name', 'countries.code');
        }

        $query = Business::select($selectColumns)->whereHas('translations', function ($query) use ($langId) {
            // Name-and-URL imports start with an unpublished translation.
            $query->where('lang_id', $langId)
                ->where(function ($q) {
                    $q->where('status', 1)
                        ->orWhere(function ($draft) {
                            $draft->where('status', 0)
                                ->where('businesses.status', 0)
                                ->where(function ($urls) {
                                    $urls->where('businesses.admin_business_url', '!=', '')
                                        ->orWhere('businesses.permanent_url', '!=', '');
                                });
                        });
                });
        })->with($withRelations);

        if ($this->affiliateOnly) {
            $query->where('businesses.is_affiliate', 1)
                ->withCount(['reviews as approved_reviews_count' => fn ($q) => $q->whereIn('status', ['published', 'active'])])
                ->withAvg(['reviews as average_rating' => fn ($q) => $q->whereIn('status', ['published', 'active'])], 'rating');
        }

        if ($selectedSubId) {
            $query->where(function ($catFilter) use ($selectedSubId) {
                $catFilter->where('businesses.category_id', $selectedSubId)
                    ->orWhereExists(function ($exists) use ($selectedSubId) {
                        $exists->select(DB::raw(1))
                            ->from('business_sub_category as bsc')
                            ->whereColumn('bsc.business_id', 'businesses.id')
                            ->where('bsc.category_id', $selectedSubId);
                    });
            });
        } elseif ($selectedCatId) {
            $targetCategoryIds = array_values(array_unique(array_merge(
                [$selectedCatId],
                $childIdsByParent[$selectedCatId] ?? []
            )));

            $query->where(function ($catFilter) use ($targetCategoryIds) {
                $catFilter->whereIn('businesses.category_id', $targetCategoryIds)
                    ->orWhereExists(function ($exists) use ($targetCategoryIds) {
                        $exists->select(DB::raw(1))
                            ->from('business_sub_category as bsc')
                            ->whereColumn('bsc.business_id', 'businesses.id')
                            ->whereIn('bsc.category_id', $targetCategoryIds);
                    });
            });
        }

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $looksLikeDate = preg_match('/^[0-9:\-\s]+$/', $term) === 1;

            $query->where(function ($filter) use ($like, $term, $langId, $looksLikeDate) {
                $filter->whereHas('translations', fn ($q) => $q->where('lang_id', $langId)->where('name', 'like', $like))
                    ->orWhereHas('category.categoryTranslations', fn ($q) => $q->where('name', 'like', $like))
                    ->orWhereHas('subCategories.categoryTranslations', fn ($q) => $q->where('name', 'like', $like));

                if ($looksLikeDate) {
                    $filter->orWhere('businesses.updated_at', 'like', $like);
                }

                foreach (['Unpublished', 'Published'] as $status => $label) {
                    if (strcasecmp($label, $term) === 0) {
                        $filter->orWhere('businesses.status', $status);
                    }
                }
            });
        }

        $sortingByProCon = !$this->affiliateOnly && in_array($this->sort, ['pros_count', 'cons_count'], true);
        if ($sortingByProCon) {
            $query->addSelect([
                'pros_count' => $this->allowedProConCountSubquery('pro'),
                'cons_count' => $this->allowedProConCountSubquery('con'),
            ]);
        }

        if ($this->affiliateOnly && $this->sort === 'rating') {
            $query->selectRaw(
                "COALESCE(
                    CASE
                        WHEN (SELECT COUNT(*) FROM reviews r_cnt WHERE r_cnt.business_id = businesses.id AND r_cnt.status IN ('published', 'active')) >= 10
                            THEN (SELECT AVG(r_avg.rating) FROM reviews r_avg WHERE r_avg.business_id = businesses.id AND r_avg.status IN ('published', 'active'))
                        WHEN businesses.admin_rating IS NOT NULL AND businesses.admin_rating > 0
                            THEN businesses.admin_rating
                        ELSE NULL
                    END,
                    -1
                ) AS sort_display_rating"
            );
        }

        $direction = $this->direction === 'asc' ? 'asc' : 'desc';

        $column = match ($this->sort) {
            'name' => BusinessTranslation::select('name')
                ->whereColumn('business_id', 'businesses.id')
                ->where('lang_id', $langId)
                ->limit(1),
            'category' => DB::table('category_translations')
                ->select('name')
                ->whereColumn('category_id', 'businesses.category_id')
                ->orderByRaw($translationOrder)
                ->limit(1),
            'secondary' => DB::table('business_sub_category as sc')
                ->join('categories as c', 'c.id', '=', 'sc.category_id')
                ->join('category_translations as ct', 'ct.category_id', '=', 'c.id')
                ->whereColumn('sc.business_id', 'businesses.id')
                ->whereNotNull('c.parent_id')
                ->where('ct.lang_id', $langId)
                ->select('ct.name')
                ->orderBy('ct.name')
                ->limit(1),
            'affiliate_priority' => $this->affiliateOnly
                ? DB::raw('COALESCE(businesses.affiliate_priority, 10)')
                : 'businesses.updated_at',
            'rating' => $this->affiliateOnly ? 'sort_display_rating' : 'businesses.updated_at',
            'is_affiliate' => DB::raw(
                "CASE WHEN businesses.is_affiliate = 1
                    OR (businesses.affiliate_link IS NOT NULL AND businesses.affiliate_link != '')
                    OR EXISTS (SELECT 1 FROM business_websites bw WHERE bw.business_id = businesses.id AND bw.is_affiliate = 1)
                THEN 1 ELSE 0 END"
            ),
            'pros_count' => 'pros_count',
            'cons_count' => 'cons_count',
            'status' => 'businesses.status',
            default => $this->affiliateOnly
                ? DB::raw('COALESCE(businesses.affiliate_priority, 10)')
                : 'businesses.updated_at',
        };

        $perPage = in_array($this->perPage, [10, 25, 50, 100], true) ? $this->perPage : 10;

        $businesses = $query->orderBy($column, $direction)
            ->orderByDesc('businesses.id')
            ->paginate($perPage);

        // Compute Pros / Cons counts only for the visible page rows when not sorting by them.
        if (!$this->affiliateOnly && !$sortingByProCon && $businesses->isNotEmpty()) {
            $pageIds = $businesses->getCollection()->pluck('id')->all();
            $proConCounts = DB::table('business_pro_cons as bpc')
                ->join('businesses as b', 'b.id', '=', 'bpc.business_id')
                ->join('categories as bc', 'bc.id', '=', 'b.category_id')
                ->join('category_pro_cons as cpc', 'cpc.id', '=', 'bpc.category_pro_con_id')
                ->whereIn('bpc.business_id', $pageIds)
                ->where('cpc.status', 1)
                ->where(function ($q) {
                    $q->whereColumn('cpc.category_id', 'b.category_id')
                        ->orWhere(function ($pq) {
                            $pq->whereNotNull('bc.parent_id')
                                ->whereColumn('cpc.category_id', 'bc.parent_id');
                        });
                })
                ->groupBy('bpc.business_id', 'bpc.type')
                ->selectRaw('bpc.business_id, bpc.type, COUNT(*) as total')
                ->get();

            $countsMap = [];
            foreach ($proConCounts as $row) {
                $countsMap[(int) $row->business_id][$row->type] = (int) $row->total;
            }

            $businesses->getCollection()->each(function ($business) use ($countsMap) {
                $business->pros_count = $countsMap[(int) $business->id]['pro'] ?? 0;
                $business->cons_count = $countsMap[(int) $business->id]['con'] ?? 0;
            });
        }

        $hasActiveFilters = $term !== '' || $selectedCatId !== null || $selectedSubId !== null;

        return view('livewire.business-listing', compact(
            'businesses',
            'filterCategories',
            'filterSubCategories',
            'hasActiveFilters',
            'langId'
        ));
    }

    public function translateBusiness($id)
    {

        $this->resetErrorBag(); // Clear previous validation errors
        $this->selectedBusinessId = $id;
        $this->selectedBusiness = Business::with('translations')->findOrFail($id);
        $this->selectedLanguages = [];
        $this->fieldsToTranslate = ['name', 'description'];
        $this->selectAllLanguages = false;
        $this->isTranslating = false;

        // Fetch associated languages for the given business
        $businessLanguages = BusinessLanguage::with('language')
            ->where('business_id', $id)
            ->get();


        $this->sourceLanguages = $businessLanguages->map(function($businessLang) {
            return [
                'id' => $businessLang->language->id,
                'name' => $businessLang->language->name,
                'lang_code' => $businessLang->language->lang_code,
                'base_language_id' => $businessLang->language->base_language_id
            ];
        })->toArray();

        // Set default source language available (first available language)
        if (!empty($this->sourceLanguages)) {
            $this->sourceLanguage = $this->sourceLanguages[0]['lang_code'];
        }

        $this->targetLanguages = Language::where('status', 1)->get()
            ->map(function($language) {
                return [
                    'id' => $language->id,
                    'name' => $language->name,
                    'lang_code' => $language->lang_code,
                    'base_language_id' => $language->base_language_id,
                    'country_id' => $language->country_id
                ];
            })->toArray();

        $this->showTranslateModal = true;
        $this->dispatch('show-translate-modal');
    }


    public function startTranslation()
    {
        // Clear previous errors
        $this->resetErrorBag();

        // Validate input
        $this->validate([
            'selectedLanguages' => 'required|array|min:1',
            'selectedLanguages' => 'required|array|min:1',

            'selectedBusinessId' => 'required|exists:businesses,id',
            'sourceLanguage' => 'required|string',
        ], [
            'selectedLanguages.required' => 'Please select at least one target language.',
            'selectedLanguages.min' => 'Please select at least one target language.',
            'selectedBusinessId.required' => 'Business selection is required.',
            'sourceLanguage.required' => 'Source language is required.',
        ]);

        try {
            $this->isTranslating = true;

            $business = Business::with('translations')->findOrFail($this->selectedBusinessId);

            $successCount = 0;
            $totalLanguages = count($this->selectedLanguages);

            foreach ($this->selectedLanguages as $languageId) {
                $result = $this->translateBusinessContent($business, $languageId);
                if ($result) {
                    $successCount++;
                }
            }

            $this->isTranslating = false;

            if ($successCount > 0) {
                $message = $successCount === $totalLanguages
                    ? "Translation completed successfully for all {$totalLanguages} languages!"
                    : "Translation completed for {$successCount} out of {$totalLanguages} languages.";

                $this->dispatch('show-toast',
                    type: 'success',
                    message: $message
                );

                $this->dispatch('translation-completed');

                // Reset form after successful translation
                $this->closeModal();
            } else {
                $this->dispatch('show-toast',
                    type: 'error',
                    message: 'Translation failed. Please try again.'
                );
            }

        } catch (\Exception $e) {
            $this->isTranslating = false;

            saveLog('Translation error: ' . $e->getMessage(), [
                'business_id' => $this->selectedBusinessId,
                'selected_languages' => $this->selectedLanguages,
                'trace' => $e->getTraceAsString()
            ]);

            $this->dispatch('show-toast',
                type: 'error',
                message: 'An error occurred during translation. Please try again.'
            );
        }
    }

    private function translateBusinessContent($business, $languageId)
    {
        try {
            $translatedData = [];

            // Find source language ID based on selected source language code
            $sourceLanguage = collect($this->sourceLanguages)
                ->firstWhere('lang_code', $this->sourceLanguage);

            if (!$sourceLanguage) {
            saveLog("Source language not found for code: {$this->sourceLanguage}");
                return false;
            }

            $sourceLanguageId = $sourceLanguage['id'];

            // Find the source translation
            $sourceTranslation = $business->translations->firstWhere('lang_id', $sourceLanguageId);

            if (!$sourceTranslation) {
                Log::warning("No source translation found for business {$business->id} in language {$sourceLanguageId}");
                return false;
            }

            // Get target language code
            $targetLanguage = Language::find($languageId);

            if (!$targetLanguage) {
                saveLog("Target language not found for ID: {$languageId}");
                return false;
            }

            // Translate each field
            foreach ($this->fieldsToTranslate as $field) {
                if (!empty($sourceTranslation->{$field})) {
                    $translatedText = $this->translateText(
                        $sourceTranslation->{$field},
                        $this->sourceLanguage,
                        $targetLanguage->lang_code
                    );
                    $translatedData[$field] = $translatedText;
                }
            }

            // Fill other fields from source as fallback
            $fieldsToKeep = ['headquarters', 'support_options', 'status'];
            foreach ($fieldsToKeep as $field) {
                $translatedData[$field] = $sourceTranslation->{$field} ?? null;
            }

            // Save translation if we have data to save
            if (!empty($translatedData)) {
                BusinessTranslation::updateOrCreate([
                    'business_id' => $business->id,
                    'lang_id' => $languageId,
                ], array_merge($translatedData, [
                    'business_id' => $business->id,
                    'lang_id' => $languageId,
                    'slug' => Str::slug($translatedData['name'] ?? 'business-' . $business->id),
                ]));

                BusinessLanguage::updateOrCreate(
                    [
                        'business_id' => $business->id,
                        'language_id' => $languageId,
                    ],
                    [
                        'created_at' => now(), // or just any field that gets filled
                    ]
                );

                return true;
            }

            return false;

        } catch (\Exception $e) {
            saveLog("Translation failed for business {$business->id} to language {$languageId}: " . $e->getMessage());
            return false;
        }
    }

    private function translateText($text, $sourceLang, $targetLang)
    {
        try {
            $translatedText = website_translator($text, $targetLang);
            return $translatedText ?: $text; // Return original if translation fails
        } catch (\Exception $e) {
            saveLog("Text translation failed: " . $e->getMessage());
            return $text; // Return original text if translation fails
        }
    }


    public function closeModal()
    {
        $this->resetErrorBag(); // Clear validation errors
        $this->showTranslateModal = false;
        $this->selectedBusiness = null;
        $this->selectedLanguages = [];
        $this->fieldsToTranslate = ['description', 'name'];
        $this->selectAllLanguages = false;
        $this->sourceLanguage = null;
        $this->isTranslating = false;

        $this->dispatch('hide-translate-modal');
    }

    public function toggleAllLanguages()
    {
        if ($this->selectAllLanguages) {
            $this->selectedLanguages = collect($this->targetLanguages)
                ->pluck('id')
                ->toArray();
        } else {
            $this->selectedLanguages = [];
        }
    }

    public function openFeaturesModal($businessId)
    {
        $business = Business::with(['category', 'features'])->find($businessId);
        if (!$business) return;

        $this->featureBusinessId = $business->id;
        $this->featureBusinessName = optional($business->translations->first())->name ?? 'Business';
        $this->selectedBusinessFeatureIds = $business->features->pluck('id')->toArray();
        $this->featureJsonData = '';

        // Find all parent category IDs associated with this business (primary + secondary)
        $categoryIds = [];
        if ($business->category) {
            $categoryIds[] = !empty($business->category->parent_id) ? $business->category->parent_id : $business->category->id;
        }

        $subCategoryParentIds = DB::table('business_sub_category')
            ->where('business_id', $business->id)
            ->join('categories', 'business_sub_category.category_id', '=', 'categories.id')
            ->pluck('categories.parent_id')
            ->filter()
            ->toArray();

        $categoryIds = array_unique(array_merge($categoryIds, $subCategoryParentIds));

        $lang_id = $this->lang_id ?? getCurrentLanguageID();
        $query = Feature::query();
        if (!empty($categoryIds)) {
            $query->whereIn('category_id', $categoryIds);
        }

        $features = $query->whereHas('translations', function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id);
            })
            ->with(['translations' => function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id);
            }])
            ->get();

        if ($features->isEmpty()) {
            // Fallback: retrieve all features so admin can assign features even if category binding is missing
            $features = Feature::whereHas('translations', function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id);
                })
                ->with(['translations' => function ($q) use ($lang_id) {
                    $q->where('lang_id', $lang_id);
                }])
                ->get();
        }

        $this->businessCategoryFeatures = $features->toArray();

        $this->showFeaturesModal = true;
    }

    public function saveBusinessFeatures()
    {
        if (!$this->featureBusinessId) return;

        $business = Business::find($this->featureBusinessId);
        if ($business) {
            $business->features()->sync($this->selectedBusinessFeatureIds);
            $this->dispatch('show-toast', ['type' => 'success', 'message' => 'Features assigned successfully!']);
        }
        $this->closeFeaturesModal();
    }

    public function fastAssignFeatureJson()
    {
        if (!$this->featureBusinessId || empty($this->featureJsonData)) return;

        $items = json_decode($this->featureJsonData, true);
        if (!is_array($items)) {
            $this->dispatch('show-toast', ['type' => 'error', 'message' => 'Invalid JSON format']);
            return;
        }

        $lang_id = $this->lang_id ?? getCurrentLanguageID();
        $business = Business::with('category')->find($this->featureBusinessId);
        $catIds = [];
        if ($business?->category) {
            $catIds[] = !empty($business->category->parent_id) ? $business->category->parent_id : $business->category->id;
        }

        $names = array_filter(array_map(fn($item) => trim($item['name'] ?? $item['feature_name'] ?? ''), $items));
        $assignedIds = Feature::resolveIdsByNames($names, $catIds, (int) $lang_id);

        if (!empty($assignedIds)) {
            $this->selectedBusinessFeatureIds = array_values(array_unique(array_merge($this->selectedBusinessFeatureIds, $assignedIds)));
            $this->dispatch('show-toast', ['type' => 'success', 'message' => 'Features parsed and assigned from JSON']);
        } else {
            $this->dispatch('show-toast', ['type' => 'info', 'message' => 'No matching existing features found for JSON entries']);
        }
    }

    public function closeFeaturesModal()
    {
        $this->showFeaturesModal = false;
        $this->featureBusinessId = null;
        $this->businessCategoryFeatures = [];
        $this->selectedBusinessFeatureIds = [];
        $this->featureJsonData = '';
    }
}
