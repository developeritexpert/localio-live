<?php

namespace App\Livewire;

use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Business;
use App\Models\BusinessCountrie;
use App\Models\BusinessCountry;
use App\Models\BusinessLanguage;
use App\Models\BusinessTranslation;
use App\Models\BusinessWebsite;
use App\Models\Category;
use App\Models\Country;
use App\Models\Language;
use App\Models\PricingOption;
use App\Models\Feature;
use App\Models\BusinessCategoryTopic;
use App\Models\BusinessTopicDescription;
use App\Services\MediaService;
use App\Services\TranslationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Http;

use App\Models\BusinessFaq;
use App\Models\BusinessFaqTranslation;
use App\Models\BusinessFaqCategory;



class BusinessForm extends Component
{
    use WithFileUploads;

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
    public $active_all_countries = 1;

    // Form fields
    public $name = '';
    public $website_url = '';
    public $websiteUrls = [''];
    public $affiliate_partner = '';
    public $affiliate_link = '';
    public $is_affiliate_partner = false;
    public $business_description = '';
    public $short_description = '';
    public $after_image_description = '';
    public $features = ['', '', ''];
    public $headquaters = '';
    public $pricingOptions = '';
    public $year_found = '';
    public $languages_supported = 1;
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
    public $faqCategoryId = null;
    public $newCategoryName = '';
    public $businessFaqCategories = [];
    public $faqQuestion = '';
    public $faqAnswer = '';
    public $editingFAQId = null;

    // JSON FAQ Upload
    public string $faqJsonData = '';
    public string $faqJsonApplyStatus = '';
    public string $faqJsonApplyMessage = '';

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
    public $businesses = [];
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
    public $slug = '';
    public $countryIsAffiliate = true;
    public $is_affiliate = 0;
    public $primary_keywords = '';
    public $secondary_keywords = '';
    public $long_tail_keywords = '';
    public $high_intent_keywords = '';

    // translate form
    public $selectedBusiness='';
    public $selectedLanguages= [] ;
    public $sourceLanguages = [];
    public $targetLanguages=[];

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








    #[On('featuresSelected')]
    public function updateFeatures($data)
    {
        $this->selectedFeatures = $data['features'] ?? [];
    }

    protected $listeners = [
        'refreshPricingOptions' => 'refreshPricingOptions',
        'updatePricingOptions' => 'updatePricingOptions',
        'updateSelectedFeatures' => 'updateSelectedFeatures',
        'featuresUpdated' => 'handleFeaturesUpdated',
        'aiContentGenerated' => 'handleAiContentGenerated',
        'updateTopicDescription' => 'updateTopicDescription',
    ];

    public function updateTopicDescription($topicId, $value)
    {
        $this->topicDescriptions[$topicId] = $value;
    }

    public function translateBusiness($id)
    {
        $this->resetErrorBag(); // Clear previous validation errors
        $this->selectedBusinessId = $id;
        $this->selectedBusiness = Business::with('translations')->findOrFail($id);
        $this->selectedLanguages = [];
        $this->fieldsToTranslate = ['name', 'description', 'short_description'];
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


    public function closeModal()
    {
        $this->resetErrorBag(); // Clear validation errors
        $this->showTranslateModal = false;
        $this->selectedBusiness = null;
        $this->selectedLanguages = [];
        $this->fieldsToTranslate = ['description', 'name', 'short_description'];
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

    // Ai content

    public function handleAiContentGenerated($data)
    {
        // $data = ['fieldType' => ..., 'content' => ..., 'businessId' => ...]
        // dd($data);
        if ($this->businessId === $data['businessId']) {

            if ($data['fieldType'] === 'description') {
                $this->business_description = $data['content'];
            }

            elseif ($data['fieldType'] === 'meta') {
                // Remove 'json' prefix if present (case-insensitive)
                $jsonString = preg_replace('/^json\s*/i', '', trim($data['content']));

                $decoded = json_decode($jsonString, true);

                if (is_array($decoded)) {
                    $this->meta_title = $decoded['meta_title'] ?? '';
                    $this->meta_description = $decoded['meta_description'] ?? '';
                    $this->primary_keywords = $decoded['primary_keywords'] ?? '';
                    $this->secondary_keywords = is_array($decoded['secondary_keywords']) ? implode(', ', $decoded['secondary_keywords']) : ($decoded['secondary_keywords'] ?? '');
                    $this->long_tail_keywords = is_array($decoded['long_tail_keywords']) ? implode(', ', $decoded['long_tail_keywords']) : ($decoded['long_tail_keywords'] ?? '');
                    $this->high_intent_keywords = is_array($decoded['high_intent_keywords']) ? implode(', ', $decoded['high_intent_keywords']) : ($decoded['high_intent_keywords'] ?? '');
                } else {
                    logger()->error('Invalid JSON for meta content:', ['raw' => $data['content']]);
                }
            }
            elseif ($data['fieldType'] === 'detailtopic') {
                // Remove 'json' prefix if present
                $content = preg_replace('/^json\s*/i', '', trim($data['content']));
                $decoded = json_decode($content, true);

                if (is_array($decoded)) {
                    foreach ($decoded as $entry) {
                        if (isset($entry['topic_id']) && isset($entry['description'])) {
                            $topicId = (int) $entry['topic_id'];
                            $description = trim($entry['description']);

                            // Save to DB
                            \App\Models\BusinessTopicDescription::updateOrCreate(
                                [
                                    'business_id' => $this->businessId,
                                    'topic_id'    => $topicId,
                                ],
                                [
                                    'description' => $description,
                                ]
                            );

                            // Store for frontend
                            $this->topicDescriptions[$topicId] = $description;
                        }
                    }
                } else {
                    logger()->error('Invalid JSON for detailtopic fieldType', [
                        'raw' => $data['content'],
                    ]);
                }
            }

        }


    }




    public function boot(MediaService $mediaService)
    {
        $this->mediaService = $mediaService;

    }
    // public function mount($businessId = null)
    // {
    //     $this->selectedPricingOptions = [];
    //     $this->selectedFeatures = [];
    //     $this->ai_reference_url = '';
    //     $this->loadInitialData();

    //     // Fetch the business data if available
    //     if ($businessId) {
    //         $business = Business::with(['countries', 'websites', 'pricingOptions', 'features'])->findOrFail($businessId);
    //         $this->selectedPricingOptions = $business->pricingOptions->pluck('id')->toArray();
    //         $this->selectedFeatures = $business->features->pluck('id')->toArray();

    //         // Populate selected countries (based on business relationships)
    //         $this->selectedCountries = $business->countries->pluck('id')->toArray();

    //         // Populate country-specific URLs (assuming a relationship exists)
    //         $this->countryWebsiteUrls = $business->websites->groupBy('country_id')
    //             ->map(fn($websites) => $websites->pluck('website_url')->toArray())
    //             ->toArray();
    //         if ($business && $business->business_images) {
    //                 $this->business_images = $business->business_images;
    //             }
    //     }

    //     // Fetch the list of all available countries
    //     $this->countries = Country::all();

    //     // Load category features if a category is selected
    //     if ($this->selected_category) {
    //         $this->loadCategoryFeatures($this->selected_category);
    //         $this->loadCategoryTopics($this->selected_category);
    //     }
        // slug is loaded directly from translation in editBusiness()

    //     }

    //     // $this->categoryTopics = collect();

    // }


    public function mount($businessId = null, $faqBusinessId = null, $faqEditId = null, $pageMode = null)
    {
        $this->loadLanguages();

        // Handle FAQ view mode first
        if ($pageMode === 'faq') {
            $this->addbusiness = false;
            $this->selectedBusinessForFAQ = $faqBusinessId;
            $this->showFAQSection = true;
            $this->loadBusinessFAQs();
            return;
        }

        // Handle FAQ edit mode
        if ($pageMode === 'faq_edit') {
            $this->addbusiness = false;
            $this->faqEditId = $faqEditId;
            $this->editingFAQ = BusinessFaq::with('translation')->findOrFail($faqEditId);
            $this->faqQuestion = $this->editingFAQ->translation->question ?? '';
            $this->faqAnswer = $this->editingFAQ->translation->answer ?? '';
            $this->editingFAQId = $faqEditId;
            $this->selectedBusinessForFAQ = $this->editingFAQ->business_id;
            $this->editMode = true;
            $this->showFAQSection = true;
            $this->loadBusinessFAQs();
            return;
        }

        // if($pageMode=='edit'){
        //     $this->editBusiness($businessId);
        // }
        

        // 🧠 Your original business mount logic continues here:
        $this->selectedPricingOptions = [];
        $this->selectedFeatures = [];
        $this->ai_reference_url = '';
        $this->loadInitialData();

        if ($businessId) {
            $business = Business::with(['countries', 'websites', 'pricingOptions', 'features'])->findOrFail($businessId);
            $this->selectedPricingOptions = $business->pricingOptions->pluck('id')->toArray();
            $this->selectedFeatures = $business->features->pluck('id')->toArray();
            $this->selectedCountries = $business->countries->pluck('id')->toArray();
            $this->countryWebsiteUrls = $business->websites->groupBy('country_id')
                ->map(fn($websites) => $websites->pluck('website_url')->toArray())
                ->toArray();
            if ($business && $business->business_images) {
                $this->business_images = $business->business_images;
            }
        }

        $this->countries = Country::all();

        if ($this->selected_category) {
            $this->loadCategoryFeatures($this->selected_category);
            $this->loadCategoryTopics($this->selected_category);
        }

        // slug is loaded directly from translation in editBusiness()


    }



    public function updatedSelectedCategory($value)
    {
        // Clear the selected features when category changes
        $this->selectedFeatures = [];

        // Load features for the new category
        $this->loadCategoryFeatures($value);

        $this->loadCategoryTopics($value);


        // Notify JS to reinitialize
        $this->dispatch('categoryChanged', $this->categoryFeatures);
    }




    public function loadCategoryTopics($categoryId)
    {
        $this->categoryTopics = BusinessCategoryTopic::where('category_id', $categoryId)->get();

        // dd('Loaded topics:', $this->categoryTopics->toArray()); // ✅ Add log

        if ($this->businessId) {
            $existing = BusinessTopicDescription::where('business_id', $this->businessId)
                ->whereIn('topic_id', $this->categoryTopics->pluck('id'))
                ->pluck('description', 'topic_id')
                ->toArray();

            $this->topicDescriptions = $existing;
        } else {
            $this->topicDescriptions = [];
        }
    }




    private function extractSlugFromUrl($url)
    {
        if (empty($url)) {
            return '';
        }

        // Parse the URL and get the path
        $parsedUrl = parse_url($url);
        $path = $parsedUrl['path'] ?? '';

        // Remove leading slash and get the last segment
        $slug = trim($path, '/');

        // If there are multiple segments, get the last one
        $segments = explode('/', $slug);
        return end($segments);
    }
    public function updateSlug()
    {
        if ($this->slug) {
            $this->permanent_url = 'https://localio.com/' . $this->slug;
        }
    }
    public function editUrl($countryId, $index)
    {

        $this->editingUrl = $countryId . '-' . $index;

        if (isset($this->countryWebsiteUrls[$countryId][$index])) {
            $urlData = $this->countryWebsiteUrls[$countryId][$index];
            $this->editUrlValue = is_array($urlData) ? $urlData['url'] : $urlData;

            // $this->editIsAffiliate = is_array($urlData) ? ($urlData['is_affiliate'] ?? false) : false;

               // Convert affiliate flag to proper boolean to avoid checkbox issues
            $this->editIsAffiliate = is_array($urlData) ? (bool)($urlData['is_affiliate'] ?? false) : false;
        }
    }
    public function saveUrlEdit($countryId, $index)
    {
        // dd($countryId, $index);
        // dd( $this->editIsAffiliate );
        // dd($this->editUrlValue);
        $this->validate([
            'editUrlValue' => 'required|url',
        ]);

        if (isset($this->countryWebsiteUrls[$countryId][$index])) {
            $this->countryWebsiteUrls[$countryId][$index] = [
                'url' => $this->editUrlValue,
                'is_affiliate' => $this->editIsAffiliate,
                'status' => 1
            ];
        }

        $this->cancelUrlEdit();
        $this->dispatch('notify', ['message' => 'URL updated successfully!', 'type' => 'success']);
    }

    public function cancelUrlEdit()
    {
        $this->editingUrl = null;
        $this->editUrlValue = '';
        $this->editIsAffiliate = false;
        $this->resetValidation(['editUrlValue']);
    }
    public function updatedSlug($value)
    {
        // Slug updated directly; no separate permanent_url needed
    }
    public function updatedName($value)
    {
        if (!$this->editMode) {
            $this->slug = Str::slug($value);
        }
    }
    protected function loadCategoryFeatures($categoryId)
    {
        $this->lang_id = getCurrentLanguageID();
        if (!$categoryId) {
            $this->categoryFeatures = [];
            return;
        }
        $this->categoryFeatures = Feature::where('category_id', $categoryId)
            ->where('status', 'active')
            ->with(['translations' => function ($query) {
                $query->where('lang_id', $this->lang_id);
            }])
            ->get();
    }

    public function refreshPricingOptions()
    {
        $this->loadPricingOptions();
        $this->dispatch('pricingOptionsRefreshed');
    }

    public function updatePricingOptions($options)
    {
        $this->selectedPricingOptions = $options;
    }

    public function updatedIconFile()
    {
        try {
            $this->validateOnly('icon_file');
            $this->iconError = null; // Clear previous error

            if ($this->icon_file) {
                // Store the file directly in public storage
                $filename = time() . '_' . \Str::random(10) . '.' . $this->icon_file->getClientOriginalExtension();
                $path = $this->icon_file->storeAs('business_icon', $filename, 'public');

                // You can then store the path in the database or return it
                $this->iconFilePath = $path;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->iconError = "Invalid file type! Only PNG, SVG are allowed.";
            $this->icon_file = null; // Prevent preview of invalid files
        }
    }

    public function updatedImageFile()
    {
        try {
            $this->validateOnly('image_file');
            $this->imageError = null;

            if ($this->image_file) {
                // Store the file directly in public storage
                $filename = time() . '_' . \Str::random(10) . '.' . $this->image_file->getClientOriginalExtension();
                $path = $this->image_file->storeAs('business_icon', $filename, 'public');

                // You can then store the path in the database or return it
                $this->imageFilePath = $path;
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->imageError = "Invalid file type! Only JPG, PNG, SVG are allowed.";
            $this->image_file = null; // Prevent preview of invalid files
        }
    }

    public function updatedLanguagesSupported($value)
    {
        if ($value) {
            $this->lang_id = $value;

            // If in edit mode, reload business translations for the selected language
            if ($this->editMode && $this->businessId) {
                $business = Business::with('translations')->find($this->businessId);
                if ($business) {
                    $translation = $business->translations->firstWhere('lang_id', $this->lang_id);
                    $this->name = $translation->name ?? '';
                    $this->headquaters = $translation->headquarters ?? '';
                    $this->support_options = $translation->support_options ?? '';
                    $this->business_description = $translation->description ?? '';
                    $this->short_description = $translation->short_description ?? '';
                    $this->after_image_description = $translation->after_image_description ?? '';
                    $this->slug = $translation->slug ?? '';
                    $this->primary_keywords = $translation->primary_keywords ?? '';
                    $this->secondary_keywords = $translation->secondary_keywords ?? '';
                    $this->long_tail_keywords = $translation->long_tail_keywords ?? '';
                    $this->high_intent_keywords = $translation->high_intent_keywords ?? '';

                    $this->dispatch('contentLoaded', [
                        'business_description' => $this->business_description,
                        'after_image_description' => $this->after_image_description,
                    ]);
                }
            }

            // If FAQ section is active or business selected for FAQ, reload FAQs for the selected language
            if ($this->selectedBusinessForFAQ) {
                $this->loadBusinessFAQs();
            }
        }
    }

    public function updated($propertyName)
    {
        $this->touchedFields[$propertyName] = true;

        // Validate only touched fields in real-time
        $this->validateOnly($propertyName, $this->getValidationRules());
    }

    protected function loadInitialData()
    {
        $this->lang_id = getCurrentLanguageID();
        $this->loadCategories();
        $this->loadLanguages();
        $this->loadCountries();
        $this->loadBusinesses();
        $this->loadPricingOptions();
    }

    protected function loadCategories()
    {
        $this->categories = Category::with(['categoryTranslations' => function ($query) {
            $query->where('lang_id', $this->lang_id);
        }])->whereHas('categoryTranslations', function ($query) {
            $query->where('lang_id', $this->lang_id);
        })->get();
    }

    // Show Add URL Form
    public function showAddUrlForm()
    {

        $this->showUrlForm = true;
        $this->resetUrlForm();
    }

    public function cancelAddUrl()
    {
        $this->showUrlForm = false;
        $this->resetUrlForm();
    }
    public function resetUrlForm()
    {
        $this->selectedCountryForUrl = '';
        $this->newWebsiteUrl = '';
        $this->countryIsAffiliate = true;
        $this->resetValidation(['selectedCountryForUrl', 'newWebsiteUrl']);
    }

    public function addCountryWebsiteUrl()
    {
        $selectedId = $this->selectedCountryForUrl;
        $countryId = null;
        if (Country::where('id', $selectedId)->exists()) {
            $countryId = $selectedId;
        } else {
            $lang = Language::find($selectedId);
            if ($lang && $lang->country_id) {
                $countryId = $lang->country_id;
            }
        }

        $this->validate([
            'selectedCountryForUrl' => 'required',
            'newWebsiteUrl' => 'required|url',
        ]);

        if (!$countryId) {
            $this->addError('selectedCountryForUrl', 'Please select a valid country/region.');
            return;
        }

        // Check if URL already exists for this country
        if (isset($this->countryWebsiteUrls[$countryId])) {
            $existingUrls = $this->countryWebsiteUrls[$countryId];
            if (is_array($existingUrls)) {
                foreach ($existingUrls as $existing) {
                    if (is_array($existing) && $existing['url'] === $this->newWebsiteUrl) {
                        $this->addError('newWebsiteUrl', 'This URL already exists for the selected country/region.');
                        return;
                    }
                }
            }
        }

        // Add the new URL
        if (!isset($this->countryWebsiteUrls[$countryId])) {
            $this->countryWebsiteUrls[$countryId] = [];
        }

        $this->countryWebsiteUrls[$countryId][] = [
            'url' => $this->newWebsiteUrl,
            'is_affiliate' => $this->countryIsAffiliate,
            'status' => 1
        ];

        $this->showUrlForm = false;
        $this->resetUrlForm();

        $this->dispatch('notify', ['message' => 'Country-specific URL added successfully!', 'type' => 'success']);
    }
    public function removeCountryWebsiteUrl($countryId, $index )
    {

        // dd($countryId, $index );
        // Validate parameters
        if (!isset($this->countryWebsiteUrls[$countryId][$index])) {
            $this->dispatch('notify', ['message' => 'URL not found!', 'type' => 'error']);
            return;
        }

        // Remove the URL
        // dd($this->countryWebsiteUrls[$countryId][$index]);
        unset($this->countryWebsiteUrls[$countryId][$index]);

        // Reindex the array to prevent gaps
        $this->countryWebsiteUrls[$countryId] = array_values($this->countryWebsiteUrls[$countryId]);

        // Remove country entry if no URLs left
        if (empty($this->countryWebsiteUrls[$countryId])) {
            unset($this->countryWebsiteUrls[$countryId]);
        }

        // dd('After removal', $this->countryWebsiteUrls);


        // Show success message
        $this->dispatch('notify', ['message' => 'URL removed successfully!', 'type' => 'success']);
    }


    protected function loadLanguages()
    {
        $this->languages = Language::all();
    }

    protected function loadPricingOptions()
    {
        $lang_id = getCurrentLanguageID();
        $this->pricingOptions = PricingOption::with(['translations' => function ($query) use ($lang_id) {
            $query->where('lang_id', $lang_id);
        }])->where('status', 1)->get();
    }

    protected function loadCountries()
    {
        $this->countries = Country::all();
    }

    protected function loadBusinesses()
    {
        $this->businesses = Business::whereHas('translations', function ($query) {
            $query->where([['lang_id', $this->lang_id], ['status', 1]]);
        })->with(['translations' => function ($query) {
            $query->where('lang_id', $this->lang_id);
        }])->get();
        $this->dispatch('businessLoaded');
    }

    public function updatedCountrySearch()
    {
        $this->countries = Country::when($this->countrySearch, function ($query) {
            $query->where('name', 'like', '%' . $this->countrySearch . '%');
        })
            ->select('id', 'name')
            ->get();
    }
    public function toggleCountrySelection($countryId)
    {
        if (($key = array_search($countryId, $this->selectedCountries)) !== false) {
            unset($this->selectedCountries[$key]);
            $this->selectedCountries = array_values($this->selectedCountries);

            if ($this->selectedCountry == $countryId) {
                $this->selectedCountry = null;
                $this->selectedCountryName = null;
            }
        } else {
            $this->selectedCountries[] = $countryId;

            if ($this->selectedCountry === null) {
                $this->updateSelectedCountry($countryId);
            }
        }
    }
    public function updateSelectedCountry($countryId = null)
    {
        $countryId = $countryId ?: $this->selectedCountry;

        if ($countryId) {
            $this->selectedCountry = $countryId;
            $country = collect($this->countries)->firstWhere('id', $countryId);
            $this->selectedCountryName = $country ? $country->name : null;

            if ($this->businessId) {
                $this->loadCountrySpecificData($countryId);
            }
        }
    }
    protected function loadCountrySpecificData($countryId)
    {
        if ($this->businessId) {
            $websiteData = BusinessWebsite::where('business_id', $this->businessId)
                ->where('country_id', $countryId)
                ->first();

            $this->websiteUrls = $websiteData ? [$websiteData->website_url] : [''];
        }
    }
    public function selectAllCountries()
    {
        $this->selectedCountries = collect($this->countries)->pluck('id')->toArray();

        if ($this->selectedCountry === null && !empty($this->selectedCountries)) {
            $this->updateSelectedCountry($this->selectedCountries[0]);
        }
    }

    public function clearAllCountries()
    {
        $this->selectedCountries = [];
        $this->selectedCountry = null;
        $this->selectedCountryName = null;
    }

    public function toggleAllCountries()
    {
        if ($this->active_all_countries == 1) {
            $this->selectAllCountries();
        } elseif (empty($this->selectedCountries) && collect($this->countries)->isNotEmpty()) {
            $this->toggleCountrySelection($this->countries[0]->id);
        }
    }
    public function addWebsiteUrl()
    {
        $this->websiteUrls[] = '';
    }
    public function removeWebsiteUrl($index)
    {
        if (count($this->websiteUrls) > 1) {
            unset($this->websiteUrls[$index]);
            $this->websiteUrls = array_values($this->websiteUrls);
        }
    }
    public function render()
    {
        return view('livewire.business-form', [
            'countries' => $this->countries, // Pass the countries data to the Blade view
        ]);
    }
    public function showAddForm()
    {
        $this->resetForm();
        $this->addbusiness = false;
        $this->editMode = true;
        $this->countryIsAffiliate = true;
        $this->is_affiliate_partner = 0;
        // Dispatch an event to trigger Select2 initialization
        $this->dispatch('showForm');
    }
    public function editBusiness($id)
    {
        $this->resetForm();
        $this->editMode = true;
        $this->addbusiness = false;
        $this->businessId = $id;
        $business = Business::with(['translations', 'languages', 'countries', 'websites', 'pricingOptions', 'features'])->findOrFail($id);
        // Set the selected countries (IDs) for the business
        $this->selectedCountries = $business->countries->pluck('id')->toArray();
        $this->active_all_countries = $business->active_all_countries;
        // Set selected pricing options and features
        $this->selectedPricingOptions = $business->pricingOptions->pluck('id')->toArray();
        $this->lang_supported = $business->languages->pluck('id')->toArray();
        $this->selected_category = $business->category_id ?? null;
        if ($this->selected_category) {
            $this->loadCategoryTopics($this->selected_category);
            $this->loadCategoryFeatures($this->selected_category);
            $this->selectedFeatures = $business->features->pluck('id')->toArray();
        }
        // Fetch the translation data for the selected language
        $translation = $business->translations->firstWhere('lang_id', $this->lang_id)
            ?? $business->translations->first();
        $this->status = (int) $business->status;
        $this->name = $translation->name ?? '';
        $this->affiliate_partner = $business->affiliate_partner;
        $this->affiliate_link = $business->affiliate_link;
        $this->is_affiliate =(bool) $business->is_affiliate ?? '';
        $this->meta_title = $business->meta_title;
        $this->meta_description = $business->meta_description;
        $this->icon_id = $business->icon_id;
        $this->image_id = $business->image_id;

        //Add this line to load business images array from
        $this->business_images = $business->business_images ?? [];

        $this->headquaters = $translation->headquarters ?? '';
        $this->year_found = $business->year_found;
        $this->languages_supported = $translation->lang_id ?? $this->lang_id;
        $this->support_options = $translation->support_options ?? '';
        $this->business_description = $translation->description ?? '';
        $this->short_description = $translation->short_description ?? '';
        $this->after_image_description = $translation->after_image_description ?? '';
        $this->permanent_url = $business->permanent_url ?? '';
        $this->slug = $translation->slug ?? '';
        $this->is_affiliate_partner = $business->is_affiliate ? 1 : 0;
        $this->primary_keywords = $translation->primary_keywords ?? '';
        $this->secondary_keywords = $translation->secondary_keywords ?? '';
        $this->long_tail_keywords = $translation->long_tail_keywords ?? '';
        $this->high_intent_keywords = $translation->high_intent_keywords ?? '';
        // Load website URLs grouped by country
        $this->countryWebsiteUrls = [];
        foreach ($business->websites as $website) {
            if (!isset($this->countryWebsiteUrls[$website->country_id])) {
                $this->countryWebsiteUrls[$website->country_id] = [];
            }

            $this->countryWebsiteUrls[$website->country_id][] = [
                'url' => $website->website_url,
                'is_affiliate' => $website->is_affiliate ?? false,
                'status' => $website->status ?? 1
            ];
        }

        // Automatically select the first country (if any) to display its URL form
        if (!empty($this->selectedCountries)) {
            $this->updateSelectedCountry($this->selectedCountries[0]);
        }
        // Dispatch events to update Select2 components
        $this->dispatch('showForm');
        $this->dispatch('pricingOptionsLoaded', options: $this->selectedPricingOptions);
        $this->dispatch('featuresLoaded', options: $this->selectedFeatures);
        $this->dispatch('businessLoaded');
    }

    //Save The Business Images
    public function updatedNewBusinessImages()
    {
        $totalImages = count($this->business_images) + count($this->new_business_images);

        if ($totalImages > 5) {
            $this->addError('new_business_images', 'Maximum 5 images allowed. You already have ' . count($this->business_images) . ' images.');
            $this->new_business_images = array_slice($this->new_business_images, 0, 5 - count($this->business_images));
            return;
        }

        $this->resetErrorBag('new_business_images');
    }

    // Save business images
    public function BusinessImageSave()
    {
        $totalImages = count($this->business_images) + count($this->new_business_images);

        if ($totalImages > 5) {
            $this->addError('new_business_images', 'Maximum 5 images allowed.');
            return;
        }

        $this->validate([
            'new_business_images.*' => 'nullable|image|max:2048',
        ]);

        $storedNewImages = [];
        foreach ($this->new_business_images as $image) {
            if (is_object($image)) {
                $fileName = $this->storeFile($image, 'business_gallery');
                $storedNewImages[] = $fileName;
            }
        }

        // Merge existing with new images
        $allImages = array_merge($this->business_images, $storedNewImages);

        if ($this->businessId) {
            $business = Business::find($this->businessId);
            if ($business) {
                $business->business_images = $allImages;
                $business->save();
                session()->flash('success', 'Images saved successfully.');
            }
        }

        $this->business_images = $allImages;
        $this->new_business_images = []; // Clear new uploads
    }

    // Remove business image
    public function RemoveBusniessImage($index)
    {
        unset($this->business_images[$index]);
        $this->business_images = array_values($this->business_images);

        // Update database immediately
        if ($this->businessId) {
            $business = Business::find($this->businessId);
            if ($business) {
                $business->business_images = $this->business_images;
                $business->save();
            }
        }
    }

    // Remove new uploaded image (before save)
    public function removeNewImage($index)
    {
        unset($this->new_business_images[$index]);
        $this->new_business_images = array_values($this->new_business_images);
        $this->resetErrorBag('new_business_images');
    }

    public function storeBusiness()
    {
        if (empty($this->slug) && !empty($this->name)) {
            $this->slug = Str::slug($this->name);
        }

        // Mark all fields as touched before validation
        foreach (array_keys($this->getValidationRules()) as $field) {
            $this->touchedFields[$field] = true;
        }

        $this->validateForm();

        $this->isSubmitting = true;

        try {
            DB::beginTransaction();

            $business = $this->createBusiness();
            $this->createBusinessTranslation($business);

            $this->syncBusinessRelationships($business);

            DB::commit();

            $this->isSubmitting = false;
            session()->flash('success', 'Business saved successfully.');
            return redirect()->route('business');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->isSubmitting = false;
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
        }
    }

    public function updateBusiness()
    {
        if (empty($this->slug) && !empty($this->name)) {
            $this->slug = Str::slug($this->name);
        }

        // Mark all fields as touched before validation
        foreach (array_keys($this->getValidationRules()) as $field) {
            $this->touchedFields[$field] = true;
        }

        $this->validateForm();
        $this->isSubmitting = true;

        try {
            $business = Business::findOrFail($this->businessId);

            DB::beginTransaction();
            // dd('State before saving:', $this->countryWebsiteUrls);

            $this->updateBusinessData($business);
            $this->updateBusinessTranslation($business);

            $this->syncBusinessRelationships($business);

            $this->saveTopicDescriptions();

            DB::commit();

            $this->editMode = false;
            $this->isSubmitting = false;
            session()->flash('success', 'Business updated successfully.');

            return redirect()->route('business');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->isSubmitting = false;
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
        }
    }


    public function saveTopicDescriptions()
    {
        if (!$this->businessId || empty($this->topicDescriptions)) {
            return;
        }

        foreach ($this->topicDescriptions as $topicId => $description) {
            BusinessTopicDescription::updateOrCreate(
                [
                    'business_id' => $this->businessId,
                    'topic_id' => $topicId,
                ],
                [
                    'description' => $description,
                ]
            );
        }
    }

    protected function getValidationRules()
    {
        return [
            'name' => [
                'required',
                'string',
                'max:191',
                Rule::unique('business_translations', 'name')
                    ->where('lang_id', $this->lang_id)
                    ->ignore($this->businessId, 'business_id'),
            ],
            'affiliate_partner' => 'nullable|string|max:191',
            'countryIsAffiliate' => 'boolean',
            'affiliate_link' => 'nullable|url|max:191',
            'icon_file' => 'nullable|mimes:png,svg|max:2048',
            'image_file' => 'nullable|mimes:jpg,png,svg|max:2048',
            'active_all_countries' => 'required|boolean',
            'headquaters' => 'nullable|string|max:191',
            'languages_supported' => 'required',
            'support_options' => 'nullable|string',
            'website_url' => 'nullable|url',
            'selectedCountries' => (int)$this->active_all_countries === 1 ? 'nullable|array' : 'required|array|min:1',
            'year_found' => 'nullable|digits:4|integer|min:1900|max:' . date('Y'),
            'meta_title' => 'nullable|string|max:191',
            'meta_description' => 'nullable|string|max:255',
'selected_category' => 'required|exists:categories,id',
            'business_description' => 'nullable|string',
            'short_description' => 'nullable|string',
            'after_image_description' => 'nullable|string',
            'slug' => [
                'required',
                'string',
                'max:191',
                'regex:/^[a-zA-Z0-9\-_]+$/',
                Rule::unique('business_translations', 'slug')->ignore($this->businessId, 'business_id'),
            ],
            'countryWebsiteUrls' => 'nullable',
            'features' => 'nullable',
            'status' => 'boolean',
            'is_affiliate_partner' => 'boolean',
            'newWebsiteUrl' => 'nullable|url',
            'selectedPricingOptions' => 'nullable|array',
            'selectedFeatures' => 'nullable|array',
            'primary_keywords' => 'nullable|string|max:500',
            'secondary_keywords' => 'nullable|string|max:1000',
            'long_tail_keywords' => 'nullable|string|max:1000',
            'high_intent_keywords' => 'nullable|string|max:1000',
        ];
    }

    protected function validateForm()
    {
        return $this->validate($this->getValidationRules());
    }

    // Method to check if a field has an error and was touched
    public function hasError($field)
    {
        return isset($this->touchedFields[$field]) && $this->getErrorBag()->has($field);
    }

    protected function createBusiness()
    {
        // dd($this);
        // Handle file uploads
        $iconPath = null;
        $imagePath = null;

        try {
            if ($this->icon_file) {
                $iconPath = $this->storeFile($this->icon_file, 'business_icon');
                // Log the file path for debugging
                Log::info("Icon file stored at: " . $iconPath);
            }

            if ($this->image_file) {
                $imagePath = $this->storeFile($this->image_file, 'business_image');
                // Log the file path for debugging
                Log::info("Image file stored at: " . $imagePath);
            }
        } catch (\Exception $e) {
            session()->flash('error', 'Upload Error: ' . $e->getMessage());
        }

        $isAffVal = (int) $this->is_affiliate;
        if (!empty($this->affiliate_link)) {
            $isAffVal = 1;
        }
        if (!empty($this->countryWebsiteUrls)) {
            foreach ($this->countryWebsiteUrls as $cUrls) {
                if (is_array($cUrls)) {
                    foreach ($cUrls as $u) {
                        if (is_array($u) && !empty($u['is_affiliate'])) {
                            $isAffVal = 1;
                            break 2;
                        }
                    }
                }
            }
        }

        return Business::create([
            'affiliate_partner' => $isAffVal ? ($this->affiliate_partner ?: 'partner') : null,
            'affiliate_link' => $this->affiliate_link,
            'is_affiliate' => $isAffVal,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'category_id' => $this->selected_category,
            'active_all_countries' => $this->active_all_countries,
            'icon_id' => $iconPath,
            'image_id' => $imagePath,
            'languages_supported' => $this->languages_supported,
            'created_by' => auth()->id(),
            'year_found' => $this->year_found,
            'permanent_url' => $this->permanent_url,
            'status' => (bool)$this->status
        ]);
    }

    protected function createBusinessTranslation($business)
    {
        $slug = $this->slug ? Str::slug($this->slug) : Str::slug($this->name);
        $business->translations()->create([
            'name' => $this->name,
            'slug' => $slug,
            'lang_id' => $this->languages_supported,
            'headquarters' => $this->headquaters,
            'support_options' => $this->support_options,
            'description' => $this->business_description,
            'short_description' => $this->short_description,
                    'long_preview_description' => $this->long_preview_description,
            'after_image_description' => $this->after_image_description,
            'primary_keywords' => $this->primary_keywords,
            'secondary_keywords' => $this->secondary_keywords,
            'long_tail_keywords' => $this->long_tail_keywords,
            'high_intent_keywords' => $this->high_intent_keywords,
            'status' => 1
        ]);
    }

    protected function updateBusinessData($business)
    {
        // Handle file uploads
        $iconPath = $business->icon_id;
        $imagePath = $business->image_id;

        try {
            if ($this->icon_file) {
                // Delete the old file if it exists
                if ($business->icon_id && Storage::disk('public')->exists($business->icon_id)) {
                    Storage::disk('public')->delete($business->icon_id);
                    Log::info("Deleted old icon file: " . $business->icon_id);
                }
                $iconPath = $this->storeFile($this->icon_file, 'business_icon');
                Log::info("Updated icon file stored at: " . $iconPath);
            }

            if ($this->image_file) {
                // Delete the old file if it exists
                if ($business->image_id && Storage::disk('public')->exists($business->image_id)) {
                    Storage::disk('public')->delete($business->image_id);
                    Log::info("Deleted old image file: " . $business->image_id);
                }
                $imagePath = $this->storeFile($this->image_file, 'business_image');
                Log::info("Updated image file stored at: " . $imagePath);
            }
        } catch (\Exception $e) {
            session()->flash('error', 'Upload Error: ' . $e->getMessage());
        }

        $isAffVal = (int) $this->is_affiliate;
        if (!empty($this->affiliate_link)) {
            $isAffVal = 1;
        }
        if (!empty($this->countryWebsiteUrls)) {
            foreach ($this->countryWebsiteUrls as $cUrls) {
                if (is_array($cUrls)) {
                    foreach ($cUrls as $u) {
                        if (is_array($u) && !empty($u['is_affiliate'])) {
                            $isAffVal = 1;
                            break 2;
                        }
                    }
                }
            }
        }

        $business->update([
            'affiliate_partner' => $isAffVal ? ($this->affiliate_partner ?: 'partner') : null,
            'affiliate_link' => $this->affiliate_link,
            'is_affiliate' => $isAffVal,
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'category_id' => $this->selected_category,
            'active_all_countries' => $this->active_all_countries,
            'icon_id' => $iconPath,
            'image_id' => $imagePath,
            'languages_supported' => $this->languages_supported,
            'year_found' => $this->year_found,
            'permanent_url' => $this->permanent_url,
            'status' => (bool)$this->status
        ]);
    }

    protected function updateBusinessTranslation($business)
    {
        $slug = $this->slug ? Str::slug($this->slug) : Str::slug($this->name);
        $business->translations()->updateOrCreate(
            ['business_id' => $business->id, 'lang_id' => $this->languages_supported],
            [
                'name' => $this->name,
                'slug' => $slug,
                'headquarters' => $this->headquaters,
                'support_options' => $this->support_options,
                'description' => $this->business_description,
                'short_description' => $this->short_description,
                    'long_preview_description' => $this->long_preview_description,
                'after_image_description' => $this->after_image_description,
                'primary_keywords' => $this->primary_keywords,
                'secondary_keywords' => $this->secondary_keywords,
                'long_tail_keywords' => $this->long_tail_keywords,
                'high_intent_keywords' => $this->high_intent_keywords,
                'status' => 1
            ]
        );
    }

    protected function syncBusinessRelationships($business)
    {
        // Sync country relationships
        $business->countries()->sync((int)$this->active_all_countries === 1 ? [] : ($this->selectedCountries ?? []));

        // Sync features
        $business->features()->sync($this->selectedFeatures);

        // Sync supported languages
        $business->supportedLanguages()->sync($this->lang_supported);


        $business->websites()->delete();


        // Sync website URLs for each country
        if (!empty($this->countryWebsiteUrls)) {
            // First, delete existing URLs for this business


            // dd('To save in DB:', $this->countryWebsiteUrls);


            foreach ($this->countryWebsiteUrls as $countryId => $urlsArray) {
                if (empty($urlsArray)) continue;

                // Handle multiple URLs per country
                foreach ($urlsArray as $urlData) {
                    if (is_array($urlData) && !empty($urlData['url'])) {
                        $websiteUrl = str_replace('\/', '/', $urlData['url']);
                        $isAffiliate = $urlData['is_affiliate'] ?? false;

                        // Create new website URL record
                        $business->websites()->create([
                            'business_id' => $business->id,
                            'country_id' => $countryId,
                            'website_url' => $websiteUrl,
                            'is_affiliate' => $isAffiliate,
                            'status' => $urlData['status'] ?? 1
                        ]);
                    }
                }
            }
        }
    }
    public function updatedAffiliateLink($value)
    {
        // Auto-detect if URL looks like an affiliate link
        $affiliateKeywords = ['affiliate', 'aff', 'ref', 'partner', 'track', 'click', 'utm_'];

        foreach ($affiliateKeywords as $keyword) {
            if (stripos($value, $keyword) !== false) {
                $this->is_affiliate_partner = 1;
                break;
            }
        }
    }
    protected function storeFile($file, $directory)
    {
        if (!$file || !$file->isValid()) {
            throw new \Exception("Invalid file upload.");
        }
        try {
            $filename = time() . '_' . \Str::random(10) . '.' . $file->getClientOriginalExtension();
            $destinationPath = public_path($directory);
            if (!\File::exists($destinationPath)) {
                \File::makeDirectory($destinationPath, 0755, true);
            }
            $fullPath = $destinationPath . '/' . $filename;
            // Instead of copy(), use file_get_contents + file_put_contents
            $contents = file_get_contents($file->getRealPath());
            if ($contents === false || strlen($contents) === 0) {
                throw new \Exception("Uploaded file is empty or unreadable.");
            }
            file_put_contents($fullPath, $contents);
            return $directory . '/' . $filename;
        } catch (\Exception $e) {
            throw new \Exception("Upload failed: " . $e->getMessage());
        }
    }



    public function deleteBusiness($id)
    {
        try {
            DB::beginTransaction();

            $business = Business::findOrFail($id);
            $business->countries()->detach();
            $business->languages()->detach();
            $business->features()->detach();
            $business->pricingOptions()->detach();
            $business->products()->detach();


            // Delete one-to-many related models
            $business->translations()->delete();
            $business->websites()->delete();
            $business->wishlists()->delete();
            $business->reviews()->delete();

            // Delete media files
            if ($business->icon_id && Storage::disk('public')->exists($business->icon_id)) {
                Storage::disk('public')->delete($business->icon_id);
            }

            if ($business->image_id && Storage::disk('public')->exists($business->image_id)) {
                Storage::disk('public')->delete($business->image_id);
            }

            // Delete the business
            $business->delete();

            DB::commit();

            session()->flash('success', 'Business deleted successfully.');
            return redirect()->route('business');
        } catch (\Exception $e) {
            DB::rollBack();
            session()->flash('error', 'An error occurred: ' . $e->getMessage());
        }
    }

    public function resetForm()
    {
        $this->reset([
            'name',
            'website_url',
            'websiteUrls',
            'affiliate_partner',
            'affiliate_link',
            'is_affiliate_partner',
            'business_description',
            'features',
            'headquaters',
            'year_found',
            'languages_supported',
            'support_options',
            'permanent_url',
            'meta_title',
            'meta_description',
            'selected_category',
            'icon_file',
            'image_file',
            'icon_id',
            'image_id',
            'selectedCountries',
            'selectedCountry',
            'selectedCountryName',
            'businessId',
            'editMode',
            'isSubmitting',
            'selectedPricingOptions',
            'categoryFeatures',
            'selectedFeatures',
        ]);
        $this->is_affiliate_partner = true;
        $this->affiliate_link = '';
        $this->websiteUrls = [''];
        $this->features = ['', '', ''];
       $this->languages_supported = 1;
        $this->active_all_countries = 1;
        $this->loadCountries();
    }

    // AI Auto-fill methods (stubs)
    public function autoFillCountryData()
    {
        // Implement AI auto-fill for country data
        $this->dispatch('notify', ['message' => 'Auto-fill for country data will be implemented']);
    }





    public function setFieldIdAndOpenModal($fieldType, $modalId, $businessId)
    {
        $this->dispatch('openBusinessAiModal', [
            'fieldType' => $fieldType,
            'modalId' => $modalId,
            'businessId' => $businessId,
        ]);
    }



    public function autoFillFeatures()
    {
        // Implement AI auto-fill for features
        $this->dispatch('notify', ['message' => 'Auto-fill for features will be implemented']);
    }
    public function autoFillCompanyInfo()
    {
        // Implement AI auto-fill for company info
        $this->dispatch('notify', ['message' => 'Auto-fill for company info will be implemented']);
    }

    public function fullAutoFill()
    {
        // Implement full AI auto-fill
        $this->dispatch('notify', ['message' => 'Full auto-fill will be implemented']);
    }


    // FAQ
    public function manageFAQs($businessId)
{
    $this->selectedBusinessForFAQ = $businessId;
    $this->loadBusinessFAQs();
    $this->showFAQSection = true;
    
    // Hide other sections if they're open
    $this->addbusiness = false;
    $this->editMode = false;
    $this->isSubmitting = false;
    // $this->showEditForm = false;
    // $this->showTranslateForm = false;
}

public function loadBusinessFAQs()
{
    if (!$this->selectedBusinessForFAQ) return;
    
    $this->businessFaqCategories = BusinessFaqCategory::where('business_id', $this->selectedBusinessForFAQ)
        ->ordered()
        ->get()
        ->toArray();

    $this->businessFAQs = BusinessFaq::where('business_id', $this->selectedBusinessForFAQ)
        ->with(['translations', 'category'])
        ->ordered()
        ->get()
        ->map(function($faq, $index) {
            $translation = $faq->translations->firstWhere('lang_id', $this->lang_id)
                ?? $faq->translations->first();
            return [
                'id' => $faq->id,
                'business_faq_category_id' => $faq->business_faq_category_id,
                'category_name' => $faq->category->name ?? 'General',
                'question' => $translation->question ?? '',
                'answer' => $translation->answer ?? '',
                'position' => $faq->position,
                'status' => $faq->status
            ];
        })
        ->toArray();
}

public function addFaqCategory()
{
    $this->validate([
        'newCategoryName' => 'required|string|max:100',
    ]);

    if (!$this->selectedBusinessForFAQ) return;

    $nextPos = BusinessFaqCategory::where('business_id', $this->selectedBusinessForFAQ)->max('position') + 1;
    BusinessFaqCategory::create([
        'business_id' => $this->selectedBusinessForFAQ,
        'name' => trim($this->newCategoryName),
        'position' => $nextPos,
        'status' => 1
    ]);

    $this->newCategoryName = '';
    $this->loadBusinessFAQs();
    session()->flash('message', 'FAQ Category added successfully!');
}

public function deleteFaqCategory($catId)
{
    if (!$this->selectedBusinessForFAQ) return;
    $cat = BusinessFaqCategory::where('business_id', $this->selectedBusinessForFAQ)->find($catId);
    if ($cat) {
        BusinessFaq::where('business_faq_category_id', $catId)->update(['business_faq_category_id' => null]);
        $cat->delete();
        $this->loadBusinessFAQs();
        session()->flash('message', 'FAQ Category deleted successfully!');
    }
}

public function addFAQ()
{
    $this->validate([
        'faqQuestion' => 'required|string|max:500',
        'faqAnswer' => 'required|string|max:2000',
    ]);
    
    if (!$this->selectedBusinessForFAQ) return;
    
    DB::transaction(function () {
        // Get next position
        $nextPosition = BusinessFaq::where('business_id', $this->selectedBusinessForFAQ)
            ->max('position') + 1;
        
        // Create FAQ
        $faq = BusinessFaq::create([
            'business_id' => $this->selectedBusinessForFAQ,
            'business_faq_category_id' => !empty($this->faqCategoryId) ? $this->faqCategoryId : null,
            'position' => $nextPosition,
            'status' => 1
        ]);
        
        // Create translation
        BusinessFaqTranslation::create([
            'business_faq_id' => $faq->id,
            'lang_id' => $this->lang_id,
            'question' => $this->faqQuestion,
            'answer' => $this->faqAnswer
        ]);
    });
    
    $this->resetFAQForm();
    $this->loadBusinessFAQs();
    
    session()->flash('message', 'FAQ added successfully!');
}

public function editFAQ($faqId)
{
    $faq = BusinessFaq::with('translations')->find($faqId);
    
    if (!$faq) return;
    
    $translation = $faq->translations->firstWhere('lang_id', $this->lang_id)
        ?? $faq->translations->first();
    
    $this->editingFAQId = $faqId;
    $this->faqCategoryId = $faq->business_faq_category_id;
    $this->faqQuestion = $translation->question ?? '';
    $this->faqAnswer = $translation->answer ?? '';
}

public function updateFAQ()
{
    $this->validate([
        'faqQuestion' => 'required|string|max:500',
        'faqAnswer' => 'required|string|max:2000',
    ]);
    
    if (!$this->editingFAQId) return;

    $faqObj = BusinessFaq::find($this->editingFAQId);
    if ($faqObj) {
        $faqObj->update(['business_faq_category_id' => !empty($this->faqCategoryId) ? $this->faqCategoryId : null]);
    }
    
    DB::transaction(function () {
        // Update or create translation
        BusinessFaqTranslation::updateOrCreate(
            [
                'business_faq_id' => $this->editingFAQId,
                'lang_id' => $this->lang_id
            ],
            [
                'question' => $this->faqQuestion,
                'answer' => $this->faqAnswer
            ]
        );
    });
    
    $this->resetFAQForm();
    $this->loadBusinessFAQs();
    
    session()->flash('message', 'FAQ updated successfully!');
}

public function deleteFAQ($faqId)
{
    DB::transaction(function () use ($faqId) {
        $faq = BusinessFaq::find($faqId);
        if (!$faq) return;
        
        $deletedPosition = $faq->position;
        
        // Delete the FAQ (translations will be deleted automatically due to cascade)
        $faq->delete();
        
        // Reorder remaining FAQs
        BusinessFaq::where('business_id', $this->selectedBusinessForFAQ)
            ->where('position', '>', $deletedPosition)
            ->decrement('position');
    });
    
    $this->loadBusinessFAQs();
    
    session()->flash('message', 'FAQ deleted successfully!');
}

public function reorderFAQs($orderedIds)
{
 
    // dd($this->selectedBusinessForFAQ);
    if (!$this->selectedBusinessForFAQ) return;


    DB::transaction(function () use ($orderedIds) {
        foreach ($orderedIds as $index => $faqId) {
            BusinessFaq::where('id', $faqId)
                ->where('business_id', $this->selectedBusinessForFAQ)
                ->update(['position' => $index + 1]);
        }
    });
    
    $this->loadBusinessFAQs();
    
    session()->flash('message', 'FAQ order updated successfully!');
    // dd('here');
}

public function toggleFAQStatus($faqId)
{
    $faq = BusinessFaq::find($faqId);
    if (!$faq) return;
    
    $faq->update(['status' => !$faq->status]);
    $this->loadBusinessFAQs();
    
    $status = $faq->status ? 'activated' : 'deactivated';
    session()->flash('message', "FAQ {$status} successfully!");
}

public function cancelFAQEdit()
{
    $this->resetFAQForm();
}

public function closeFAQSection()
{
    $this->showFAQSection = false;
    $this->resetFAQForm();
    $this->selectedBusinessForFAQ = null;
    $this->businessFAQs = [];
}

public function uploadFaqJson(): void
    {
        $raw = trim($this->faqJsonData);

        if ($raw === '') {
            $this->faqJsonApplyStatus = 'error';
            $this->faqJsonApplyMessage = 'Please paste JSON content first.';
            return;
        }

        if (!$this->selectedBusinessForFAQ) {
            $this->faqJsonApplyStatus = 'error';
            $this->faqJsonApplyMessage = 'No business selected for FAQ.';
            return;
        }

        $items = json_decode($raw, true);

        if (!is_array($items)) {
            $this->faqJsonApplyStatus = 'error';
            $this->faqJsonApplyMessage = 'Invalid JSON format. Expected an array of FAQ objects.';
            return;
        }

        $addedCount = 0;

        DB::transaction(function () use ($items, &$addedCount) {
            // Delete old FAQs and FAQ categories on new upload to cleanly replace them
            $oldFaqIds = BusinessFaq::where('business_id', $this->selectedBusinessForFAQ)->pluck('id');
            BusinessFaqTranslation::whereIn('business_faq_id', $oldFaqIds)->delete();
            BusinessFaq::where('business_id', $this->selectedBusinessForFAQ)->delete();
            BusinessFaqCategory::where('business_id', $this->selectedBusinessForFAQ)->delete();

            $currentPosition = 0;

            foreach ($items as $item) {
                if (!is_array($item)) continue;

                $question = trim($item['question'] ?? $item['faqQuestion'] ?? $item['q'] ?? '');
                $answer = trim($item['answer'] ?? $item['faqAnswer'] ?? $item['a'] ?? '');
                $categoryName = trim($item['category'] ?? $item['category_name'] ?? $item['cat'] ?? '');

                if (empty($question) || empty($answer)) continue;

                $categoryId = null;
                if (!empty($categoryName)) {
                    $catObj = BusinessFaqCategory::where('business_id', $this->selectedBusinessForFAQ)
                        ->whereRaw('LOWER(name) = ?', [strtolower($categoryName)])
                        ->first();
                    if (!$catObj) {
                        $nextCatPos = (BusinessFaqCategory::where('business_id', $this->selectedBusinessForFAQ)->max('position') ?? 0) + 1;
                        $catObj = BusinessFaqCategory::create([
                            'business_id' => $this->selectedBusinessForFAQ,
                            'name'        => $categoryName,
                            'position'    => $nextCatPos,
                            'status'      => 1
                        ]);
                    }
                    $categoryId = $catObj->id;
                }

                $currentPosition++;

                $faq = BusinessFaq::create([
                    'business_id' => $this->selectedBusinessForFAQ,
                    'business_faq_category_id' => $categoryId,
                    'position' => $currentPosition,
                    'status' => 1
                ]);

                BusinessFaqTranslation::create([
                    'business_faq_id' => $faq->id,
                    'lang_id' => $this->lang_id,
                    'question' => $question,
                    'answer' => $answer
                ]);

                $addedCount++;
            }
        });

        if ($addedCount > 0) {
            $this->loadBusinessFAQs();
            $this->faqJsonApplyStatus = 'success';
            $this->faqJsonApplyMessage = '✓ Successfully uploaded and created ' . $addedCount . ' FAQ entries.';
            $this->faqJsonData = '';
        } else {
            $this->faqJsonApplyStatus = 'error';
            $this->faqJsonApplyMessage = 'No valid FAQ entries found. Make sure each item has question and answer keys.';
        }
    }

    private function resetFAQForm()
{
    $this->faqQuestion = '';
    $this->faqAnswer = '';
    $this->faqCategoryId = null;
    $this->editingFAQId = null;
    $this->resetValidation(['faqQuestion', 'faqAnswer']);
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
