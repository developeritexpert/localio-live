<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiBatchJob;
use App\Models\AiContentQueue;
use App\Models\AiPrompt;
use App\Models\Business;
use App\Models\BusinessFaq;
use App\Models\BusinessFaqCategory;
use App\Models\BusinessFaqTranslation;
use App\Models\BusinessTranslation;
use App\Models\BusinessUsp;
use App\Models\Category;
use App\Models\Feature;
use App\Models\FeatureTransalte;
use App\Models\CategoryFeatureContent;
use App\Models\WebSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ContentGenerationController extends Controller
{
    const CONTENT_FIELDS = [
        'short_description',
        'long_description',
        'usps',
        'what_is',
        'reviews_description',
        'pros_cons',
        'features',
        'services',
        'faqs',
        'categories',
        'active_countries',
        'rating',
    ];

    const FEATURE_CONTENT_FIELDS = [
        'header',
    ];

    public static array $featureFieldLabels = [
        'header' => 'Header Text',
    ];


    // -------------------------------------------------------------------------
    // FEATURES LIST
    // -------------------------------------------------------------------------
    public function features(Request $request)
    {
        $query = Feature::with([
            'category.translation' => fn($q) => $q->where('lang_id', 1),
            'translations'         => fn($q) => $q->where('lang_id', 1),
        ]);

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('status')) {
            $statusVal = ($request->status === 'active' || $request->status === '1') ? 1 : 0;
            $query->where('status', $statusVal);
        }
        if ($request->filled('search')) {
            $query->whereHas('translations', function ($q) use ($request) {
                $q->where('lang_id', 1)->where('name', 'like', '%' . $request->search . '%');
            });
        }

        $features   = $query->orderBy('id', 'desc')->paginate(30)->withQueryString();
        $featureIds = $features->pluck('id')->toArray();

        $queueItems = AiContentQueue::where('resource_type', 'category_feature')
            ->whereIn('resource_id', $featureIds)
            ->get()
            ->groupBy('resource_id');

        $fieldStatusMap = [];
        foreach ($queueItems as $featureId => $items) {
            foreach ($items as $item) {
                if (!isset($fieldStatusMap[$featureId][$item->content_field]) ||
                    $item->updated_at > $fieldStatusMap[$featureId][$item->content_field]->updated_at) {
                    $fieldStatusMap[$featureId][$item->content_field] = $item;
                }
            }
        }

        $existingContents = CategoryFeatureContent::whereIn('feature_id', $featureIds)
            ->get()
            ->keyBy('feature_id');

        $lastPollAt = Cache::get('ai_batch_last_poll');
        $categories = Category::with(['translation' => fn($q) => $q->where('lang_id', 1)])
            ->orderBy('parent_id')
            ->orderBy('id')
            ->get()
            ->map(function($cat) {
                $catName = $cat->translation?->name ?? ($cat->name ?? ('Category #' . $cat->id));
                $cat->display_name = ($cat->parent_id ? '— ' : '') . $catName;
                return $cat;
            });
        $fields     = self::FEATURE_CONTENT_FIELDS;

        $batchSize = (int) (WebSetting::where('key', 'ai_batch_size')->value('value') ?: 1);

        return view('Admin.content-generation.features', compact(
            'features', 'fieldStatusMap', 'existingContents', 'categories', 'fields', 'lastPollAt', 'batchSize'
        ));
    }

    // -------------------------------------------------------------------------
    // SUBMIT FEATURES BATCH
    // -------------------------------------------------------------------------
    public function submitFeaturesBatch(Request $request)
    {
        $request->validate([
            'feature_ids'   => 'required|array|min:1',
            'feature_ids.*' => 'integer|exists:features,id',
            'fields'        => 'required|array|min:1',
            'fields.*'      => 'string|in:header,top_rated,top_10,pros_cons,explore_comparisons,metatags',
            'provider'      => 'required|in:manual,openai,anthropic',
            'batch_size'    => 'nullable|integer|min:1|max:50',
        ]);

        $provider   = $request->provider;
        $featureIds = array_values(array_unique($request->feature_ids));
        $fields     = $request->fields;

        if ($request->filled('batch_size')) {
            WebSetting::updateOrCreate(['key' => 'ai_batch_size'], ['value' => (int)$request->batch_size]);
        }
        $batchSize = (int) ($request->batch_size ?: (WebSetting::where('key', 'ai_batch_size')->value('value') ?: 1));

        // ---------------------------------------------------------------------
        // MANUAL BATCH WORKFLOW FOR FEATURES (Download/Copy JSON for ChatGPT & Upload Results)
        // ---------------------------------------------------------------------
        if ($provider === 'manual') {
            $chunks = array_chunk($featureIds, $batchSize);
            $createdJobs = [];

            $allFields = self::FEATURE_CONTENT_FIELDS;
            $isAll = empty(array_diff($allFields, $fields));
            $fieldsValue = $isAll ? 'ALL' : array_values($fields);

            foreach ($chunks as $chunk) {
                $featuresData = [];
                $featureModels = Feature::with([
                    'translations'         => fn($q) => $q->where('lang_id', 1),
                    'category.translation' => fn($q) => $q->where('lang_id', 1),
                ])->whereIn('id', $chunk)->get();

                foreach ($chunk as $featId) {
                    $feat = $featureModels->firstWhere('id', $featId);
                    if (!$feat) continue;
                    $fName   = optional($feat->translations->first())->name ?? 'Feature #' . $featId;
                    $catName = optional($feat->category)->translation?->name ?? (optional($feat->category)->name ?? 'General');

                    $featuresData[] = [
                        'feature_id'       => $featId,
                        'feature_name'     => $fName,
                        'category_id'      => $feat->category_id,
                        'category_name'    => $catName,
                        'fields_requested' => $fieldsValue,
                    ];
                }

                $batchJobCode = 'BATCH-FEAT-MANUAL-' . strtoupper(Str::random(8));
                $inputPayload = [
                    'batch_id'       => $batchJobCode,
                    'batch_type'     => 'features',
                    'total_features' => count($featuresData),
                    'features'       => $featuresData,
                ];

                $batchJob = AiBatchJob::create([
                    'provider'      => 'manual',
                    'batch_id'      => $batchJobCode,
                    'prompt_type'   => 'feature:' . implode(',', $fields),
                    'status'        => 'pending',
                    'submitted_at'  => now(),
                    'total_items'   => count($featuresData) * count($fields),
                    'input_payload' => json_encode($inputPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ]);

                foreach ($featuresData as $fItem) {
                    foreach ($fields as $field) {
                        AiContentQueue::create([
                            'batch_job_id'      => $batchJob->id,
                            'resource_type'     => 'category_feature',
                            'resource_id'       => $fItem['feature_id'],
                            'content_field'     => $field,
                            'openai_request_id' => "feat_{$fItem['feature_id']}_{$field}",
                            'status'            => 'pending',
                        ]);
                    }
                }
                $createdJobs[] = $batchJob;
            }

            $countJobs = count($createdJobs);
            return redirect()->route('content-gen.batch-jobs')->with('success', "Created {$countJobs} manual batch job(s) ({$batchSize} features per batch). You can now copy the JSON and upload the results!");
        }

        $apiKey = $provider === 'openai'
            ? optional(WebSetting::where('key', 'openai_api_key')->first())->value
            : optional(WebSetting::where('key', 'anthropic_api_key')->first())->value;

        $model = $provider === 'openai'
            ? (optional(WebSetting::where('key', 'openai_default_model')->first())->value ?: 'gpt-4o')
            : (optional(WebSetting::where('key', 'anthropic_default_model')->first())->value ?: 'claude-opus-4-5');

        if (empty($apiKey)) {
            return back()->with('error', 'No API key configured for ' . ucfirst($provider) . '. Set it in AI Configuration.');
        }

        $requests  = [];
        $queueData = [];

        foreach ($featureIds as $featureId) {
            $feature = Feature::with([
                'translations'         => fn($q) => $q->where('lang_id', 1),
                'category.translation' => fn($q) => $q->where('lang_id', 1),
            ])->find($featureId);
            if (!$feature) continue;

            $featureName  = optional($feature->translations->first())->name ?? 'Feature #' . $featureId;
            $categoryName = optional($feature->category)->translation?->name ?? (optional($feature->category)->name ?? 'General');

            foreach ($fields as $field) {
                $prompt   = AiPrompt::forContentField("feat_{$field}");
                $customId = "feat_{$featureId}_{$field}";

                $inputVariables = [
                    'feature_name'  => $featureName,
                    'category_name' => $categoryName,
                ];

                if ($provider === 'openai') {
                    if ($prompt && $prompt->hasOpenAIPromptId()) {
                        $requests[] = [
                            'custom_id' => $customId,
                            'method'    => 'POST',
                            'url'       => '/v1/responses',
                            'body'      => [
                                'model'  => $model,
                                'prompt' => [
                                    'id'        => $prompt->openai_prompt_id,
                                    'variables' => $inputVariables,
                                ],
                            ],
                        ];
                    } else {
                        $promptText = $prompt
                            ? $prompt->getProcessedPrompt($inputVariables)
                            : $this->defaultFeaturePromptText($field, $featureName, $categoryName);

                        $requests[] = [
                            'custom_id' => $customId,
                            'method'    => 'POST',
                            'url'       => '/v1/chat/completions',
                            'body'      => [
                                'model'           => $model,
                                'messages'        => [
                                    ['role' => 'system', 'content' => 'You are a professional content writer for a business and software directory. Always respond with valid JSON only, no markdown, no explanation.'],
                                    ['role' => 'user',   'content' => $promptText],
                                ],
                                'response_format' => ['type' => 'json_object'],
                            ],
                        ];
                    }
                } else {
                    $promptText = $prompt
                        ? $prompt->getProcessedPrompt($inputVariables)
                        : $this->defaultFeaturePromptText($field, $featureName, $categoryName);

                    $requests[] = [
                        'custom_id' => $customId,
                        'params'    => [
                            'model'      => $model,
                            'max_tokens' => 2000,
                            'system'     => 'You are a professional content writer for a business and software directory. Always respond with valid JSON only, no markdown.',
                            'messages'   => [
                                ['role' => 'user', 'content' => $promptText],
                            ],
                        ],
                    ];
                }

                $queueData[] = [
                    'resource_type'     => 'category_feature',
                    'resource_id'       => $featureId,
                    'content_field'     => $field,
                    'openai_request_id' => $customId,
                    'status'            => 'processing',
                    'prompt_id'         => $prompt?->id,
                ];
            }
        }

        if (empty($requests)) {
            return back()->with('error', 'No valid requests could be built for selected features.');
        }

        try {
            $batchId = $provider === 'openai'
                ? $this->submitOpenAIBatch($apiKey, $requests)
                : $this->submitAnthropicBatch($apiKey, $requests);

            $batchJob = AiBatchJob::create([
                'provider'     => $provider,
                'batch_id'     => $batchId,
                'prompt_type'  => 'feature:' . implode(',', $fields),
                'status'       => 'processing',
                'submitted_at' => now(),
                'total_items'  => count($requests),
            ]);

            foreach ($queueData as $item) {
                $item['batch_job_id'] = $batchJob->id;
                $item['created_at']   = now();
                $item['updated_at']   = now();
                AiContentQueue::create($item);
            }

            return back()->with('success', "Batch submitted for {$batchJob->total_items} feature field(s). Provider: {$provider}. Batch ID: {$batchId}");
        } catch (\Exception $e) {
            Log::error("Feature batch dispatch failed: " . $e->getMessage());
            return back()->with('error', 'Batch submission failed: ' . $e->getMessage());
        }
    }

    public function retryFeatureField(Request $request)
    {
        $request->validate([
            'feature_id' => 'required|integer|exists:features,id',
            'field'      => 'required|string|in:header,top_rated,top_10,pros_cons,explore_comparisons,metatags',
            'provider'   => 'required|in:manual,openai,anthropic',
        ]);

        return $this->submitFeaturesBatch(new Request([
            'feature_ids' => [$request->feature_id],
            'fields'      => [$request->field],
            'provider'    => $request->provider,
        ]));
    }

    public function applyAllFeatureCompleted(Request $request)
    {
        $request->validate(['feature_id' => 'required|integer|exists:features,id']);

        $items = AiContentQueue::where('resource_type', 'category_feature')
            ->where('resource_id', $request->feature_id)
            ->where('status', 'completed')
            ->whereNotNull('result')
            ->get();

        $applied = 0;
        $errors  = [];

        foreach ($items as $item) {
            $data = json_decode($item->result, true);
            if (!is_array($data)) {
                $errors[] = "Field {$item->content_field}: invalid JSON";
                continue;
            }
            try {
                $this->applyResultToRecord($item, $data);
                $applied++;
            } catch (\Exception $e) {
                $errors[] = "Field {$item->content_field}: " . $e->getMessage();
            }
        }

        $total = $items->count();
        $msg   = "Applied {$applied} of {$total} fields to the category feature content.";
        if (!empty($errors)) {
            return back()->with('warning', $msg . ' Errors: ' . implode('; ', $errors));
        }
        return back()->with('success', $msg);
    }

    // -------------------------------------------------------------------------
    // BUSINESSES LIST
    // -------------------------------------------------------------------------
    /**
     * Import businesses via JSON payload (Business name, Business URL).
     */
    public function importJson(Request $request)
    {
        $rawJson = null;
        if ($request->hasFile('json_file')) {
            $rawJson = file_get_contents($request->file('json_file')->getRealPath());
        } elseif ($request->filled('json_data')) {
            $rawJson = trim($request->json_data);
        }

        if (empty($rawJson)) {
            return back()->with('error', 'Please provide JSON data by pasting it or by uploading a .json file.');
        }

        // Clean any markdown code blocks if user pasted ```json ... ```
        $cleanJson = preg_replace('/^```(?:json)?\s*/i', '', $rawJson);
        $cleanJson = preg_replace('/\s*```$/', '', $cleanJson);
        $cleanJson = trim($cleanJson);

        $decoded = json_decode($cleanJson, true);
        if (!is_array($decoded)) {
            // Attempt auto-fix for missing commas between objects (e.g. "}\n{") and trailing commas
            $fixedJson = preg_replace('/\}\s*\{/', '},{', $cleanJson);
            $fixedJson = preg_replace('/,\s*([\]\}])/', '$1', $fixedJson);
            $decoded   = json_decode($fixedJson, true);
        }

        if (!is_array($decoded)) {
            // Attempt line-by-line JSONL parse
            $lines = preg_split('/\r\n|\r|\n/', $cleanJson);
            $jsonlItems = [];
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                $line = rtrim($line, ',');
                $lineDecoded = json_decode($line, true);
                if (is_array($lineDecoded)) {
                    $jsonlItems[] = $lineDecoded;
                }
            }
            if (!empty($jsonlItems)) {
                $decoded = $jsonlItems;
            } else {
                return back()->with('error', 'Invalid JSON syntax: ' . json_last_error_msg());
            }
        }

        // If wrapped in {"businesses": [...]}, {"data": [...]}, {"items": [...]}, or {"results": [...]}
        if (isset($decoded['businesses']) && is_array($decoded['businesses'])) {
            $decoded = $decoded['businesses'];
        } elseif (isset($decoded['data']) && is_array($decoded['data'])) {
            $decoded = $decoded['data'];
        } elseif (isset($decoded['items']) && is_array($decoded['items'])) {
            $decoded = $decoded['items'];
        } elseif (isset($decoded['results']) && is_array($decoded['results'])) {
            $decoded = $decoded['results'];
        } elseif (!empty($decoded) && !isset($decoded[0])) {
            $decoded = [$decoded];
        }

        $defaultCategoryId  = $request->filled('category_id') ? (int)$request->category_id : null;
        $updateExisting     = $request->boolean('update_existing', false);
        $createdCount       = 0;
        $updatedCount       = 0;
        $skippedCount       = 0;
        $skippedBusinesses  = [];
        $errors             = [];

        DB::beginTransaction();
        try {
            foreach ($decoded as $index => $item) {
                if (!is_array($item)) {
                    $skippedCount++;
                    continue;
                }

                // Flexible name and URL resolution (safely coerce scalars so invalid types never abort import)
                $rawName = $item['business'] ?? $item['name'] ?? $item['business_name'] ?? $item['Business name'] ?? $item['businessName'] ?? $item['title'] ?? $item['company'] ?? $item['company_name'] ?? '';
                $rawUrl  = $item['url'] ?? $item['business_url'] ?? $item['Business URL'] ?? $item['businessUrl'] ?? $item['website'] ?? $item['website_url'] ?? $item['domain'] ?? $item['link'] ?? '';

                $name = (is_string($rawName) || is_numeric($rawName)) ? trim((string)$rawName) : '';
                if (mb_strlen($name) > 191) {
                    $name = mb_substr($name, 0, 191);
                }
                // Invalid/malformed URLs become null rather than rejecting the business (can be fixed later by business batch)
                $url = $this->sanitizeBusinessUrl($rawUrl);

                // Resolve primary category or primary subcategory from JSON item (invalid IDs resolve to null without rejecting)
                $assignedCategory = null;
                $rawSub = $item['primary_subcategory_id'] ?? ($item['subcategory_id'] ?? null);
                if (!empty($rawSub) && ($cid = $this->resolveCategoryId($rawSub))) {
                    $assignedCategory = $cid;
                }
                if (!$assignedCategory) {
                    $rawCat = $item['primary_category_id'] ?? ($item['category_id'] ?? null);
                    if (!empty($rawCat) && ($cid = $this->resolveCategoryId($rawCat))) {
                        $assignedCategory = $cid;
                    }
                }
                if (!$assignedCategory && isset($item['categories']) && is_array($item['categories'])) {
                    $nestedSub = $item['categories']['primary_subcategory_id'] ?? ($item['categories']['subcategory_id'] ?? null);
                    if (!empty($nestedSub) && ($cid = $this->resolveCategoryId($nestedSub))) {
                        $assignedCategory = $cid;
                    } else {
                        $nestedCat = $item['categories']['primary_category_id'] ?? ($item['categories']['category_id'] ?? null);
                        if (!empty($nestedCat) && ($cid = $this->resolveCategoryId($nestedCat))) {
                            $assignedCategory = $cid;
                        }
                    }
                }
                if (!$assignedCategory) {
                    $rawCatName = $item['subcategory_name'] ?? ($item['subcategory'] ?? ($item['category_name'] ?? ($item['category'] ?? null)));
                    if (!empty($rawCatName) && ($cid = $this->resolveCategoryId($rawCatName))) {
                        $assignedCategory = $cid;
                    }
                }
                if (!$assignedCategory && !empty($defaultCategoryId) && Category::where('id', $defaultCategoryId)->exists()) {
                    $assignedCategory = (int) $defaultCategoryId;
                }

                // If name is omitted but valid URL is provided, derive name cleanly from domain
                if (empty($name) && !empty($url)) {
                    $parsedHost = parse_url($url, PHP_URL_HOST);
                    if (!empty($parsedHost)) {
                        $cleanHost = preg_replace('#^www\.#i', '', $parsedHost);
                        $hostParts = explode('.', $cleanHost);
                        $name = ucfirst($hostParts[0] ?: $cleanHost);
                    }
                }

                if (empty($name)) {
                    $skippedCount++;
                    $skippedBusinesses[] = "Item #" . ($index + 1) . " (missing business name and valid URL)";
                    continue;
                }

                // Deduplicate strictly by Business Name OR normalized Business URL
                $dedupMatch = $this->findExistingBusinessForDeduplication($name, $url);
                $existingBiz = $dedupMatch['business'];
                $matchReasons = $dedupMatch['reasons'];

                $business = null;

                if ($existingBiz) {
                    $existingName = optional($existingBiz->translations()->where('lang_id', 1)->first())->name
                        ?: optional($existingBiz->translations->first())->name
                        ?: $name;
                    $displayUrl = $url ?: $existingBiz->permanent_url;
                    $bizLabel = $existingName . (!empty($displayUrl) ? " (" . preg_replace('#^https?://(www\.)?#i', '', $displayUrl) . ")" : "");
                    if (!empty($matchReasons)) {
                        $bizLabel .= " — " . implode(' & ', $matchReasons);
                    }

                    if (!$updateExisting) {
                        $skippedCount++;
                        $skippedBusinesses[] = $bizLabel;
                        continue;
                    }

                    $business = $existingBiz;
                    if (!empty($url) && !$this->isUrlOwnedByOtherBusiness($url, $business->id)) {
                        $business->permanent_url = $url;
                    }
                    // Update category/subcategory if valid category provided in JSON
                    if ($assignedCategory) {
                        $business->category_id = $assignedCategory;
                        $catObj = Category::find($assignedCategory);
                        if ($catObj && !empty($catObj->parent_id)) {
                            $business->subCategories()->syncWithoutDetaching([$catObj->parent_id, $assignedCategory]);
                        }
                    }
                    $business->save();

                    if (!empty($name)) {
                        BusinessTranslation::where('business_id', $business->id)
                            ->where('lang_id', 1)
                            ->update(['name' => $name]);
                    }
                    $updatedCount++;
                } else {
                    $baseSlug = Str::slug(str_replace('.', '-', $name));
                    if (empty($baseSlug)) {
                        $baseSlug = 'business-' . time() . '-' . rand(100, 999);
                    }
                    $slug = $baseSlug;
                    $counter = 1;
                    while (BusinessTranslation::where('slug', $slug)->exists()) {
                        $slug = $baseSlug . '-' . $counter;
                        $counter++;
                    }

                    $affLinkInitial = is_string($item['affiliate_link'] ?? ($item['affiliate_url'] ?? '')) ? trim((string)($item['affiliate_link'] ?? ($item['affiliate_url'] ?? ''))) : '';
                    $isAffInitial = (!empty($affLinkInitial) || !empty($item['is_affiliate'])) ? 1 : 0;

                    $business = Business::create([
                        'permanent_url'        => $url ?: null,
                        'affiliate_link'       => $affLinkInitial ?: null,
                        'status'               => 0, // Inactive / Draft until content is added
                        'created_by'           => auth()->id() ?? 1,
                        'is_affiliate'         => $isAffInitial,
                        'active_all_countries' => 1,
                        'category_id'          => $assignedCategory,
                    ]);

                    if ($assignedCategory) {
                        $catObj = Category::find($assignedCategory);
                        if ($catObj && !empty($catObj->parent_id)) {
                            $business->subCategories()->syncWithoutDetaching([$catObj->parent_id, $assignedCategory]);
                        }
                    }

                    BusinessTranslation::create([
                        'business_id' => $business->id,
                        'lang_id'     => 1,
                        'name'        => $name,
                        'slug'        => $slug,
                        'status'      => 0, // Inactive / Draft until content is added
                    ]);

                    $business->languages()->syncWithoutDetaching([1]);
                    $createdCount++;
                }

                // Ingest metadata/fields without activating draft status on JSON import
                $this->applyBusinessFields($business, $item, false);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to import businesses via JSON: " . $e->getMessage());
            return back()->with('error', 'Error during JSON import: ' . $e->getMessage());
        }

        $msgParts = [];
        if ($createdCount > 0) $msgParts[] = "<strong>{$createdCount}</strong> new business(es) created";
        if ($updatedCount > 0) $msgParts[] = "<strong>{$updatedCount}</strong> existing business(es) updated";

        $redirectParams = [];
        if ($request->filled('category_id')) {
            $redirectParams['category_id'] = $request->category_id;
        }
        if ($request->filled('tab')) {
            $redirectParams['tab'] = $request->tab;
        }

        $redirect = redirect()->route('content-gen.businesses', $redirectParams);

        if (!empty($msgParts)) {
            $redirect->with('success', 'Import summary: ' . implode(', ', $msgParts) . '.');
        }

        if (!empty($skippedBusinesses)) {
            $redirect->with('error', count($skippedBusinesses) . ' business(es) were not added because an identical business name or URL already exists in the system:')
                     ->with('duplicate_items', $skippedBusinesses);
        } elseif (empty($msgParts)) {
            $redirect->with('warning', 'No businesses were imported.');
        }

        return $redirect;
    }

    /**
     * Sanitize and validate a business URL string.
     * Returns null for missing, placeholder, malformed, or unrecoverable URLs
     * so invalid URLs never reject an import or trigger DB length errors.
     */
    private function sanitizeBusinessUrl(mixed $rawUrl): ?string
    {
        if (!is_string($rawUrl)) {
            return null;
        }

        $url = trim($rawUrl);
        if ($url === '') {
            return null;
        }

        $placeholders = ['n/a', 'na', 'none', 'null', '-', '--', 'tbd', 'unknown', 'invalid', 'error', 'http://', 'https://'];
        if (in_array(strtolower($url), $placeholders, true)) {
            return null;
        }

        // Fix accidental repeated schemes or common scheme typos (e.g. "htp://", "https:/domain.com")
        while (preg_match('#^(https?://)(https?://)#i', $url)) {
            $url = preg_replace('#^https?://#i', '', $url, 1);
        }
        $url = preg_replace('#^htp(s?)://#i', 'http$1://', $url);
        $url = preg_replace('#^(https?):/([^/])#i', '$1://$2', $url);

        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . ltrim($url, '/');
        } elseif (!preg_match('#^https?://#i', $url)) {
            return null;
        }

        if (preg_match('/\s/', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }

        $host = strtolower(trim($parts['host']));
        if (
            !str_contains($host, '.')
            || str_starts_with($host, '.')
            || str_ends_with($host, '.')
            || str_contains($host, '..')
            || !preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host)
        ) {
            return null;
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        // Enforce businesses.permanent_url VARCHAR(191) column limit
        if (strlen($url) > 191) {
            $scheme = strtolower($parts['scheme'] ?? 'https');
            $port   = !empty($parts['port']) ? ':' . $parts['port'] : '';
            $path   = $parts['path'] ?? '';
            $trimmed = $scheme . '://' . $parts['host'] . $port . $path;
            if (strlen($trimmed) > 191) {
                $trimmed = $scheme . '://' . $parts['host'] . $port;
            }
            if (strlen($trimmed) > 191) {
                return null;
            }
            $url = $trimmed;
        }

        return $url;
    }

    /**
     * Extract lowercased host (without www.) and normalized URL (without scheme, www., trailing slash).
     */
    private function extractNormalizedHostAndUrl(?string $url): array
    {
        if (empty($url)) {
            return ['host' => null, 'url' => null];
        }

        $parsedHost = parse_url($url, PHP_URL_HOST);
        $cleanNormHost = $parsedHost
            ? strtolower(preg_replace('#^www\.#i', '', trim($parsedHost)))
            : null;

        $cleanNormUrl = preg_replace('#^https?://#i', '', $url);
        $cleanNormUrl = preg_replace('#^www\.#i', '', $cleanNormUrl);
        $cleanNormUrl = strtolower(rtrim($cleanNormUrl, '/'));

        return [
            'host' => $cleanNormHost ?: null,
            'url'  => $cleanNormUrl ?: null,
        ];
    }

    /**
     * Find an existing business matching the given URL by exact normalized domain host or URL.
     */
    private function findBusinessByUrl(?string $url, ?int $excludeBusinessId = null, $limitToBusinessIds = null): ?Business
    {
        $norm = $this->extractNormalizedHostAndUrl($url);
        $cleanNormHost = $norm['host'];
        $cleanNormUrl  = $norm['url'];

        if (empty($cleanNormHost) && empty($cleanNormUrl)) {
            return null;
        }

        if (!empty($cleanNormHost)) {
            $query = Business::whereNotNull('permanent_url')
                ->where('permanent_url', '!=', '')
                ->whereRaw(
                    "SUBSTRING_INDEX(LOWER(TRIM(TRAILING '/' FROM TRIM(REPLACE(REPLACE(REPLACE(permanent_url, 'https://', ''), 'http://', ''), 'www.', '')))), '/', 1) = ?",
                    [$cleanNormHost]
                );
            if ($excludeBusinessId !== null) {
                $query->where('id', '!=', $excludeBusinessId);
            }
            if ($limitToBusinessIds !== null) {
                $query->whereIn('id', $limitToBusinessIds);
            }
            $existing = $query->first();
            if ($existing) {
                return $existing;
            }

            $bwQuery = \App\Models\BusinessWebsite::whereNotNull('website_url')
                ->where('website_url', '!=', '')
                ->whereRaw(
                    "SUBSTRING_INDEX(LOWER(TRIM(TRAILING '/' FROM TRIM(REPLACE(REPLACE(REPLACE(website_url, 'https://', ''), 'http://', ''), 'www.', '')))), '/', 1) = ?",
                    [$cleanNormHost]
                );
            if ($excludeBusinessId !== null) {
                $bwQuery->where('business_id', '!=', $excludeBusinessId);
            }
            if ($limitToBusinessIds !== null) {
                $bwQuery->whereIn('business_id', $limitToBusinessIds);
            }
            $bwBizId = $bwQuery->value('business_id');
            if ($bwBizId) {
                return Business::find($bwBizId);
            }
        }

        if (!empty($cleanNormUrl)) {
            $fallbackQuery = Business::whereIn('permanent_url', [
                $url,
                'https://' . $cleanNormUrl,
                'http://' . $cleanNormUrl,
                'https://www.' . $cleanNormUrl,
                'http://www.' . $cleanNormUrl,
                'https://' . $cleanNormUrl . '/',
                'https://www.' . $cleanNormUrl . '/',
                $cleanNormUrl,
            ]);
            if ($excludeBusinessId !== null) {
                $fallbackQuery->where('id', '!=', $excludeBusinessId);
            }
            if ($limitToBusinessIds !== null) {
                $fallbackQuery->whereIn('id', $limitToBusinessIds);
            }
            return $fallbackQuery->first();
        }

        return null;
    }

    private function isUrlOwnedByOtherBusiness(?string $url, int $businessId): bool
    {
        return $this->findBusinessByUrl($url, $businessId) !== null;
    }

    /**
     * Deduplicate against existing businesses by EITHER business name OR normalized URL.
     */
    private function findExistingBusinessForDeduplication(string $name, ?string $url): array
    {
        $urlMatch  = !empty($url) ? $this->findBusinessByUrl($url) : null;
        $nameMatch = null;

        if ($name !== '') {
            $normName = mb_strtolower(trim($name));
            $nameBizId = BusinessTranslation::where('lang_id', 1)
                ->whereRaw('LOWER(TRIM(name)) = ?', [$normName])
                ->value('business_id');
            if (!$nameBizId) {
                $nameBizId = BusinessTranslation::whereRaw('LOWER(TRIM(name)) = ?', [$normName])
                    ->value('business_id');
            }
            if ($nameBizId) {
                $nameMatch = Business::find($nameBizId);
            }
        }

        $reasons = [];
        if ($nameMatch) {
            $reasons[] = 'identical name';
        }
        if ($urlMatch) {
            $reasons[] = 'identical URL';
        }

        return [
            'business' => $urlMatch ?: $nameMatch,
            'reasons'  => $reasons,
        ];
    }

    /**
     * Safely resolve a category or subcategory ID from an ID or name string.
     */
    private function resolveCategoryId(mixed $val): ?int
    {
        return self::resolveCategoryIdStatic($val);
    }

    public static function resolveCategoryIdStatic(mixed $val): ?int
    {
        if (empty($val) || (!is_numeric($val) && !is_string($val))) {
            return null;
        }
        if (is_numeric($val)) {
            $intVal = (int) $val;
            if ($intVal > 0 && Category::where('id', $intVal)->exists()) {
                return $intVal;
            }
            return null;
        }
        $clean = trim($val);
        if ($clean === '') {
            return null;
        }
        $found = \App\Models\CategoryTranslation::where('lang_id', 1)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($clean)])
            ->value('category_id');
        if (!$found) {
            $found = \App\Models\CategoryTranslation::whereRaw('LOWER(name) = ?', [mb_strtolower($clean)])
                ->value('category_id');
        }
        if (!$found) {
            $found = \App\Models\CategoryTranslation::where('lang_id', 1)
                ->where('name', 'like', '%' . $clean . '%')
                ->value('category_id');
        }
        return $found ? (int) $found : null;
    }

    /**
     * Automatically update/fix a business's permanent_url from batch output if valid and unowned by another record.
     */
    private function updateBusinessUrlFromBatch(Business $biz, mixed $rawUrl): bool
    {
        $sanitized = $this->sanitizeBusinessUrl($rawUrl);
        if ($sanitized === null) {
            return false;
        }
        if ($biz->permanent_url === $sanitized) {
            return false;
        }
        if ($this->isUrlOwnedByOtherBusiness($sanitized, $biz->id)) {
            Log::warning("Skipped batch URL update for business #{$biz->id}: '{$sanitized}' already belongs to another business.");
            return false;
        }
        $biz->permanent_url = $sanitized;
        $biz->save();
        return true;
    }

    /**
     * Helper to ingest and apply all structured fields for a business.
     */
    public function applyBusinessFields(Business $business, array $item, bool $activate = false): int
    {
        $businessId = $business->id;
        $appliedCount = 0;

        // 1. Categories
        $catData = $item['categories'] ?? null;
        if (!is_array($catData) && $catData !== null) {
            $catData = ['category_name' => $catData];
        }
        if ($catData === null) {
            $catData = [];
        }
        foreach ([
            'primary_category_id', 'primary_category', 'primary_category_name',
            'primary_subcategory_id', 'primary_subcategory', 'primary_subcategory_name',
            'category_id', 'category', 'category_name',
            'subcategory_id', 'subcategory', 'subcategory_name',
            'parent_category_id', 'parent_category_name', 'parent_category',
            'category_ids', 'subcategory_ids', 'subcategories'
        ] as $k) {
            if (isset($item[$k]) && !isset($catData[$k])) {
                $catData[$k] = $item[$k];
            }
        }
        if (!empty($catData)) {
            if (self::applyCategoriesToBusiness($business, $catData)) {
                $appliedCount++;
            }
        }

        // Basic Business Information ("At a glance")
        $glanceLabels = $business->getGlanceLabels(1);
        $opt3Label = $glanceLabels['option_3'] ?? null;
        $opt4Label = $glanceLabels['option_4'] ?? null;

        $glanceUpdates = [];
        if (isset($item['main_offering'])) {
            $glanceUpdates['main_offering'] = is_string($item['main_offering']) ? trim($item['main_offering']) : null;
        }
        if (isset($item['suitable_for'])) {
            $glanceUpdates['suitable_for'] = is_string($item['suitable_for']) ? trim($item['suitable_for']) : null;
        }
        if (!empty($opt3Label)) {
            $opt3Val = $item['glance_option_3'] ?? ($item['option_3'] ?? ($item[$opt3Label] ?? null));
            if ($opt3Val !== null) {
                $glanceUpdates['glance_option_3'] = is_string($opt3Val) ? trim($opt3Val) : null;
            }
        } else {
            $glanceUpdates['glance_option_3'] = null;
        }
        if (!empty($opt4Label)) {
            $opt4Val = $item['glance_option_4'] ?? ($item['option_4'] ?? ($item[$opt4Label] ?? null));
            if ($opt4Val !== null) {
                $glanceUpdates['glance_option_4'] = is_string($opt4Val) ? trim($opt4Val) : null;
            }
        } else {
            $glanceUpdates['glance_option_4'] = null;
        }
        if (!empty($glanceUpdates)) {
            BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update($glanceUpdates);
        }

        // Meta & Additional Info
        $metaTitle = $item['meta_title'] ?? null;
        $metaDesc  = $item['meta_description'] ?? ($item['meta_desc'] ?? null);
        $priKey    = $item['primary_keywords'] ?? ($item['primary_keyword'] ?? null);
        $secKey    = $item['secondary_keywords'] ?? ($item['secondary_keyword'] ?? null);
        $hq        = $item['headquarters'] ?? ($item['headquarter'] ?? null);
        $transUpdates = [];
        if ($metaTitle !== null) $transUpdates['meta_title'] = $metaTitle;
        if ($metaDesc !== null)  $transUpdates['meta_description'] = $metaDesc;
        if ($priKey !== null)    $transUpdates['primary_keywords'] = is_array($priKey) ? implode(', ', $priKey) : $priKey;
        if ($secKey !== null)    $transUpdates['secondary_keywords'] = is_array($secKey) ? implode(', ', $secKey) : $secKey;
        if ($hq !== null)        $transUpdates['headquarters'] = $hq;
        if (!empty($transUpdates)) {
            BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update($transUpdates);
            $appliedCount++;
        }

        $yearFound = $item['year_found'] ?? ($item['year_founded'] ?? ($item['founded'] ?? null));
        if ($yearFound !== null && is_numeric($yearFound)) {
            $business->year_found = (int)$yearFound;
            $business->save();
        }

        // 2. Short description
        $shortDesc = $item['short_description'] ?? null;
        if (!empty($shortDesc)) {
            BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update(['short_description' => $shortDesc]);
            $appliedCount++;
        }

        // 3. Long description
        $longDesc = $item['long_description'] ?? ($item['long_preview_description'] ?? null);
        if (!empty($longDesc)) {
            $formattedLongDesc = \App\Services\ContentTemplateService::formatDescriptionText($longDesc);
            BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update(['long_preview_description' => $formattedLongDesc]);
            $appliedCount++;
        }

        // 4. What is / Description
        $whatIs = $item['what_is'] ?? ($item['description'] ?? null);
        if (!empty($whatIs)) {
            $formattedWhatIs = \App\Services\ContentTemplateService::formatDescriptionText($whatIs);
            BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update(['description' => $formattedWhatIs]);
            $appliedCount++;
        }

        // 5. Reviews description
        $revDesc = $item['reviews_description'] ?? ($item['short_business_description_reviews'] ?? null);
        if (!empty($revDesc)) {
            $formattedRevDesc = \App\Services\ContentTemplateService::formatDescriptionText($revDesc);
            BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update(['reviews_description' => $formattedRevDesc]);
            $appliedCount++;
        }

        // 6. Rating
        $rating = $item['rating'] ?? ($item['admin_rating'] ?? null);
        if (is_numeric($rating)) {
            $rVal = max(1.0, min(5.0, round((float) $rating, 2)));
            $business->admin_rating = $rVal;
            $business->save();
            $appliedCount++;
        }

        // 7. USPs
        $usps = $item['usps'] ?? [];
        if (!empty($usps) && is_array($usps)) {
            BusinessUsp::where('business_id', $businessId)->delete();
            foreach ($usps as $idx => $u) {
                $text = is_array($u) ? ($u['text'] ?? ($u['title'] ?? '')) : (string) $u;
                if (empty(trim($text))) continue;
                BusinessUsp::create([
                    'business_id' => $businessId,
                    'text'        => trim($text),
                    'sort_order'  => $idx + 1,
                ]);
            }
            $appliedCount++;
        }

        // 7b. Features
        $featData = $item['feature_ids'] ?? ($item['features'] ?? null);
        if (!empty($featData)) {
            $featCount = self::applyFeaturesToBusiness($business, $featData);
            if ($featCount > 0) $appliedCount++;
        }

        // 8. Pros & Cons
        $proConData = $item['pros_cons'] ?? null;
        if (!$proConData && (isset($item['pro_ids']) || isset($item['con_ids']))) {
            $proConData = [
                'pro_ids' => $item['pro_ids'] ?? [],
                'con_ids' => $item['con_ids'] ?? [],
            ];
        }
        if (isset($proConData) && is_array($proConData)) {
            $proConCount = self::applyProsConsToBusiness($business, $proConData);
            if ($proConCount > 0) $appliedCount++;
        }

        // 9. FAQs
        $faqs = $item['faqs'] ?? [];
        if (!empty($faqs) && is_array($faqs)) {
            $oldFaqIds = BusinessFaq::where('business_id', $businessId)->pluck('id');
            BusinessFaqTranslation::whereIn('business_faq_id', $oldFaqIds)->delete();
            BusinessFaq::where('business_id', $businessId)->delete();
            BusinessFaqCategory::where('business_id', $businessId)->delete();
            foreach ($faqs as $fIndex => $faq) {
                $q = $faq['question'] ?? ($faq['q'] ?? null);
                $a = $faq['answer'] ?? ($faq['a'] ?? null);
                if (!$q || !$a) continue;

                $rawFaqCatId = $faq['category_id'] ?? ($faq['faq_category_id'] ?? ($faq['business_faq_category_id'] ?? null));
                $catName = trim($faq['category'] ?? ($faq['category_name'] ?? ($faq['cat'] ?? ($faq['faq_category_name'] ?? ''))));
                if (empty($catName) && !empty($rawFaqCatId) && is_numeric($rawFaqCatId)) {
                    $catModel = Category::with('translation')->find((int)$rawFaqCatId);
                    if ($catModel) {
                        $catName = $catModel->translation?->name ?? ($catModel->name ?? '');
                    }
                }

                $faqCatId = null;
                if (!empty($catName)) {
                    $catObj = BusinessFaqCategory::where('business_id', $businessId)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($catName)])
                        ->first();
                    if (!$catObj) {
                        $nextPos = (BusinessFaqCategory::where('business_id', $businessId)->max('position') ?? 0) + 1;
                        $catObj = BusinessFaqCategory::create([
                            'business_id' => $businessId,
                            'name'        => $catName,
                            'position'    => $nextPos,
                            'status'      => 1,
                        ]);
                    }
                    $faqCatId = $catObj->id;
                }

                $bizFaq = BusinessFaq::create([
                    'business_id'              => $businessId,
                    'business_faq_category_id' => $faqCatId,
                    'position'                 => $fIndex + 1,
                    'status'                   => true,
                ]);
                BusinessFaqTranslation::create([
                    'business_faq_id' => $bizFaq->id,
                    'lang_id'         => 1,
                    'question'        => $q,
                    'answer'          => $a,
                ]);
            }
            $appliedCount++;
        }

        // 10. Services / Offering (headline is optional as templates provide it)
        if (isset($item['services']) && is_array($item['services'])) {
            $headline = $item['services']['headline'] ?? null;
            $topText = $item['services']['top_text'] ?? null;
            $bottomText = $item['services']['bottom_text'] ?? null;
            $serviceGuideHtml = $item['services']['service_guide_html'] ?? ($item['services']['service_guide'] ?? null);
            $comparisonFitSummary = $item['services']['comparison_fit_summary'] ?? ($item['services']['fit_summary'] ?? null);
            $offering = \App\Models\BusinessOffering::firstOrNew(['business_id' => $businessId]);
            if ($headline !== null && trim($headline) !== '') $offering->headline = $headline;
            if ($topText !== null) $offering->top_text = $topText;
            if ($bottomText !== null) $offering->bottom_text = $bottomText;
            $offering->save();
            $transUpdates = [];
            if ($bottomText !== null) {
                $transUpdates['after_image_description'] = $bottomText;
            }
            if ($serviceGuideHtml !== null) {
                $transUpdates['service_guide_html'] = $serviceGuideHtml;
            }
            if ($comparisonFitSummary !== null) {
                $transUpdates['comparison_fit_summary'] = $comparisonFitSummary;
            }
            if (!empty($transUpdates)) {
                BusinessTranslation::where('business_id', $businessId)->where('lang_id', 1)->update($transUpdates);
            }
            $appliedCount++;
        }

        // 11. Active countries (support country_ids as primary, fallback to country_codes and country_names)
        if (isset($item['active_countries']) && is_array($item['active_countries'])) {
            $activeAll = !empty($item['active_countries']['active_all_countries']);
            $business->active_all_countries = $activeAll ? 1 : 0;
            $business->save();
            if (!$activeAll) {
                $countryIds = [];
                if (!empty($item['active_countries']['country_ids']) && is_array($item['active_countries']['country_ids'])) {
                    $countryIds = array_values(array_filter(array_map('intval', $item['active_countries']['country_ids'])));
                } elseif (!empty($item['active_countries']['country_codes']) && is_array($item['active_countries']['country_codes'])) {
                    $countryIds = \App\Models\Country::whereIn('country_code', $item['active_countries']['country_codes'])->pluck('id')->toArray();
                } elseif (!empty($item['active_countries']['country_names']) && is_array($item['active_countries']['country_names'])) {
                    $countryIds = \App\Models\Country::whereIn('name', $item['active_countries']['country_names'])->pluck('id')->toArray();
                } elseif (!empty($item['active_countries']['countries']) && is_array($item['active_countries']['countries'])) {
                    $cList = $item['active_countries']['countries'];
                    if (!empty($cList)) {
                        if (is_numeric($cList[0] ?? null)) {
                            $countryIds = array_values(array_filter(array_map('intval', $cList)));
                        } else {
                            $countryIds = \App\Models\Country::whereIn('name', $cList)->orWhereIn('country_code', $cList)->pluck('id')->toArray();
                        }
                    }
                }
                if (!empty($countryIds)) {
                    $business->countries()->sync($countryIds);
                }
            }
            $appliedCount++;
        }

        // 12. Affiliate & Website URLs
        $affLink = trim($item['affiliate_link'] ?? ($item['affiliate_url'] ?? ($item['affiliate'] ?? '')));
        $isAffVal = isset($item['is_affiliate']) ? (bool)$item['is_affiliate'] : null;

        if (!empty($affLink)) {
            $business->affiliate_link = $affLink;
            $business->is_affiliate = 1;
            $business->save();
            $appliedCount++;
        } elseif ($isAffVal !== null) {
            $business->is_affiliate = $isAffVal ? 1 : 0;
            $business->save();
            $appliedCount++;
        }

        $websitesList = $item['websites'] ?? ($item['affiliate_urls'] ?? ($item['country_websites'] ?? null));
        if (!empty($websitesList) && is_array($websitesList)) {
            $hasAnyAffiliate = false;
            foreach ($websitesList as $wEntry) {
                if (!is_array($wEntry)) continue;
                $cId = $wEntry['country_id'] ?? null;
                if (!$cId && !empty($wEntry['country_code'])) {
                    $cId = \App\Models\Country::where('country_code', strtoupper($wEntry['country_code']))->value('id');
                }
                $wUrl = trim($wEntry['url'] ?? ($wEntry['website_url'] ?? ($wEntry['affiliate_url'] ?? '')));
                $wIsAff = isset($wEntry['is_affiliate']) ? (bool)$wEntry['is_affiliate'] : true;
                if ($cId && !empty($wUrl)) {
                    \App\Models\BusinessWebsite::updateOrCreate(
                        ['business_id' => $businessId, 'country_id' => $cId],
                        ['website_url' => $wUrl, 'is_affiliate' => $wIsAff ? 1 : 0, 'status' => 1]
                    );
                    if ($wIsAff) $hasAnyAffiliate = true;
                }
            }
            if ($hasAnyAffiliate) {
                $business->is_affiliate = 1;
                $business->save();
            }
            $appliedCount++;
        }

        if ($activate && $appliedCount > 0) {
            $business->status = 1;
            $business->save();
            BusinessTranslation::where('business_id', $businessId)->update(['status' => 1]);
        }

        return $appliedCount;
    }

    /**
     * Subquery returning business IDs where every content field is completed.
     */
    private function completedBusinessSubquery()
    {
        $fields = self::CONTENT_FIELDS;

        return AiContentQueue::select('resource_id')
            ->where('resource_type', 'business')
            ->whereIn('content_field', $fields)
            ->where('status', 'completed')
            ->groupBy('resource_id')
            ->havingRaw('COUNT(DISTINCT content_field) >= ?', [count($fields)]);
    }

    /**
     * Apply the businesses content-generation listing filters to a query.
     */
    private function applyBusinessListFilters(Request $request, $query): void
    {
        if ($request->filled('category_id')) {
            $catId = (int) $request->category_id;
            $subIds = Category::where('parent_id', $catId)->pluck('id')->toArray();
            $allCategoryIds = array_merge([$catId], $subIds);

            $query->where(function ($q) use ($allCategoryIds) {
                $q->whereIn('category_id', $allCategoryIds)
                  ->orWhereHas('subCategories', fn($sq) => $sq->whereIn('categories.id', $allCategoryIds));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $query->whereHas('translations', function ($q) use ($request) {
                $q->where('lang_id', 1)->where('name', 'like', '%' . $request->search . '%');
            });
        }
    }

    /**
     * Return IDs of filtered pending businesses whose overall status is not Processing.
     */
    private function getSubmittablePendingBusinessIds(Request $request): array
    {
        $fields = self::CONTENT_FIELDS;
        $baseQuery = Business::query();
        $this->applyBusinessListFilters($request, $baseQuery);

        $candidateIds = $baseQuery
            ->whereNotIn('id', $this->completedBusinessSubquery())
            ->orderBy('id', 'desc')
            ->pluck('id')
            ->toArray();

        if (empty($candidateIds)) {
            return [];
        }

        $queueRows = AiContentQueue::select(['id', 'resource_id', 'content_field', 'status', 'updated_at'])
            ->where('resource_type', 'business')
            ->whereIn('resource_id', $candidateIds)
            ->whereIn('content_field', $fields)
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();

        $latestStatusMap = [];
        foreach ($queueRows as $row) {
            $latestStatusMap[$row->resource_id][$row->content_field] = $row->status;
        }

        $submittableIds = [];
        foreach ($candidateIds as $bizId) {
            $bizStatuses = $latestStatusMap[$bizId] ?? [];
            $hasFailed = false;
            $hasProcessing = false;
            foreach ($fields as $f) {
                $status = $bizStatuses[$f] ?? null;
                if ($status === 'failed') {
                    $hasFailed = true;
                } elseif ($status === 'processing' || $status === 'pending') {
                    $hasProcessing = true;
                }
            }
            if ($hasProcessing && !$hasFailed) {
                continue;
            }
            $submittableIds[] = $bizId;
        }

        return $submittableIds;
    }

    public function businesses(Request $request)
    {
        $fields = self::CONTENT_FIELDS;

        $completedSubquery = $this->completedBusinessSubquery();

        $baseQuery = Business::query();
        $this->applyBusinessListFilters($request, $baseQuery);

        $pendingCount   = (clone $baseQuery)->whereNotIn('id', $completedSubquery)->count();
        $completedCount = (clone $baseQuery)->whereIn('id', $completedSubquery)->count();
        $allCount       = (clone $baseQuery)->count();
        $submittablePendingCount = count($this->getSubmittablePendingBusinessIds($request));

        $activeTab = $request->get('tab', 'pending');
        if (!in_array($activeTab, ['pending', 'completed', 'all'])) {
            $activeTab = 'pending';
        }

        $query = (clone $baseQuery)->with([
            'category',
            'translations' => function ($q) {
                $q->where('lang_id', 1)->select('business_id', 'name', 'lang_id');
            },
        ]);

        if ($activeTab === 'pending') {
            $query->whereNotIn('id', $completedSubquery);
        } elseif ($activeTab === 'completed') {
            $query->whereIn('id', $completedSubquery);
        }

        $perPage = (int)$request->input('per_page', 30);
        if (!in_array($perPage, [30, 50, 100, 200, 500])) {
            $perPage = 30;
        }

        $businesses = $query->orderBy('id', 'desc')->paginate($perPage)->withQueryString();

        $businessIds = $businesses->pluck('id')->toArray();
        $queueItems  = AiContentQueue::where('resource_type', 'business')
            ->whereIn('resource_id', $businessIds)
            ->get()
            ->groupBy('resource_id');

        $fieldStatusMap = [];
        foreach ($queueItems as $businessId => $items) {
            foreach ($items as $item) {
                if (!isset($fieldStatusMap[$businessId][$item->content_field]) ||
                    $item->updated_at > $fieldStatusMap[$businessId][$item->content_field]->updated_at) {
                    $fieldStatusMap[$businessId][$item->content_field] = $item;
                }
            }
        }

        $configuredPrompts = [];
        foreach (self::CONTENT_FIELDS as $field) {
            $configuredPrompts[$field] = AiPrompt::forContentField($field);
        }

        $lastPollAt = Cache::get('ai_batch_last_poll');
        $categories = Category::whereNull('parent_id')
            ->with([
                'translation' => fn($q) => $q->where('lang_id', 1),
                'children.translation' => fn($q) => $q->where('lang_id', 1),
            ])
            ->orderBy('id')
            ->get();

        $batchSize = (int)(WebSetting::where('key', 'ai_batch_size')->value('value') ?: 1);

        return view('Admin.content-generation.businesses', compact(
            'businesses', 'fieldStatusMap', 'categories', 'fields', 'configuredPrompts', 'lastPollAt', 'batchSize',
            'activeTab', 'pendingCount', 'completedCount', 'allCount', 'perPage', 'submittablePendingCount'
        ));
    }

    // -------------------------------------------------------------------------
    // LOGOS SUB-SECTION OF CONTENT GENERATION
    // -------------------------------------------------------------------------
    public function logos(Request $request)
    {
        $baseQuery = Business::query();

        if ($request->filled('category_id')) {
            $catId = (int)$request->category_id;
            $subIds = Category::where('parent_id', $catId)->pluck('id')->toArray();
            $allCategoryIds = array_merge([$catId], $subIds);

            $baseQuery->where(function($q) use ($allCategoryIds) {
                $q->whereIn('category_id', $allCategoryIds)
                  ->orWhereHas('subCategories', fn($sq) => $sq->whereIn('categories.id', $allCategoryIds));
            });
        }
        if ($request->filled('status')) {
            $baseQuery->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $search = trim($request->search);
            $baseQuery->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('id', $search)
                  ->orWhere('slug', 'like', "%{$search}%")
                  ->orWhereHas('translations', function ($tq) use ($search) {
                      $tq->where('lang_id', 1)->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Default icon paths defined in Business::hasLogo()
        $defaultIcons = [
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

        $hasLogoCondition = function($q) use ($defaultIcons) {
            $q->whereNotNull('icon_id')
              ->where('icon_id', '!=', '')
              ->whereNotIn('icon_id', $defaultIcons);
        };

        $noLogoCondition = function($q) use ($defaultIcons) {
            $q->where(function($sub) use ($defaultIcons) {
                $sub->whereNull('icon_id')
                    ->orWhere('icon_id', '')
                    ->orWhereIn('icon_id', $defaultIcons);
            });
        };

        $pendingCount   = (clone $baseQuery)->where($noLogoCondition)->count();
        $completedCount = (clone $baseQuery)->where($hasLogoCondition)->count();
        $allCount       = (clone $baseQuery)->count();

        $activeTab = $request->get('tab', 'pending');
        if (!in_array($activeTab, ['pending', 'completed', 'all'])) {
            $activeTab = 'pending';
        }

        $query = (clone $baseQuery)->with([
            'category.translation',
            'websites',
            'translations' => function ($q) {
                $q->where('lang_id', 1)->select('business_id', 'name', 'lang_id');
            },
        ]);

        if ($activeTab === 'pending') {
            $query->where($noLogoCondition);
        } elseif ($activeTab === 'completed') {
            $query->where($hasLogoCondition);
        }

        $perPage = (int)$request->input('per_page', 30);
        if (!in_array($perPage, [30, 50, 100, 200, 500])) {
            $perPage = 30;
        }

        $businesses = $query->orderBy('id', 'desc')->paginate($perPage)->withQueryString();

        $bizIds = $businesses->pluck('id')->toArray();
        $logoQueueItems = AiContentQueue::where('resource_type', 'business')
            ->where('content_field', 'logo')
            ->whereIn('resource_id', $bizIds)
            ->latest('id')
            ->get()
            ->keyBy('resource_id');

        $categories = Category::whereNull('parent_id')
            ->with([
                'translation' => fn($q) => $q->where('lang_id', 1),
                'children.translation' => fn($q) => $q->where('lang_id', 1),
            ])
            ->orderBy('id')
            ->get();

        $batchSize = (int)(WebSetting::where('key', 'ai_logo_batch_size')->value('value') ?: 25);

        return view('Admin.content-generation.logos', compact(
            'businesses',
            'activeTab',
            'pendingCount',
            'completedCount',
            'allCount',
            'categories',
            'logoQueueItems',
            'batchSize',
            'perPage'
        ));
    }

    /**
     * Submit selected businesses to Logo Batch Job.
     */
    public function submitLogoBatch(Request $request)
    {
        $request->validate([
            'business_ids'   => 'required|array|min:1',
            'business_ids.*' => 'integer|exists:businesses,id',
            'batch_size'     => 'nullable|integer|min:1|max:100',
        ]);

        $businessIds = array_values(array_unique($request->business_ids));
        $batchSize = (int)($request->batch_size ?: 25);
        WebSetting::updateOrCreate(['key' => 'ai_logo_batch_size'], ['value' => $batchSize]);

        $chunks = array_chunk($businessIds, $batchSize);
        $createdJobs = [];

        $businesses = Business::with(['translations' => fn($q) => $q->where('lang_id', 1), 'websites'])
            ->whereIn('id', $businessIds)
            ->get()
            ->keyBy('id');

        foreach ($chunks as $chunk) {
            $itemsData = [];
            $job = AiBatchJob::create([
                'provider'        => 'manual',
                'prompt_type'     => 'logo_generation',
                'status'          => 'pending',
                'submitted_at'    => now(),
                'total_items'     => count($chunk),
                'completed_items' => 0,
                'failed_items'    => 0,
            ]);

            foreach ($chunk as $bizId) {
                $b = $businesses->get($bizId);
                if (!$b) continue;

                $bName = optional($b->translations->first())->name ?? $b->title ?? "Business #{$bizId}";
                $bUrl = $b->permanent_url ?: (optional($b->websites->first())->website_url ?: '');

                $itemsData[] = [
                    'batch_id'             => $job->id,
                    'business_id'          => $b->id,
                    'business_name'        => $bName,
                    'business_url'         => $bUrl,
                    'slug'                 => $b->slug ?? '',
                    'suggested_filename'   => "Logo-{$b->id}.svg",
                    'alternative_filename' => count($chunk) === 1 ? "Logo-{$job->id}.svg" : "Logo-{$job->id}-{$b->id}.svg",
                ];

                AiContentQueue::updateOrCreate(
                    [
                        'resource_type' => 'business',
                        'resource_id'   => $b->id,
                        'content_field' => 'logo',
                    ],
                    [
                        'batch_job_id'      => $job->id,
                        'status'            => 'pending',
                        'openai_request_id' => "logo_{$b->id}",
                    ]
                );
            }

            $payload = [
                'batch_id'         => $job->id,
                'type'             => 'logo_generation',
                'total_businesses' => count($itemsData),
                'instructions'     => "Generate an official, high-quality SVG logo for each business. Save each SVG file matching the naming rule: Logo-[businessID].svg (e.g. Logo-{$chunk[0]}.svg) or Logo-[batchID].svg. Upload the SVG files in the Batches -> Logos section.",
                'items'            => $itemsData,
            ];

            $job->update(['input_payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
            $createdJobs[] = $job;
        }

        $count = count($createdJobs);
        return redirect()->route('content-gen.logos.batch-jobs')
            ->with('success', "Created {$count} Logo batch job(s) for " . count($businessIds) . " business(es). You can now download the JSONs and bulk upload SVG logos.");
    }

    /**
     * View Logo Batch Jobs (Batches -> Logos).
     */
    public function logoBatchJobs(Request $request)
    {
        $query = AiBatchJob::where('prompt_type', 'logo_generation');

        $statusFilter = $request->query('status');
        if ($statusFilter && in_array($statusFilter, ['pending', 'processing', 'completed', 'failed'])) {
            $query->where('status', $statusFilter);
        }

        $jobs = $query->orderBy('id', 'desc')->paginate(20)->withQueryString();

        $pendingCount   = AiBatchJob::where('prompt_type', 'logo_generation')->whereIn('status', ['pending', 'processing'])->count();
        $completedCount = AiBatchJob::where('prompt_type', 'logo_generation')->where('status', 'completed')->count();
        $totalCount     = AiBatchJob::where('prompt_type', 'logo_generation')->count();

        return view('Admin.content-generation.logo-batch-jobs', compact('jobs', 'pendingCount', 'completedCount', 'totalCount', 'statusFilter'));
    }

    /**
     * Download Logo Batch JSON for processing.
     */
    public function downloadLogoBatchJson(AiBatchJob $job)
    {
        if ($job->input_payload) {
            $payload = json_decode($job->input_payload, true);
        } else {
            $queueItems = AiContentQueue::where('batch_job_id', $job->id)->get();
            $bizIds = $queueItems->pluck('resource_id')->toArray();
            $businesses = Business::with(['translations' => fn($q) => $q->where('lang_id', 1), 'websites'])
                ->whereIn('id', $bizIds)
                ->get();

            $items = [];
            foreach ($businesses as $b) {
                $bName = optional($b->translations->first())->name ?? $b->title ?? "Business #{$b->id}";
                $bUrl = $b->permanent_url ?: (optional($b->websites->first())->website_url ?: '');
                $items[] = [
                    'batch_id'             => $job->id,
                    'business_id'          => $b->id,
                    'business_name'        => $bName,
                    'business_url'         => $bUrl,
                    'slug'                 => $b->slug ?? '',
                    'suggested_filename'   => "Logo-{$b->id}.svg",
                    'alternative_filename' => count($bizIds) === 1 ? "Logo-{$job->id}.svg" : "Logo-{$job->id}-{$b->id}.svg",
                ];
            }

            $payload = [
                'batch_id'         => $job->id,
                'type'             => 'logo_generation',
                'total_businesses' => count($items),
                'instructions'     => "Generate an official, high-quality SVG logo for each business. Save each SVG file matching the naming rule: Logo-[businessID].svg or Logo-[batchID].svg. Upload the SVG files in the Batches -> Logos section.",
                'items'            => $items,
            ];
        }

        $filename = "localio_logo_batch_{$job->id}_" . date('Y-m-d_His') . ".json";
        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Bulk Upload SVG Logos (files or ZIP) with intelligent business matching.
     */
    public function uploadBulkSvgLogos(Request $request, ?AiBatchJob $job = null)
    {
        $request->validate([
            'batch_id'    => 'nullable|exists:ai_batch_jobs,id',
            'svg_files'   => 'nullable|array',
            'svg_files.*' => 'file|max:10240',
            'zip_file'    => 'nullable|file|mimes:zip|max:51200',
        ]);

        $batchId = $job?->id ?: $request->input('batch_id');
        $targetBatch = $batchId ? AiBatchJob::find($batchId) : null;

        if (!$targetBatch) {
            $targetBatch = AiBatchJob::where('prompt_type', 'logo_generation')
                ->whereIn('status', ['pending', 'processing'])
                ->latest('id')
                ->first();
        }

        $destDir = public_path('business/icon');
        if (!\File::exists($destDir)) {
            \File::makeDirectory($destDir, 0755, true);
        }

        $filesToProcess = [];
        $tempExtractDir = null;

        if ($request->hasFile('svg_files')) {
            foreach ($request->file('svg_files') as $file) {
                if ($file->isValid()) {
                    $filesToProcess[] = [
                        'tmp_path'      => $file->getRealPath(),
                        'original_name' => $file->getClientOriginalName(),
                    ];
                }
            }
        }

        if ($request->hasFile('zip_file')) {
            $zip = new \ZipArchive();
            $zipPath = $request->file('zip_file')->getRealPath();
            if ($zip->open($zipPath) === true) {
                $tempExtractDir = storage_path('app/temp_logo_extract_' . time() . '_' . Str::random(6));
                \File::makeDirectory($tempExtractDir, 0755, true);
                $zip->extractTo($tempExtractDir);
                $zip->close();

                $allExtracted = \File::allFiles($tempExtractDir);
                foreach ($allExtracted as $extFile) {
                    if (in_array(strtolower($extFile->getExtension()), ['svg', 'png', 'jpg', 'webp'])) {
                        $filesToProcess[] = [
                            'tmp_path'      => $extFile->getRealPath(),
                            'original_name' => $extFile->getFilename(),
                        ];
                    }
                }
            }
        }

        if (empty($filesToProcess)) {
            return redirect()->back()->with('error', 'No SVG or image files provided for upload.');
        }

        $batchBusinessIds = collect();
        if ($targetBatch) {
            $batchBusinessIds = AiContentQueue::where('batch_job_id', $targetBatch->id)
                ->where('resource_type', 'business')
                ->pluck('resource_id');
        }

        $allBusinesses = Business::select('id', 'slug', 'icon_id')
            ->with(['translations' => fn($q) => $q->where('lang_id', 1)->select('business_id', 'name')])
            ->get();
        $businessById = $allBusinesses->keyBy('id');
        $businessBySlug = $allBusinesses->whereNotNull('slug')->keyBy(fn($b) => strtolower($b->slug));

        $matched = 0;
        $unmatched = [];

        foreach ($filesToProcess as $fileItem) {
            $origName = $fileItem['original_name'];
            $baseName = pathinfo($origName, PATHINFO_FILENAME);
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION) ?: 'svg');

            $matchedBizId = null;

            // Pattern 1: Logo-[batchId]-[businessId] (e.g. Logo-18-2118)
            if (preg_match('/^logo[-_](\d+)[-_](\d+)$/i', $baseName, $m)) {
                $candidateBizId = (int)$m[2];
                if ($businessById->has($candidateBizId)) {
                    $matchedBizId = $candidateBizId;
                }
            }

            // Pattern 2: Logo-[ID] (e.g. Logo-2118 or Logo-18)
            if (!$matchedBizId && preg_match('/^logo[-_](\d+)$/i', $baseName, $m)) {
                $num = (int)$m[1];
                if ($batchBusinessIds->contains($num)) {
                    $matchedBizId = $num;
                } elseif ($targetBatch && $targetBatch->id == $num && $batchBusinessIds->count() === 1) {
                    $matchedBizId = $batchBusinessIds->first();
                } elseif ($businessById->has($num)) {
                    $matchedBizId = $num;
                }
            }

            // Pattern 3: Pure number ID (e.g. 2118.svg)
            if (!$matchedBizId && preg_match('/^(\d+)$/', $baseName, $m)) {
                $num = (int)$m[1];
                if ($businessById->has($num)) {
                    $matchedBizId = $num;
                }
            }

            // Pattern 4: Logo-[slug] or pure slug (e.g. Logo-hostinger or hostinger)
            if (!$matchedBizId) {
                $cleanedSlug = strtolower(preg_replace('/^logo[-_]/i', '', $baseName));
                if ($businessBySlug->has($cleanedSlug)) {
                    $matchedBizId = $businessBySlug->get($cleanedSlug)->id;
                }
            }

            if ($matchedBizId) {
                $biz = $businessById->get($matchedBizId);
                $newFilename = time() . '_' . Str::random(10) . '.' . $ext;
                $destPath = $destDir . DIRECTORY_SEPARATOR . $newFilename;

                \File::copy($fileItem['tmp_path'], $destPath);
                $relativePath = 'business/icon/' . $newFilename;

                // Delete old custom icon if exists
                $oldIcon = $biz->getRawOriginal('icon_id');
                if ($oldIcon && \File::exists(public_path($oldIcon)) && !in_array($oldIcon, [
                    'front/img/default_business_logo.svg', 'front/img/logo.svg', 'front/img/default.png', 'images/default.png'
                ])) {
                    @unlink(public_path($oldIcon));
                }

                $biz->icon_id = $relativePath;
                $biz->save();

                // Update AiContentQueue for logo
                AiContentQueue::updateOrCreate(
                    [
                        'resource_type' => 'business',
                        'resource_id'   => $matchedBizId,
                        'content_field' => 'logo',
                    ],
                    [
                        'status' => 'completed',
                        'result' => json_encode(['logo_url' => asset($relativePath)]),
                    ]
                );

                $matched++;
            } else {
                $unmatched[] = $origName;
            }
        }

        if ($tempExtractDir && \File::exists($tempExtractDir)) {
            \File::deleteDirectory($tempExtractDir);
        }

        if ($targetBatch) {
            $completedInBatch = AiContentQueue::where('batch_job_id', $targetBatch->id)
                ->where('status', 'completed')
                ->count();
            $targetBatch->completed_items = $completedInBatch;
            if ($completedInBatch >= $targetBatch->total_items && $targetBatch->total_items > 0) {
                $targetBatch->status = 'completed';
                $targetBatch->completed_at = now();
            } else {
                $targetBatch->status = 'processing';
            }
            $targetBatch->save();
        }

        $msg = "Successfully matched and uploaded {$matched} SVG logo(s).";
        if (!empty($unmatched)) {
            $msg .= " Unmatched filenames (" . count($unmatched) . "): " . implode(', ', array_slice($unmatched, 0, 5)) . (count($unmatched) > 5 ? '...' : '');
            return redirect()->back()->with('warning', $msg);
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Delete Logo Batch Job.
     */
    public function deleteLogoBatchJob(AiBatchJob $job)
    {
        $job->queueItems()->delete();
        $job->delete();

        return redirect()->route('content-gen.logos.batch-jobs')
            ->with('success', "Logo batch job #{$job->id} deleted successfully.");
    }

    // -------------------------------------------------------------------------
    // SUBMIT BATCH
    // -------------------------------------------------------------------------
    public function submitBatch(Request $request)
    {
        $validFields = array_merge(self::CONTENT_FIELDS, ['content', 'features', 'metatags']);
        $submitAllPending = $request->boolean('submit_all_pending');

        $rules = [
            'fields'     => 'required|array|min:1',
            'fields.*'   => 'string|in:' . implode(',', $validFields),
            'provider'   => 'required|in:manual,openai,anthropic',
            'batch_size' => 'nullable|integer|min:1|max:50',
        ];
        if (!$submitAllPending) {
            $rules['business_ids'] = 'required|array|min:1';
            $rules['business_ids.*'] = 'integer|exists:businesses,id';
        }
        $request->validate($rules);

        $provider = $request->provider;
        $fields   = $request->fields;

        if ($submitAllPending) {
            $businessIds = $this->getSubmittablePendingBusinessIds($request);
            if (empty($businessIds)) {
                return back()->with('warning', 'No non-processing pending businesses found to submit.');
            }
        } else {
            $businessIds = array_values(array_unique($request->business_ids));
        }

        if ($request->filled('batch_size')) {
            WebSetting::updateOrCreate(['key' => 'ai_batch_size'], ['value' => (int)$request->batch_size]);
        }
        $batchSize = (int) ($request->batch_size ?: (WebSetting::where('key', 'ai_batch_size')->value('value') ?: 1));

        // ---------------------------------------------------------------------
        // MANUAL BATCH WORKFLOW (Download JSON for ChatGPT & Upload Results)
        // ---------------------------------------------------------------------
        if ($provider === 'manual') {
            $chunks = array_chunk($businessIds, $batchSize);
            $createdJobs = [];

            $allFields = self::CONTENT_FIELDS;
            $isAll = empty(array_diff($allFields, $fields));
            $fieldsValue = $isAll ? 'ALL' : array_values($fields);

            foreach ($chunks as $chunk) {
                $businessesData = [];
                $businessModels = Business::with([
                    'translations' => fn($q) => $q->where('lang_id', 1),
                    'websites',
                    'category.translation' => fn($q) => $q->where('lang_id', 1),
                    'category.parent.translation' => fn($q) => $q->where('lang_id', 1),
                ])->whereIn('id', $chunk)->get();

                foreach ($chunk as $bizId) {
                    $b = $businessModels->firstWhere('id', $bizId);
                    if (!$b) continue;
                    $bName = optional($b->translations->first())->name ?? $b->name ?? 'Business #' . $bizId;
                    // Official business URL only — never affiliate link!
                    $bUrl  = $b->permanent_url ?: (optional($b->websites->first())->website_url ?: '');

                    $cat = $b->category;
                    $primaryCatId = null;
                    $primaryCatName = null;
                    $primarySubId = null;
                    $primarySubName = null;
                    $parentCatId = null;
                    $parentCatName = null;

                    if ($cat) {
                        if (empty($cat->parent_id)) {
                            // Primary is a top-level Category
                            $primaryCatId = $cat->id;
                            $primaryCatName = $cat->translation?->name ?? ($cat->name ?? ('Category #' . $cat->id));
                        } else {
                            // Primary is a child Subcategory
                            $primarySubId = $cat->id;
                            $primarySubName = $cat->translation?->name ?? ($cat->name ?? ('Subcategory #' . $cat->id));
                            $parentCatId = $cat->parent_id;
                            $parentCat = $cat->parent;
                            $parentCatName = $parentCat ? ($parentCat->translation?->name ?? ($parentCat->name ?? ('Category #' . $parentCat->id))) : null;
                        }
                    }

                    $businessesData[] = [
                        'business_id'              => $bizId,
                        'business_name'            => $bName,
                        'business_url'             => $bUrl,
                        'primary_category_id'      => $primaryCatId,
                        'primary_category_name'    => $primaryCatName,
                        'primary_subcategory_id'   => $primarySubId,
                        'primary_subcategory_name' => $primarySubName,
                        'parent_category_id'       => $parentCatId,
                        'parent_category_name'     => $parentCatName,
                        'categories'               => [
                            'primary_category_id'    => $primaryCatId,
                            'primary_subcategory_id' => $primarySubId,
                        ],
                    ];
                }

                $batchJobCode = 'BATCH-MANUAL-' . strtoupper(Str::random(8));
                $inputPayload = [
                    'batch_id'         => $batchJobCode,
                    'total_businesses' => count($businessesData),
                    'businesses'       => $businessesData,
                ];

                $batchJob = AiBatchJob::create([
                    'provider'      => 'manual',
                    'batch_id'      => $batchJobCode,
                    'prompt_type'   => implode(',', $fields),
                    'status'        => 'pending',
                    'submitted_at'  => now(),
                    'total_items'   => count($businessesData) * count($fields),
                    'input_payload' => json_encode($inputPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                ]);

                foreach ($businessesData as $bItem) {
                    foreach ($fields as $field) {
                        AiContentQueue::create([
                            'batch_job_id'      => $batchJob->id,
                            'resource_type'     => 'business',
                            'resource_id'       => $bItem['business_id'],
                            'content_field'     => $field,
                            'openai_request_id' => "biz_{$bItem['business_id']}_{$field}",
                            'status'            => 'pending',
                        ]);
                    }
                }
                $createdJobs[] = $batchJob;
            }

            $countJobs = count($createdJobs);
            return redirect()->route('content-gen.batch-jobs')->with('success', "Created {$countJobs} manual batch job(s) ({$batchSize} businesses per batch). You can now download the JSONs and upload the results!");
        }

        $apiKey = $provider === 'openai'
            ? optional(WebSetting::where('key', 'openai_api_key')->first())->value
            : optional(WebSetting::where('key', 'anthropic_api_key')->first())->value;

        $model = $provider === 'openai'
            ? (optional(WebSetting::where('key', 'openai_default_model')->first())->value ?: 'gpt-4o')
            : (optional(WebSetting::where('key', 'anthropic_default_model')->first())->value ?: 'claude-opus-4-5');

        if (empty($apiKey)) {
            return back()->with('error', 'No API key configured for ' . ucfirst($provider) . '. Set it in AI Configuration.');
        }

        $requests  = [];
        $queueData = [];

        foreach ($businessIds as $businessId) {
            // GAP 11: load subCategories for variable injection
            $business = Business::with([
                'translations' => fn($q) => $q->where('lang_id', 1),
                'category',
                'subCategories',
            ])->find($businessId);
            if (!$business) continue;

            $businessName    = optional($business->translations->first())->name ?? 'Business #' . $businessId;
            $businessUrl     = $business->permanent_url ?: ($business->affiliate_link ?: '');
            $categoryName    = optional($business->category)->translation?->name ?? (optional($business->category)->name ?? '');
            $subcategoryName = $business->subCategories->pluck('name')->filter()->implode(', ');

            // Contextual pros/cons list for pros_cons field (includes IDs for strict selection)
            $availableProsStr = "- [ID: 1] High reliability\n- [ID: 2] Good value for money\n- [ID: 3] Affordable pricing\n- [ID: 4] Easy to use interface\n- [ID: 5] 24/7 expert customer support\n- [ID: 6] Fast performance\n- [ID: 7] Comprehensive features";
            $availableConsStr = "- [ID: 8] Steep learning curve\n- [ID: 9] Limited advanced features\n- [ID: 10] Hidden additional fees\n- [ID: 11] Unclear pricing\n- [ID: 12] Occasional support delays";
            $parentCatIds = [];
            if ($business->category && !empty($business->category->parent_id)) {
                $parentCatIds[] = (int)$business->category->parent_id;
            }
            if ($business->subCategories) {
                foreach ($business->subCategories as $sc) {
                    if (!empty($sc->parent_id)) {
                        $parentCatIds[] = (int)$sc->parent_id;
                    }
                }
            }
            $allBusinessCatIds = array_values(array_unique(array_filter(array_merge(
                [$business->category_id],
                $parentCatIds,
                $business->subCategories ? $business->subCategories->pluck('id')->toArray() : []
            ))));
            if (!empty($allBusinessCatIds)) {
                $catProCons = \App\Models\CategoryProCon::whereIn('category_id', $allBusinessCatIds)->where('status', 1)->get();
                if ($catProCons->isEmpty()) {
                    $catProCons = \App\Models\CategoryProCon::where('status', 1)->take(30)->get();
                }
                $prosList = $catProCons->where('type', 'pro')->map(fn($p) => "[ID: {$p->id}] {$p->text}")->filter()->values()->toArray();
                $consList = $catProCons->where('type', 'con')->map(fn($c) => "[ID: {$c->id}] {$c->text}")->filter()->values()->toArray();
                if (!empty($prosList)) $availableProsStr = "- " . implode("\n- ", $prosList);
                if (!empty($consList)) $availableConsStr = "- " . implode("\n- ", $consList);
            }

            // Category list for categories field (exclude linked/alias subcategories)
            $allCategoriesList = Category::whereNull('parent_id')
                ->whereNull('target_category_id')
                ->where('status', 1)
                ->with(['children' => fn($q) => $q->whereNull('target_category_id')->where('status', 1)->orderBy('id')])
                ->orderBy('id')
                ->get()
                ->map(function($cat) {
                    $subs = $cat->children->map(fn($c) => "[ID: {$c->id}] {$c->name}")->implode(', ');
                    return "[ID: {$cat->id}] {$cat->name} (Subcategories: " . ($subs ?: 'None') . ")";
                })
                ->implode("\n");

            $extra = [
                'available_pros' => $availableProsStr,
                'available_cons' => $availableConsStr,
                'category_list'  => $allCategoriesList,
            ];

            foreach ($fields as $field) {
                $prompt   = AiPrompt::forContentField($field);
                $customId = "biz_{$businessId}_{$field}";

                $inputVariables = [
                    'business_name'    => $businessName,
                    'business_url'     => $businessUrl,
                    'category_name'    => $categoryName,
                    'subcategory_name' => $subcategoryName,
                    'available_pros'   => $availableProsStr,
                    'available_cons'   => $availableConsStr,
                    'category_list'    => $allCategoriesList,
                ];

                if ($provider === 'openai') {
                    if ($prompt && $prompt->hasOpenAIPromptId()) {
                        $requests[] = [
                            'custom_id' => $customId,
                            'method'    => 'POST',
                            'url'       => '/v1/responses',
                            'body'      => [
                                'model'  => $model,
                                'prompt' => [
                                    'id'        => $prompt->openai_prompt_id,
                                    'variables' => $inputVariables,
                                ],
                            ],
                        ];
                    } else {
                        $promptText = $prompt
                            ? $prompt->getProcessedPrompt($inputVariables)
                            : $this->defaultPromptText($field, $businessName, $categoryName, $businessUrl, $extra);

                        $requests[] = [
                            'custom_id' => $customId,
                            'method'    => 'POST',
                            'url'       => '/v1/chat/completions',
                            'body'      => [
                                'model'           => $model,
                                'messages'        => [
                                    ['role' => 'system', 'content' => 'You are a professional content writer for a business directory. Always respond with valid JSON only, no markdown, no explanation.'],
                                    ['role' => 'user',   'content' => $promptText],
                                ],
                                'max_tokens'      => 2000,
                                'temperature'     => 0.7,
                                'response_format' => ['type' => 'json_object'],
                            ],
                        ];
                    }
                } else {
                    // GAP 3: Anthropic has no saved prompt ID API — always expand full prompt text
                    $promptText = $prompt
                        ? $prompt->getProcessedPrompt($inputVariables)
                        : $this->defaultPromptText($field, $businessName, $categoryName);

                    $requests[] = [
                        'custom_id' => $customId,
                        'params'    => [
                            'model'      => $model,
                            'max_tokens' => 2000,
                            'system'     => 'You are a professional content writer for a business directory. Always respond with valid JSON only, no markdown.',
                            'messages'   => [
                                ['role' => 'user', 'content' => $promptText],
                            ],
                        ],
                    ];
                }

                $queueData[] = [
                    'resource_type'     => 'business',
                    'resource_id'       => $businessId,
                    'content_field'     => $field,
                    'openai_request_id' => $customId,
                    'status'            => 'processing',
                    'prompt_id'         => $prompt?->id,
                ];
            }
        }

        if (empty($requests)) {
            return back()->with('error', 'No valid requests could be built. Check prompt configuration.');
        }

        try {
            $batchId = $provider === 'openai'
                ? $this->submitOpenAIBatch($apiKey, $requests)
                : $this->submitAnthropicBatch($apiKey, $requests);

            // GAP 4: Populate prompt_type with comma-joined field list
            $batchJob = AiBatchJob::create([
                'provider'     => $provider,
                'batch_id'     => $batchId,
                'prompt_type'  => implode(',', $fields),
                'status'       => 'processing',
                'submitted_at' => now(),
                'total_items'  => count($requests),
            ]);

            foreach ($queueData as $item) {
                AiContentQueue::create(array_merge($item, ['batch_job_id' => $batchJob->id]));
            }

            $batchUrl = route('content-gen.batch-jobs');
            return back()->with('success', "Batch submitted! ID: <code>{$batchId}</code>. Results will be processed automatically every 30 minutes. <a href='{$batchUrl}'>View batch jobs</a>");

        } catch (\Exception $e) {
            Log::error('Batch submission failed: ' . $e->getMessage());
            return back()->with('error', 'Batch submission failed: ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // RETRY / REGENERATE (GAP 8: works for both failed AND completed items)
    // -------------------------------------------------------------------------
    public function retryFailed(Request $request)
    {
        $validFields = array_merge(self::CONTENT_FIELDS, ['content', 'features', 'metatags']);
        $request->validate([
            'business_id' => 'required|integer|exists:businesses,id',
            'field'       => 'required|string|in:' . implode(',', $validFields),
            'provider'    => 'required|in:manual,openai,anthropic',
        ]);

        // GAP 8: Allow re-generation of completed items too
        AiContentQueue::where('resource_type', 'business')
            ->where('resource_id', $request->business_id)
            ->where('content_field', $request->field)
            ->whereIn('status', ['failed', 'completed'])
            ->delete();

        return $this->submitBatch(new Request([
            'business_ids' => [$request->business_id],
            'fields'       => [$request->field],
            'provider'     => $request->provider,
        ]));
    }

    // -------------------------------------------------------------------------
    // BATCH JOBS LIST
    // -------------------------------------------------------------------------
    public function batchJobs(Request $request)
    {
        $tab = $request->get('tab', 'pending');
        if (!in_array($tab, ['pending', 'processing', 'completed', 'all'])) {
            $tab = 'pending';
        }

        $hasExportCols = $this->hasExportTrackingColumns();

        $onlyPendingQuery = AiBatchJob::where('status', 'pending');
        if ($hasExportCols) {
            $onlyPendingQuery->whereNull('exported_at');
        }
        $onlyPendingCount = $onlyPendingQuery->count();
        $processingCount  = AiBatchJob::where('status', 'processing')->count();
        $pendingCount     = $onlyPendingCount + $processingCount;
        $completedCount   = AiBatchJob::where('status', 'completed')->count();
        $totalCount       = AiBatchJob::count();

        $query = AiBatchJob::withCount('queueItems')->orderBy('id', 'desc');

        if ($tab === 'pending') {
            $query->where('status', 'pending');
            if ($hasExportCols) {
                $query->whereNull('exported_at');
            }
        } elseif ($tab === 'processing') {
            $query->where('status', 'processing');
        } elseif ($tab === 'completed') {
            $query->where('status', 'completed');
        }

        $jobs                      = $query->paginate(20)->withQueryString();
        $lastPollAt                = Cache::get('ai_batch_last_poll');
        $batchSize                 = (int)(WebSetting::where('key', 'ai_batch_size')->value('value') ?: 1);
        $batchResultExample        = self::getBatchResultExampleJson();
        $featureBatchResultExample = self::getFeatureBatchResultExampleJson();
        $activeZipImport           = app(\App\Services\BatchZipImportService::class)->getLatestImportStatus(auth()->id());

        $pendingExportRecovery = null;
        if ($hasExportCols) {
            $latestUnconfirmedToken = AiBatchJob::where('status', 'pending')
                ->whereNull('exported_at')
                ->whereNotNull('last_export_token')
                ->orderByDesc('export_requested_at')
                ->value('last_export_token');
            if ($latestUnconfirmedToken) {
                $unconfirmedCount = AiBatchJob::where('last_export_token', $latestUnconfirmedToken)
                    ->where('status', 'pending')
                    ->whereNull('exported_at')
                    ->count();
                if ($unconfirmedCount > 0) {
                    $requestedAt = AiBatchJob::where('last_export_token', $latestUnconfirmedToken)->max('export_requested_at');
                    $pendingExportRecovery = [
                        'token'        => $latestUnconfirmedToken,
                        'count'        => $unconfirmedCount,
                        'requested_at' => $requestedAt,
                    ];
                }
            }
        }

        return view('Admin.content-generation.batch-jobs', compact(
            'jobs',
            'lastPollAt',
            'batchSize',
            'batchResultExample',
            'featureBatchResultExample',
            'onlyPendingCount',
            'processingCount',
            'pendingCount',
            'completedCount',
            'totalCount',
            'tab',
            'activeZipImport',
            'pendingExportRecovery'
        ));
    }

    // -------------------------------------------------------------------------
    // GAP 5: BATCH JOB ITEMS DRILL-DOWN
    // -------------------------------------------------------------------------
    public function batchJobItems(AiBatchJob $job)
    {
        $items = $job->queueItems()
            ->with(['prompt'])
            ->orderBy('resource_id')
            ->orderBy('content_field')
            ->paginate(50);

        $isFeatureJob = $job->queueItems()->where('resource_type', 'category_feature')->exists()
            || str_starts_with($job->prompt_type ?? '', 'feature:');

        $businessNames = [];
        if ($isFeatureJob) {
            $featureIds    = $items->pluck('resource_id')->unique()->toArray();
            $businessNames = FeatureTransalte::whereIn('feature_id', $featureIds)
                ->where('lang_id', 1)
                ->pluck('name', 'feature_id');
        } else {
            $businessIds   = $items->pluck('resource_id')->unique()->toArray();
            $businessNames = BusinessTranslation::whereIn('business_id', $businessIds)
                ->where('lang_id', 1)
                ->pluck('name', 'business_id');
        }

        return view('Admin.content-generation.batch-job-items', compact('job', 'items', 'businessNames', 'isFeatureJob'));
    }

    public function deleteBatchJob(AiBatchJob $job)
    {
        $batchId = $job->batch_id ?: ('#' . $job->id);
        $job->queueItems()->delete();
        $job->delete();

        return back()->with('success', "Batch job {$batchId} and all associated queue items have been deleted successfully.");
    }

    public function bulkDeleteBatchJobs(Request $request)
    {
        $ids = $request->input('ids');
        if (!is_array($ids) && is_string($ids)) {
            $ids = explode(',', $ids);
        }
        $ids = array_filter(array_map('intval', (array)$ids));

        if (empty($ids)) {
            return back()->with('error', 'Please select at least one batch job to delete.');
        }

        $jobs = AiBatchJob::whereIn('id', $ids)->get();
        $count = $jobs->count();

        foreach ($jobs as $job) {
            $job->queueItems()->delete();
            $job->delete();
        }

        return back()->with('success', "{$count} batch job(s) and all associated queue items have been deleted successfully.");
    }

    /**
     * Delete a single business entry and all its associated child data and queues.
     */
    public function deleteBusiness($id)
    {
        try {
            DB::beginTransaction();

            $business = Business::findOrFail($id);
            $name = optional($business->translations->first())->name ?: "Business #{$business->id}";

            $this->performDeleteBusiness($business);

            DB::commit();

            return back()->with('success', "Business '{$name}' was deleted successfully.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to delete business: ' . $e->getMessage());
        }
    }

    /**
     * Delete multiple selected business entries.
     */
    public function deleteBulkBusinesses(Request $request)
    {
        $ids = $request->input('business_ids', []);
        if (empty($ids) || !is_array($ids)) {
            return back()->with('warning', 'Please select at least one business to delete.');
        }

        $count = 0;
        DB::beginTransaction();
        try {
            foreach ($ids as $id) {
                $business = Business::find($id);
                if ($business) {
                    $this->performDeleteBusiness($business);
                    $count++;
                }
            }

            DB::commit();

            return back()->with('success', "{$count} business(es) deleted successfully.");
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to delete selected businesses: ' . $e->getMessage());
        }
    }

    /**
     * Helper to perform comprehensive business deletion and cleanup.
     */
    private function performDeleteBusiness(Business $business): void
    {
        // 1. Delete associated AI content queues and cascade-delete single-business batch jobs
        $affectedBatchJobIds = AiContentQueue::where('resource_type', 'business')
            ->where('resource_id', $business->id)
            ->whereNotNull('batch_job_id')
            ->pluck('batch_job_id')
            ->unique()
            ->toArray();

        AiContentQueue::where('resource_type', 'business')
            ->where('resource_id', $business->id)
            ->delete();

        foreach ($affectedBatchJobIds as $bJobId) {
            $bJob = AiBatchJob::find($bJobId);
            if ($bJob && $bJob->queueItems()->count() === 0) {
                // If the batch job has no remaining queue items (it only had this single business), delete it!
                $bJob->delete();
            }
        }

        // 2. Detach many-to-many relationships
        $business->countries()->detach();
        $business->languages()->detach();
        $business->features()->detach();
        $business->pricingOptions()->detach();
        $business->products()->detach();
        $business->subCategories()->detach();

        // 3. Delete direct child records
        $business->translations()->delete();
        $business->websites()->delete();
        $business->wishlists()->delete();
        $business->reviews()->delete();
        $business->proCons()->delete();
        $business->offerings()->delete();
        $business->usps()->delete();
        $business->topicDescriptions()->delete();

        // 4. Delete FAQs and feedback
        foreach ($business->faqs as $faq) {
            $faq->translations()->delete();
            $faq->feedbacks()->delete();
            $faq->delete();
        }
        $business->faqCategories()->delete();

        // 5. Delete custom icon / logo if exists and not default
        $rawIcon = $business->getRawOriginal('icon_id');
        if ($rawIcon && \File::exists(public_path($rawIcon)) && !in_array($rawIcon, [
            'front/img/default_business_logo.svg', 'front/img/logo.svg', 'front/img/default.png', 'images/default.png'
        ])) {
            @unlink(public_path($rawIcon));
        }
        if ($business->icon_id && \Illuminate\Support\Facades\Storage::disk('public')->exists($business->icon_id)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($business->icon_id);
        }
        if ($business->image_id && \Illuminate\Support\Facades\Storage::disk('public')->exists($business->image_id)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($business->image_id);
        }

        // 6. Delete other relations / foreign keys
        DB::table('affiliate_clicks')->where('business_id', $business->id)->delete();
        DB::table('user_activities')->where('business_id', $business->id)->delete();
        DB::table('feature_business_reviews')->where('business_id', $business->id)->delete();
        DB::table('business_rating_texts')->where('business_id', $business->id)->delete();
        DB::table('business_change_requests')->where('business_id', $business->id)->delete();
        DB::table('business_discussions')->where('business_id', $business->id)->delete();
        DB::table('moderation_cases')->where('business_id', $business->id)->delete();
        DB::table('vendor_register_lists')->where('business_id', $business->id)->delete();
        DB::table('users')->where('business_id', $business->id)->update(['business_id' => null]);

        // 7. Delete the business record
        $business->delete();
    }

    // -------------------------------------------------------------------------
    // VIEW SINGLE RESULT
    // -------------------------------------------------------------------------
    public function viewResult(AiContentQueue $item)
    {
        $isFeature = ($item->resource_type === 'category_feature');
        if ($isFeature) {
            $businessName = FeatureTransalte::where('feature_id', $item->resource_id)
                ->where('lang_id', 1)
                ->value('name') ?? 'Feature #' . $item->resource_id;
        } else {
            $businessName = BusinessTranslation::where('business_id', $item->resource_id)
                ->where('lang_id', 1)
                ->value('name') ?? 'Business #' . $item->resource_id;
        }

        return view('Admin.content-generation.result', compact('item', 'businessName', 'isFeature'));
    }

    // -------------------------------------------------------------------------
    // GAP 1: APPLY SINGLE RESULT TO BUSINESS RECORD (manual)
    // -------------------------------------------------------------------------
    public function applyResult(AiContentQueue $item)
    {
        if ($item->status !== 'completed' || empty($item->result)) {
            return back()->with('error', 'Cannot apply: item is not completed or has no result.');
        }

        $data = json_decode($item->result, true);
        if (!is_array($data)) {
            return back()->with('error', 'Result is not valid JSON — cannot apply automatically.');
        }

        try {
            $this->applyResultToRecord($item, $data);
            return back()->with('success', 'Content applied to business record successfully.');
        } catch (\Exception $e) {
            Log::error("applyResult failed for queue item {$item->id}: " . $e->getMessage());
            return back()->with('error', 'Failed to apply content: ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // GAP 1 / GAP 6: BULK APPLY ALL COMPLETED RESULTS FOR A BUSINESS
    // -------------------------------------------------------------------------
    public function applyAllCompleted(Request $request)
    {
        $request->validate(['business_id' => 'required|integer|exists:businesses,id']);

        $items = AiContentQueue::where('resource_type', 'business')
            ->where('resource_id', $request->business_id)
            ->where('status', 'completed')
            ->whereNotNull('result')
            ->get();

        $applied = 0;
        $errors  = [];

        foreach ($items as $item) {
            $data = json_decode($item->result, true);
            if (!is_array($data)) {
                $errors[] = "Field {$item->content_field}: invalid JSON";
                continue;
            }
            try {
                $this->applyResultToRecord($item, $data);
                $applied++;
            } catch (\Exception $e) {
                $errors[] = "Field {$item->content_field}: " . $e->getMessage();
            }
        }

        $total = $items->count();
        $msg   = "Applied {$applied} of {$total} fields to the business record.";
        if (!empty($errors)) {
            return back()->with('warning', $msg . ' Errors: ' . implode('; ', $errors));
        }
        return back()->with('success', $msg);
    }

    // -------------------------------------------------------------------------
    // POLL BATCH RESULTS (scheduler every 30 min + GAP 10: manual Poll Now)
    // -------------------------------------------------------------------------
    public function pollBatches()
    {
        $processingJobs = AiBatchJob::where('status', 'processing')
            ->whereIn('provider', ['openai', 'anthropic'])
            ->get();
        foreach ($processingJobs as $job) {
            try {
                if ($job->provider === 'openai') {
                    $this->pollOpenAIBatch($job);
                } else {
                    $this->pollAnthropicBatch($job);
                }
            } catch (\Exception $e) {
                Log::error("Error polling batch {$job->id}: " . $e->getMessage());
            }
        }
        // GAP 10: Record last successful poll time
        Cache::put('ai_batch_last_poll', now()->toDateTimeString(), now()->addDays(7));
    }

    // GAP 10: HTTP-accessible manual Poll Now button
    public function pollNow()
    {
        $this->pollBatches();
        return back()->with('success', 'Batch poll triggered. Status refreshed.');
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * GAP 1: Write the parsed JSON result into the correct Localio record columns.
     */
    private function applyResultToRecord(
        AiContentQueue $item,
        array $data,
        bool $activate = true,
        bool $syncTranslations = true,
        bool $ensureDefaultLanguage = true
    ): void
    {
        if ($item->resource_type === 'category_feature') {
            $featureId = $item->resource_id;
            $feature   = Feature::find($featureId);
            if (!$feature) return;

            $categoryId = $feature->category_id;
            if (!$categoryId) return;

            $content = CategoryFeatureContent::firstOrNew([
                'category_id' => $categoryId,
                'feature_id'  => $featureId,
                'lang_id'     => 1,
            ]);

            $field = $item->content_field;
            switch ($field) {
                case 'header':
                    if (isset($data['page_title']))  $content->page_title = $data['page_title'];
                    if (isset($data['description'])) $content->description = $data['description'];
                    break;
                case 'top_rated':
                    if (isset($data['top_rated_listing_headline'])) $content->top_rated_listing_headline = $data['top_rated_listing_headline'];
                    if (isset($data['top_rated_listing_subtext']))  $content->top_rated_listing_subtext = $data['top_rated_listing_subtext'];
                    break;
                case 'top_10':
                    if (isset($data['compare_alternatives_headline'])) $content->compare_alternatives_headline = $data['compare_alternatives_headline'];
                    if (isset($data['compare_alternatives_subtext']))  $content->compare_alternatives_subtext = $data['compare_alternatives_subtext'];
                    break;
                case 'pros_cons':
                    if (isset($data['community_says_headline'])) $content->community_says_headline = $data['community_says_headline'];
                    if (isset($data['community_says_subtext']))  $content->community_says_subtext = $data['community_says_subtext'];
                    break;
                case 'explore_comparisons':
                    if (isset($data['explore_subcategories_headline'])) $content->explore_subcategories_headline = $data['explore_subcategories_headline'];
                    if (isset($data['explore_subcategories_subtext']))  $content->explore_subcategories_subtext = $data['explore_subcategories_subtext'];
                    if (isset($data['popular_comparisons_headline']))   $content->popular_comparisons_headline = $data['popular_comparisons_headline'];
                    if (isset($data['popular_comparisons_subtext']))    $content->popular_comparisons_subtext = $data['popular_comparisons_subtext'];
                    break;
                case 'metatags':
                    if (isset($data['meta_title']))       $content->meta_title = $data['meta_title'];
                    if (isset($data['meta_description'])) $content->meta_description = $data['meta_description'];
                    break;
            }
            $content->save();
            return;
        }

        $businessId = $item->resource_id;
        $field      = $item->content_field;

        $needsBizModel = in_array($field, ['pros_cons', 'features', 'categories'], true) || $ensureDefaultLanguage;
        $bizRecord = $needsBizModel ? Business::find($businessId) : null;

        // Ensure business has default language attached to be visible in listings (only once per batch apply)
        if ($ensureDefaultLanguage && $bizRecord) {
            $bizRecord->languages()->syncWithoutDetaching([1]);
        }

        switch ($field) {
            case 'short_description':
                $shortDesc = $data['short_description'] ?? null;
                if ($shortDesc !== null) {
                    BusinessTranslation::where('business_id', $businessId)
                        ->where('lang_id', 1)
                        ->update(['short_description' => $shortDesc]);
                }
                break;

            case 'long_description':
                $longDesc = $data['long_preview_description'] ?? ($data['long_description'] ?? null);
                if ($longDesc !== null) {
                    BusinessTranslation::where('business_id', $businessId)
                        ->where('lang_id', 1)
                        ->update(['long_preview_description' => $longDesc]);
                }
                break;

            case 'usps':
                $usps = $data['usps'] ?? ($data['features'] ?? []);
                if (!empty($usps) && is_array($usps)) {
                    $incomingUsps = [];
                    foreach ($usps as $itemVal) {
                        $text = is_array($itemVal) ? ($itemVal['title'] ?? ($itemVal['text'] ?? '')) : (string)$itemVal;
                        $trimmed = trim($text);
                        if ($trimmed !== '') {
                            $incomingUsps[] = $trimmed;
                        }
                    }
                    $existingUsps = BusinessUsp::where('business_id', $businessId)
                        ->orderBy('sort_order')
                        ->pluck('text')
                        ->map(fn($t) => trim((string)$t))
                        ->values()
                        ->all();
                    if ($existingUsps !== $incomingUsps) {
                        BusinessUsp::where('business_id', $businessId)->delete();
                        foreach ($incomingUsps as $index => $trimmed) {
                            BusinessUsp::create([
                                'business_id' => $businessId,
                                'text'        => $trimmed,
                                'sort_order'  => $index + 1,
                            ]);
                        }
                    }
                }
                break;

            case 'what_is':
                $whatIs = $data['description'] ?? ($data['what_is'] ?? ($data['content'] ?? null));
                if ($whatIs !== null) {
                    $formattedWhatIs = \App\Services\ContentTemplateService::formatDescriptionText($whatIs);
                    BusinessTranslation::where('business_id', $businessId)
                        ->where('lang_id', 1)
                        ->update(['description' => $formattedWhatIs]);
                }
                break;

            case 'reviews_description':
                $revDesc = $data['reviews_description'] ?? ($data['description'] ?? ($data['content'] ?? null));
                if ($revDesc !== null) {
                    BusinessTranslation::where('business_id', $businessId)
                        ->where('lang_id', 1)
                        ->update(['reviews_description' => $revDesc]);
                }
                break;

            case 'pros_cons':
                if ($bizRecord) {
                    self::applyProsConsToBusiness($bizRecord, $data);
                }
                break;

            case 'features':
                if ($bizRecord) {
                    self::applyFeaturesToBusiness($bizRecord, $data['feature_ids'] ?? ($data['features'] ?? $data));
                }
                break;

            case 'services':
                $headline   = $data['headline'] ?? null;
                $topText    = $data['top_text'] ?? null;
                $bottomText = $data['bottom_text'] ?? null;

                $offering = \App\Models\BusinessOffering::firstOrNew(['business_id' => $businessId]);
                if ($headline !== null)   $offering->headline   = $headline;
                if ($topText !== null)    $offering->top_text    = $topText;
                if ($bottomText !== null) $offering->bottom_text = $bottomText;
                $offering->save();

                if ($bottomText !== null) {
                    BusinessTranslation::where('business_id', $businessId)
                        ->where('lang_id', 1)
                        ->update(['after_image_description' => $bottomText]);
                }
                break;

            case 'faqs':
                $faqs = $data['faqs'] ?? [];
                if (!empty($faqs) && is_array($faqs)) {
                    $oldFaqs = BusinessFaq::where('business_id', $businessId)->orderBy('position')->get(['id', 'business_faq_category_id']);
                    $oldFaqIds = $oldFaqs->pluck('id');
                    $existingCatNames = BusinessFaqCategory::where('business_id', $businessId)->pluck('name', 'id');
                    $existingTrans = BusinessFaqTranslation::whereIn('business_faq_id', $oldFaqIds)
                        ->where('lang_id', 1)
                        ->get(['business_faq_id', 'question', 'answer'])
                        ->keyBy('business_faq_id');
                    $existingPairs = $oldFaqs->map(function ($row) use ($existingTrans, $existingCatNames) {
                        $t = $existingTrans->get($row->id);
                        return [
                            'question' => trim((string)($t->question ?? '')),
                            'answer'   => trim((string)($t->answer ?? '')),
                            'cat'      => trim((string)($existingCatNames->get($row->business_faq_category_id) ?? '')),
                        ];
                    })->values()->all();

                    $incomingPairs = [];
                    $resolvedCatNames = [];
                    foreach ($faqs as $idx => $faq) {
                        $question = $faq['question'] ?? null;
                        $answer   = $faq['answer']   ?? null;
                        if (!$question || !$answer) continue;

                        $rawFaqCatId = $faq['category_id'] ?? ($faq['faq_category_id'] ?? ($faq['business_faq_category_id'] ?? null));
                        $catName = trim($faq['category'] ?? ($faq['category_name'] ?? ($faq['cat'] ?? ($faq['faq_category_name'] ?? ''))));
                        if (empty($catName) && !empty($rawFaqCatId) && is_numeric($rawFaqCatId)) {
                            $catModel = Category::with('translation')->find((int)$rawFaqCatId);
                            if ($catModel) {
                                $catName = $catModel->translation?->name ?? ($catModel->name ?? '');
                            }
                        }
                        $resolvedCatNames[$idx] = $catName;
                        $incomingPairs[] = [
                            'question' => trim((string)$question),
                            'answer'   => trim((string)$answer),
                            'cat'      => trim((string)$catName),
                        ];
                    }

                    if ($existingPairs !== $incomingPairs) {
                        BusinessFaqTranslation::whereIn('business_faq_id', $oldFaqIds)->delete();
                        BusinessFaq::where('business_id', $businessId)->delete();
                        BusinessFaqCategory::where('business_id', $businessId)->delete();
                        foreach ($faqs as $index => $faq) {
                            $question = $faq['question'] ?? null;
                            $answer   = $faq['answer']   ?? null;
                            if (!$question || !$answer) continue;

                            $catName = $resolvedCatNames[$index] ?? '';
                            $faqCatId = null;
                            if (!empty($catName)) {
                                $catObj = BusinessFaqCategory::where('business_id', $businessId)
                                    ->whereRaw('LOWER(name) = ?', [mb_strtolower($catName)])
                                    ->first();
                                if (!$catObj) {
                                    $nextPos = (BusinessFaqCategory::where('business_id', $businessId)->max('position') ?? 0) + 1;
                                    $catObj = BusinessFaqCategory::create([
                                        'business_id' => $businessId,
                                        'name'        => $catName,
                                        'position'    => $nextPos,
                                        'status'      => 1,
                                    ]);
                                }
                                $faqCatId = $catObj->id;
                            }

                            $bizFaq = BusinessFaq::create([
                                'business_id'              => $businessId,
                                'business_faq_category_id' => $faqCatId,
                                'position'                 => $index + 1,
                                'status'                   => true,
                            ]);

                            BusinessFaqTranslation::create([
                                'business_faq_id' => $bizFaq->id,
                                'lang_id'         => 1,
                                'question'        => $question,
                                'answer'          => $answer,
                            ]);
                        }
                    }
                }
                break;

            case 'categories':
                if ($bizRecord) {
                    self::applyCategoriesToBusiness($bizRecord, $data);
                }
                break;

            case 'active_countries':
                $activeAll = !empty($data['active_all_countries']);
                Business::where('id', $businessId)->update(['active_all_countries' => $activeAll ? 1 : 0]);

                if (!$activeAll) {
                    $countryIds = [];
                    if (!empty($data['country_ids']) && is_array($data['country_ids'])) {
                        $countryIds = array_values(array_filter(array_map('intval', $data['country_ids'])));
                    } elseif (!empty($data['country_codes']) && is_array($data['country_codes'])) {
                        $countryIds = \App\Models\Country::whereIn('country_code', $data['country_codes'])->pluck('id')->toArray();
                    } elseif (!empty($data['country_names']) && is_array($data['country_names'])) {
                        $countryIds = \App\Models\Country::whereIn('name', $data['country_names'])->pluck('id')->toArray();
                    } elseif (!empty($data['countries']) && is_array($data['countries'])) {
                        $cList = $data['countries'];
                        if (!empty($cList)) {
                            if (is_numeric($cList[0] ?? null)) {
                                $countryIds = array_values(array_filter(array_map('intval', $cList)));
                            } else {
                                $countryIds = \App\Models\Country::whereIn('name', $cList)->orWhereIn('country_code', $cList)->pluck('id')->toArray();
                            }
                        }
                    }
                    $biz = Business::find($businessId);
                    if ($biz && !empty($countryIds)) {
                        $biz->countries()->sync($countryIds);
                    }
                }
                break;

            case 'rating':
                $ratingVal = $data['rating'] ?? ($data['value'] ?? null);
                if ($ratingVal !== null && is_numeric($ratingVal)) {
                    $ratingVal = max(1.0, min(5.0, round((float) $ratingVal, 2)));
                    Business::where('id', $businessId)->update(['admin_rating' => $ratingVal]);
                } else {
                    Business::where('id', $businessId)->update(['admin_rating' => null]);
                }
                break;

            // Legacy fallbacks
            case 'content':
                $content = $data['content'] ?? null;
                if ($content !== null) {
                    BusinessTranslation::where('business_id', $businessId)
                        ->where('lang_id', 1)
                        ->update(['description' => $content]);
                }
                break;

            case 'metatags':
                $updates = [];
                if (isset($data['meta_title']))       $updates['meta_title']       = $data['meta_title'];
                if (isset($data['meta_description'])) $updates['meta_description'] = $data['meta_description'];
                if (!empty($updates)) {
                    Business::where('id', $businessId)->update($updates);
                }
                break;
        }

        // When content is applied to a business, auto-fix URL if returned in payload and activate it
        if ($bizRecord) {
            $rawResultUrl = $data['business_url'] ?? ($data['url'] ?? ($data['permanent_url'] ?? null));
            if ($rawResultUrl !== null) {
                $this->updateBusinessUrlFromBatch($bizRecord, $rawResultUrl);
            }
        }
        $isNullRatingOnly = ($field === 'rating' && ($data['rating'] ?? ($data['value'] ?? null)) === null);
        if ($activate && !$isNullRatingOnly) {
            Business::where('id', $businessId)->update(['status' => 1]);
            BusinessTranslation::where('business_id', $businessId)->update(['status' => 1]);
        }

        // Sync English hashes to detect changes and flag outdated translations (skipped per-field during batched business imports)
        if ($syncTranslations) {
            try {
                \App\Services\BusinessTranslationService::syncBusinessEnglishSource($businessId);
            } catch (\Throwable $e) {
                Log::warning("Could not sync business English translation hashes for business {$businessId}: " . $e->getMessage());
            }
        }
    }

    /**
     * GAP 9: Validate AI JSON output matches expected schema for the given content field.
     * Returns true on success, or an error string on failure.
     */
    private function validateOutputSchema(string $field, string $rawContent): bool|string
    {
        $data = json_decode($rawContent, true);

        if (!is_array($data)) {
            return 'Response is not valid JSON.';
        }

        switch ($field) {
            case 'short_description':
                if (!isset($data['short_description']) || !is_string($data['short_description'])) {
                    return 'Expected {"short_description": "..."}';
                }
                break;
            case 'long_description':
                if (!isset($data['long_preview_description']) && !isset($data['long_description'])) {
                    return 'Expected {"long_preview_description": "..."}';
                }
                break;
            case 'usps':
                $usps = $data['usps'] ?? ($data['features'] ?? null);
                if (!is_array($usps)) {
                    return 'Expected {"usps": ["...", "..."]}';
                }
                break;
            case 'what_is':
                if (!isset($data['description']) && !isset($data['what_is']) && !isset($data['content'])) {
                    return 'Expected {"description": "..."}';
                }
                break;
            case 'reviews_description':
                if (!isset($data['reviews_description']) && !isset($data['description']) && !isset($data['content'])) {
                    return 'Expected {"reviews_description": "..."}';
                }
                break;
            case 'pros_cons':
                $hasPros = (isset($data['pros']) && is_array($data['pros'])) || (isset($data['pro_ids']) && is_array($data['pro_ids']));
                $hasCons = (isset($data['cons']) && is_array($data['cons'])) || (isset($data['con_ids']) && is_array($data['con_ids']));
                if (!$hasPros || !$hasCons) {
                    return 'Expected {"pro_ids": [...], "con_ids": [...]} or {"pros": [...], "cons": [...]}';
                }
                break;
            case 'services':
                if (!isset($data['top_text']) && !isset($data['bottom_text'])) {
                    return 'Expected {"top_text": "...", "bottom_text": "..."}';
                }
                break;
            case 'faqs':
                if (!isset($data['faqs']) || !is_array($data['faqs'])) {
                    return 'Expected {"faqs": [{"category": "...", "question": "...", "answer": "..."}]}';
                }
                break;
            case 'categories':
                $hasCat = isset($data['category_id']) 
                    || isset($data['primary_category_id']) 
                    || isset($data['primary_subcategory_id']) 
                    || isset($data['subcategory_id']) 
                    || isset($data['subcategory_ids'])
                    || isset($data['categories']);
                if (!$hasCat) {
                    return 'Expected category or subcategory selection (e.g. {"primary_category_id": ...} or {"primary_subcategory_id": ...})';
                }
                break;
            case 'active_countries':
                if (!isset($data['active_all_countries']) && !isset($data['country_codes'])) {
                    return 'Expected {"active_all_countries": true|false, "country_codes": [...]}';
                }
                break;
            case 'rating':
                $rCheck = $data['rating'] ?? ($data['value'] ?? null);
                if ($rCheck === null || !is_numeric($rCheck)) {
                    return 'Expected {"rating": 4.5} (numeric rating between 1.0 and 5.0)';
                }
                break;
            case 'content':
                if (!isset($data['content'])) return 'Expected {"content": "..."}';
                break;
            case 'features':
                if (!isset($data['features'])) return 'Expected {"features": [...]}';
                break;
            case 'metatags':
                if (!isset($data['meta_title']) && !isset($data['meta_description'])) return 'Expected meta tags';
                break;
        }

        return true;
    }


    private function defaultFeaturePromptText(string $field, string $featureName, string $categoryName): string
    {
        return match ($field) {
            'header' => "Write an engaging page title (H1) and introductory header text for the feature '{$featureName}' in category '{$categoryName}'. Return JSON: {\"page_title\": \"Top {$categoryName} with {$featureName}\", \"description\": \"Detailed overview...\"}",
            'top_rated' => "Write a Compare Top-Rated section Headline (H2) and explanatory subtext for '{$featureName}' in '{$categoryName}'. Return JSON: {\"top_rated_listing_headline\": \"Compare Top-Rated {$categoryName} with {$featureName}\", \"top_rated_listing_subtext\": \"Discover highest rated options...\"}",
            'top_10' => "Write a Top 10 alternatives Headline (H2) and subtext for '{$featureName}' in '{$categoryName}'. Return JSON: {\"compare_alternatives_headline\": \"Top 10 {$categoryName} with {$featureName}\", \"compare_alternatives_subtext\": \"Explore alternatives...\"}",
            'pros_cons' => "Write a Pros and Cons Headline (H2) and subtext evaluating '{$featureName}' in '{$categoryName}'. Return JSON: {\"community_says_headline\": \"Pros and Cons of {$featureName} in {$categoryName}\", \"community_says_subtext\": \"What users love and find challenging...\"}",
            'explore_comparisons' => "Write section headlines and subtexts for exploring categories and popular comparisons for '{$featureName}' in '{$categoryName}'. Return JSON: {\"explore_subcategories_headline\": \"Explore Categories with {$featureName}\", \"explore_subcategories_subtext\": \"...\", \"popular_comparisons_headline\": \"Popular Comparisons\", \"popular_comparisons_subtext\": \"...\"}",
            'metatags' => "Write an SEO meta title and meta description for '{$featureName}' in '{$categoryName}'. Return JSON: {\"meta_title\": \"Best {$categoryName} with {$featureName} | Localio\", \"meta_description\": \"Compare top options...\"}",
            default => "Generate content for '{$featureName}' in category '{$categoryName}'. Return JSON.",
        };
    }

    private function defaultPromptText(string $field, string $businessName, string $categoryName, string $businessUrl = '', array $extra = []): string
    {
        $urlInfo = !empty($businessUrl) ? " Website/URL: {$businessUrl}." : "";
        $catInfo = !empty($categoryName) ? " Category: {$categoryName}." : "";

        return match ($field) {
            'short_description' => "Write a concise, engaging summary for {$businessName}.{$catInfo}{$urlInfo} Length: 1-2 punchy sentences (under 160 characters) suitable for a directory listing card preview. Return JSON: {\"short_description\": \"...\"}",

            'long_description' => "Write an extended, in-depth preview description for {$businessName}.{$catInfo}{$urlInfo} This will be displayed in the extended listing box on category pages. Highlight the company's core platform, key features, reliability, target users, and competitive advantages in 2-3 well-written HTML paragraphs. Return JSON: {\"long_preview_description\": \"<p>...</p><p>...</p>\"}",

            'usps' => "Generate 4 to 6 Unique Selling Propositions (USPs) for {$businessName}.{$catInfo}{$urlInfo} Each USP must be concise (3-8 words) highlighting a standout benefit, guarantee, or key feature (e.g., 'Free domain & SSL certificate', '24/7 expert customer support', '99.9% uptime guarantee'). Return JSON: {\"usps\": [\"USP 1\", \"USP 2\", \"USP 3\", \"USP 4\"]}",

            'what_is' => "Write an authoritative, detailed overview for {$businessName}.{$catInfo}{$urlInfo} for the 'What is {$businessName}' section on their profile page. Provide 2-3 structured HTML paragraphs explaining what the business is, what infrastructure or services it provides, who its ideal customers are, and why users choose it. Return JSON: {\"description\": \"<p>...</p><p>...</p>\"}",

            'reviews_description' => "Write a concise overview for {$businessName}.{$catInfo}{$urlInfo} for the 'What is {$businessName}' section on their reviews page. Provide 1-2 engaging HTML paragraphs explaining what the business is and why users choose it. Return JSON: {\"reviews_description\": \"<p>...</p>\"}", 

            'pros_cons' => "Evaluate {$businessName}.{$catInfo}{$urlInfo} Select the 3 to 5 most accurate Pro IDs and 2 to 4 Con IDs strictly from the available category options below:

Available Pros:
" . ($extra['available_pros'] ?? "- [ID: 1] High reliability
- [ID: 2] Good value for money
- [ID: 3] Affordable pricing
- [ID: 4] Easy to use
- [ID: 5] 24/7 customer support") . "

Available Cons:
" . ($extra['available_cons'] ?? "- [ID: 6] Steep learning curve
- [ID: 7] Limited advanced features
- [ID: 8] Hidden additional fees
- [ID: 9] Unclear pricing") . "

Return JSON strictly using the selected IDs: {\"pro_ids\": [1, 2, 3], \"con_ids\": [6, 7]}",

            'services' => "Write the Services section for {$businessName}.{$catInfo}{$urlInfo} which accompanies product screenshots. Provide: 1. Top text: 1-2 paragraphs introducing the core platform and user experience before the screenshot tour. 2. Bottom text: Extended services and features after the screenshots, using [headline]Section Title[/headline] before each subsection (our system automatically renders them as <h3> headlines with proper spacing) followed by descriptive text with <br> for paragraph spacing. Return JSON: {\"top_text\": \"Core platform overview...\", \"bottom_text\": \"[headline]Cloud Platform & Infrastructure[/headline]<br>High performance cloud servers and scaling...<br><br>[headline]Enterprise Security & Backups[/headline]<br>Details on automated backups, firewall and protection...\"}",

            'faqs' => "Write 5 high-value FAQs for {$businessName}.{$catInfo}{$urlInfo} addressing common customer questions regarding plans, pricing, key features, setup, and support. Group each FAQ logically under a category (e.g. \"Plans & Pricing\", \"Setup & Migration\", \"Features\", \"Support\"). Return JSON: {\"faqs\": [{\"category\": \"...\", \"question\": \"...\", \"answer\": \"...\"}]}",

            'categories' => "Analyze {$businessName}.{$urlInfo} Select the most suitable primary category ID and up to 3 subcategory IDs from the following list:
" . ($extra['category_list'] ?? "No category list provided") . "

Return JSON: {\"category_id\": 1, \"category_name\": \"...\", \"subcategory_ids\": [2, 3]}",

            'active_countries' => 'Analyze ' . $businessName . '.' . $urlInfo . ' Determine whether this business operates globally (available in all countries) or is restricted to specific countries. If available globally in all countries, return JSON: {"active_all_countries": true}. If restricted to specific countries, return JSON: {"active_all_countries": false, "country_ids": [1, 2, 3]} using localio country IDs.',

            'rating' => "Evaluate the overall market reputation, service quality, and reliability for {$businessName}.{$catInfo}{$urlInfo} Provide an initial overall editorial rating score between 1.0 and 5.0 (with one or two decimal places, e.g. 4.6 or 4.8) to be displayed on their directory profile until 10 approved user reviews are reached. Return JSON: {\"rating\": 4.6}",

            'content'   => "Write a comprehensive overview for {$businessName} ({$categoryName}). Return JSON: {\"content\": \"...\"}",
            'features'  => "List 6 key features of {$businessName} ({$categoryName}). Return JSON: {\"features\": [{\"title\": \"...\", \"description\": \"...\"}]}",
            'metatags'  => "Write SEO meta tags for {$businessName} ({$categoryName}). Return JSON: {\"meta_title\": \"...\", \"meta_description\": \"...\"}",
            default     => "Generate content for {$businessName}. Return JSON.",
        };
    }

    private function submitOpenAIBatch(string $apiKey, array $requests): string
    {
        $jsonl = '';
        foreach ($requests as $req) {
            $jsonl .= json_encode($req) . "\n";
        }

        $fileResponse = Http::withToken($apiKey)
            ->attach('file', $jsonl, 'batch_input.jsonl', ['Content-Type' => 'application/json'])
            ->post('https://api.openai.com/v1/files', ['purpose' => 'batch']);

        if (!$fileResponse->successful()) {
            throw new \Exception('OpenAI file upload failed: ' . $fileResponse->body());
        }

        $fileId = $fileResponse->json('id');

        $batchResponse = Http::withToken($apiKey)->post('https://api.openai.com/v1/batches', [
            'input_file_id'     => $fileId,
            'endpoint'          => '/v1/responses',
            'completion_window' => '24h',
        ]);

        if (!$batchResponse->successful()) {
            throw new \Exception('OpenAI batch creation failed: ' . $batchResponse->body());
        }

        return $batchResponse->json('id');
    }

    private function submitAnthropicBatch(string $apiKey, array $requests): string
    {
        $response = Http::withHeaders([
            'x-api-key'         => $apiKey,
            'anthropic-version' => '2023-06-01',
            'anthropic-beta'    => 'message-batches-2024-09-24',
        ])->post('https://api.anthropic.com/v1/messages/batches', ['requests' => $requests]);

        if (!$response->successful()) {
            throw new \Exception('Anthropic batch creation failed: ' . $response->body());
        }

        return $response->json('id');
    }

    private function pollOpenAIBatch(AiBatchJob $job): void
    {
        $apiKey = optional(WebSetting::where('key', 'openai_api_key')->first())->value;
        if (empty($apiKey)) return;

        $response = Http::withToken($apiKey)->get("https://api.openai.com/v1/batches/{$job->batch_id}");
        if (!$response->successful()) return;

        $data   = $response->json();
        $status = $data['status'] ?? '';

        $job->update([
            'completed_items' => $data['request_counts']['completed'] ?? 0,
            'failed_items'    => $data['request_counts']['failed'] ?? 0,
        ]);

        if ($status === 'completed') {
            $outputFileId = $data['output_file_id'] ?? null;
            if ($outputFileId) {
                $fileResponse = Http::withToken($apiKey)->get("https://api.openai.com/v1/files/{$outputFileId}/content");
                if ($fileResponse->successful()) {
                    $this->processOpenAIResults($job, $fileResponse->body());
                }
            }
            $job->update(['status' => 'completed', 'completed_at' => now()]);

        } elseif (in_array($status, ['failed', 'expired', 'cancelled'])) {
            $job->update(['status' => 'failed', 'error_message' => "Batch ended with status: {$status}"]);
            $job->queueItems()->where('status', 'processing')->update(['status' => 'failed', 'error_message' => "Batch {$status}"]);
        }
    }

    private function pollAnthropicBatch(AiBatchJob $job): void
    {
        $apiKey = optional(WebSetting::where('key', 'anthropic_api_key')->first())->value;
        if (empty($apiKey)) return;

        $response = Http::withHeaders([
            'x-api-key'         => $apiKey,
            'anthropic-version' => '2023-06-01',
            'anthropic-beta'    => 'message-batches-2024-09-24',
        ])->get("https://api.anthropic.com/v1/messages/batches/{$job->batch_id}");

        if (!$response->successful()) return;

        $data   = $response->json();
        $status = $data['processing_status'] ?? '';
        $counts = $data['request_counts'] ?? [];

        $job->update([
            'completed_items' => $counts['succeeded'] ?? 0,
            'failed_items'    => ($counts['errored'] ?? 0) + ($counts['expired'] ?? 0),
        ]);

        if ($status === 'ended') {
            $resultsUrl = $data['results_url'] ?? null;
            if ($resultsUrl) {
                $resultsResponse = Http::withHeaders([
                    'x-api-key'         => $apiKey,
                    'anthropic-version' => '2023-06-01',
                    'anthropic-beta'    => 'message-batches-2024-09-24',
                ])->get($resultsUrl);
                if ($resultsResponse->successful()) {
                    $this->processAnthropicResults($job, $resultsResponse->body());
                }
            }
            $job->update(['status' => 'completed', 'completed_at' => now()]);
        }
    }

    private function processOpenAIResults(AiBatchJob $job, string $jsonlBody): void
    {
        foreach (explode("\n", trim($jsonlBody)) as $line) {
            if (empty(trim($line))) continue;
            $result = json_decode($line, true);
            if (!$result) continue;

            $customId = $result['custom_id'] ?? '';
            $content  = $result['response']['body']['choices'][0]['message']['content']
                ?? $result['response']['body']['output'][0]['content'][0]['text']
                ?? null;
            $error = $result['error']['message'] ?? null;

            $queueItem = $job->queueItems()->where('openai_request_id', $customId)->first();
            if (!$queueItem) continue;

            if ($content) {
                // GAP 9: Schema validation before marking complete
                $schemaCheck = $this->validateOutputSchema($queueItem->content_field, $content);
                if ($schemaCheck !== true) {
                    $queueItem->update(['status' => 'failed', 'error_message' => 'Schema validation failed: ' . $schemaCheck]);
                    continue;
                }

                $queueItem->update(['status' => 'completed', 'result' => $content]);

                // GAP 1: Auto-apply result to the business record
                try {
                    $this->applyResultToRecord($queueItem, json_decode($content, true));
                } catch (\Exception $e) {
                    Log::warning("Auto-apply failed for queue item {$queueItem->id}: " . $e->getMessage());
                }
            } else {
                $queueItem->update(['status' => 'failed', 'error_message' => $error ?? 'Unknown error']);
            }
        }
    }

    private function processAnthropicResults(AiBatchJob $job, string $jsonlBody): void
    {
        foreach (explode("\n", trim($jsonlBody)) as $line) {
            if (empty(trim($line))) continue;
            $result = json_decode($line, true);
            if (!$result) continue;

            $customId = $result['custom_id'] ?? '';
            $type     = $result['result']['type'] ?? '';
            $content  = null;
            $error    = null;

            if ($type === 'succeeded') {
                $content = $result['result']['message']['content'][0]['text'] ?? null;
            } else {
                $error = $result['result']['error']['message'] ?? 'Unknown error';
            }

            $queueItem = $job->queueItems()->where('openai_request_id', $customId)->first();
            if (!$queueItem) continue;

            if ($content) {
                // GAP 9: Schema validation
                $schemaCheck = $this->validateOutputSchema($queueItem->content_field, $content);
                if ($schemaCheck !== true) {
                    $queueItem->update(['status' => 'failed', 'error_message' => 'Schema validation failed: ' . $schemaCheck]);
                    continue;
                }

                $queueItem->update(['status' => 'completed', 'result' => $content]);

                // GAP 1: Auto-apply result to the business record
                try {
                    $this->applyResultToRecord($queueItem, json_decode($content, true));
                } catch (\Exception $e) {
                    Log::warning("Auto-apply failed for queue item {$queueItem->id}: " . $e->getMessage());
                }
            } else {
                $queueItem->update(['status' => 'failed', 'error_message' => $error]);
            }
        }
    }

    // -------------------------------------------------------------------------
    // LOGO UPLOAD (SVG / Image direct upload from table)
    // -------------------------------------------------------------------------
    public function uploadLogo(Request $request)
    {
        $request->validate([
            'business_id' => 'required|integer|exists:businesses,id',
            'logo'        => 'required|file|mimes:svg,png,jpg,jpeg,webp|max:5120',
        ]);

        $business = Business::findOrFail($request->business_id);
        $file     = $request->file('logo');
        $ext      = strtolower($file->getClientOriginalExtension() ?: 'svg');
        $filename = time() . '_' . Str::random(10) . '.' . $ext;
        $dest     = public_path('business/icon');

        if (!\File::exists($dest)) {
            \File::makeDirectory($dest, 0755, true);
        }

        $file->move($dest, $filename);
        $relativePath = 'business/icon/' . $filename;

        // Delete old custom icon if exists
        $oldIcon = $business->getRawOriginal('icon_id');
        if ($oldIcon && \File::exists(public_path($oldIcon)) && !in_array($oldIcon, [
            'front/img/default_business_logo.svg', 'front/img/logo.svg', 'front/img/default.png', 'images/default.png'
        ])) {
            @unlink(public_path($oldIcon));
        }

        $business->icon_id = $relativePath;
        $business->save();

        return response()->json([
            'success'  => true,
            'message'  => 'Logo uploaded successfully!',
            'logo_url' => asset($relativePath),
        ]);
    }

    // -------------------------------------------------------------------------
    // BATCH SIZE CONFIGURATION SETTING
    // -------------------------------------------------------------------------
    public function updateBatchSetting(Request $request)
    {
        $request->validate([
            'batch_size' => 'required|integer|min:1|max:50',
        ]);

        WebSetting::updateOrCreate(['key' => 'ai_batch_size'], ['value' => (int)$request->batch_size]);

        return back()->with('success', 'Batch size updated to ' . $request->batch_size . ' businesses per batch.');
    }

    // -------------------------------------------------------------------------
    // CLEAN BATCH JSON PAYLOAD BUILDER
    // -------------------------------------------------------------------------
    public function buildCleanBatchPayload(AiBatchJob $job): array
    {
        $payloads = $this->buildCleanBatchPayloadsForJobs(collect([$job]));
        return $payloads[$job->id] ?? [
            'batch_id'         => $job->batch_id ?: ('BATCH-' . $job->id),
            'total_businesses' => 0,
            'businesses'       => [],
        ];
    }

    /**
     * Build clean payloads in bulk (chunked eager-loading) so 4,000+ batch ZIP exports complete fast without N+1 queries.
     */
    private function buildCleanBatchPayloadsForJobs($jobs): array
    {
        $results = [];
        if ($jobs->isEmpty()) {
            return $results;
        }

        foreach ($jobs->chunk(500) as $jobChunk) {
            $jobIds = $jobChunk->pluck('id')->all();
            $queueByJob = AiContentQueue::whereIn('batch_job_id', $jobIds)
                ->get(['batch_job_id', 'resource_type', 'resource_id'])
                ->groupBy('batch_job_id');

            $businessIds = [];
            $featureIds  = [];
            foreach ($jobChunk as $j) {
                $qItems = $queueByJob->get($j->id, collect());
                foreach ($qItems as $qi) {
                    if ($qi->resource_type === 'category_feature') {
                        $featureIds[] = (int) $qi->resource_id;
                    } elseif ($qi->resource_type === 'business') {
                        $businessIds[] = (int) $qi->resource_id;
                    }
                }
            }

            $businessesById = !empty($businessIds)
                ? Business::with([
                    'translations'                => fn($q) => $q->where('lang_id', 1),
                    'websites',
                    'category.translation'        => fn($q) => $q->where('lang_id', 1),
                    'category.parent.translation' => fn($q) => $q->where('lang_id', 1),
                ])->whereIn('id', array_values(array_unique($businessIds)))->get()->keyBy('id')
                : collect();

            $featuresById = !empty($featureIds)
                ? Feature::with([
                    'translations'         => fn($q) => $q->where('lang_id', 1),
                    'category.translation' => fn($q) => $q->where('lang_id', 1),
                ])->whereIn('id', array_values(array_unique($featureIds)))->get()->keyBy('id')
                : collect();

            foreach ($jobChunk as $j) {
                $qItems = $queueByJob->get($j->id, collect());
                $results[$j->id] = $this->formatSingleCleanBatchPayload($j, $qItems, $businessesById, $featuresById);
            }
        }

        return $results;
    }

    private function formatSingleCleanBatchPayload(AiBatchJob $job, $qItems, $businessesById, $featuresById): array
    {
        $hasFeatures = $qItems->contains('resource_type', 'category_feature')
            || str_starts_with($job->prompt_type ?: '', 'feature:');

        if ($hasFeatures) {
            $fIds = $qItems->where('resource_type', 'category_feature')->pluck('resource_id')->unique()->toArray();
            $promptType = str_replace('feature:', '', $job->prompt_type ?: '');
            $requestedFields = array_values(array_filter(explode(',', $promptType)));
            if (empty($requestedFields)) {
                $requestedFields = self::FEATURE_CONTENT_FIELDS;
            }
            $isAll = empty(array_diff(self::FEATURE_CONTENT_FIELDS, $requestedFields));
            $fieldsValue = $isAll ? 'ALL' : $requestedFields;

            $fList = [];
            foreach ($fIds as $fid) {
                $f = $featuresById->get((int) $fid);
                if (!$f) continue;
                $fName   = optional($f->translations->first())->name ?? 'Feature #' . $f->id;
                $catName = optional($f->category)->translation?->name ?? (optional($f->category)->name ?? 'General');

                $fList[] = [
                    'feature_id'       => $f->id,
                    'feature_name'     => $fName,
                    'category_id'      => $f->category_id,
                    'category_name'    => $catName,
                    'fields_requested' => $fieldsValue,
                ];
            }

            if (empty($fList) && !empty($job->input_payload)) {
                $decoded = json_decode($job->input_payload, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }

            return [
                'batch_id'       => $job->batch_id ?: ('BATCH-' . $job->id),
                'batch_type'     => 'features',
                'total_features' => count($fList),
                'features'       => $fList,
            ];
        }

        $bIds  = $qItems->where('resource_type', 'business')->pluck('resource_id')->unique()->toArray();
        $bList = [];
        foreach ($bIds as $bid) {
            $b = $businessesById->get((int) $bid);
            if (!$b) continue;
            $bUrl = $b->permanent_url ?: (optional($b->websites->first())->website_url ?: '');

            $cat = $b->category;
            $primaryCatId   = null;
            $primaryCatName = null;
            $primarySubId   = null;
            $primarySubName = null;
            $parentCatId    = null;
            $parentCatName  = null;

            if ($cat) {
                if (empty($cat->parent_id)) {
                    $primaryCatId   = $cat->id;
                    $primaryCatName = $cat->translation?->name ?? ($cat->name ?? ('Category #' . $cat->id));
                } else {
                    $primarySubId   = $cat->id;
                    $primarySubName = $cat->translation?->name ?? ($cat->name ?? ('Subcategory #' . $cat->id));
                    $parentCatId    = $cat->parent_id;
                    $parentCat      = $cat->parent;
                    $parentCatName  = $parentCat ? ($parentCat->translation?->name ?? ($parentCat->name ?? ('Category #' . $parentCat->id))) : null;
                }
            }

            $bList[] = [
                'business_id'              => $b->id,
                'business_name'            => optional($b->translations->first())->name ?? $b->name ?? 'Business #' . $b->id,
                'business_url'             => $bUrl,
                'primary_category_id'      => $primaryCatId,
                'primary_category_name'    => $primaryCatName,
                'primary_subcategory_id'   => $primarySubId,
                'primary_subcategory_name' => $primarySubName,
                'parent_category_id'       => $parentCatId,
                'parent_category_name'     => $parentCatName,
                'categories'               => [
                    'primary_category_id'    => $primaryCatId,
                    'primary_subcategory_id' => $primarySubId,
                ],
            ];
        }

        if (empty($bList) && !empty($job->input_payload)) {
            $decoded = json_decode($job->input_payload, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return [
            'batch_id'         => $job->batch_id ?: ('BATCH-' . $job->id),
            'total_businesses' => count($bList),
            'businesses'       => $bList,
        ];
    }

    public function getBatchJson(AiBatchJob $job)
    {
        $payload = $this->buildCleanBatchPayload($job);
        return response()->json($payload, 200, [
            'Content-Type' => 'application/json; charset=utf-8'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    public function getBatchJobFilenameCode(AiBatchJob $job): string
    {
        $batchId = trim($job->batch_id ?? '');
        if (!empty($batchId)) {
            // Strip common prefixes: BATCH-MANUAL- or BATCH-FEAT-MANUAL-
            $clean = preg_replace('/^BATCH-(?:FEAT-)?MANUAL-/i', '', $batchId);
            $clean = preg_replace('/[^A-Za-z0-9_-]/', '', $clean);
            if (!empty($clean)) {
                return $clean;
            }
        }
        return (string)$job->id;
    }

    /**
     * Strict no-store/no-cache headers for dynamic admin batch & reference exports.
     */
    private function noCacheHeaders(array $extra = []): array
    {
        return array_merge([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => 'Sat, 01 Jan 2000 00:00:00 GMT',
        ], $extra);
    }

    private ?bool $exportColsCached = null;

    private function hasExportTrackingColumns(): bool
    {
        if ($this->exportColsCached === null) {
            $this->exportColsCached = \Illuminate\Support\Facades\Schema::hasColumn('ai_batch_jobs', 'exported_at');
        }
        return $this->exportColsCached;
    }

    /**
     * Shared batch job query builder for ZIP and direct JSON bulk exports.
     */
    private function buildBatchJobsDownloadQuery(Request $request)
    {
        $query = AiBatchJob::query();

        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', (string)$request->ids);
            $ids = array_filter(array_map('intval', $ids));
            if (!empty($ids)) {
                $query->whereIn('id', $ids);
            }
        } elseif ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'pending') {
                // Strictly unexported pending jobs (exclude processing & previously exported jobs)
                $query->where('status', 'pending');
                if ($this->hasExportTrackingColumns()) {
                    $query->whereNull('exported_at');
                }
            } else {
                $query->where('status', $request->status);
            }
        } elseif (!$request->filled('status')) {
            $query->where('status', 'pending');
            if ($this->hasExportTrackingColumns()) {
                $query->whereNull('exported_at');
            }
        }

        return $query;
    }

    /**
     * Two-phase step 1: record export attempt token WITHOUT setting exported_at or mutating status,
     * so aborted or failed downloads never silently remove jobs from Pending.
     */
    private function markPendingExportAttempt($jobs): ?string
    {
        if (!$this->hasExportTrackingColumns()) {
            return null;
        }

        $ids = $jobs->filter(function ($job) {
            return $job->status === 'pending' && empty($job->exported_at);
        })->pluck('id')->values()->all();

        if (empty($ids)) {
            return null;
        }

        $token = 'exp_' . now()->format('YmdHis') . '_' . Str::random(10);
        $now = now();
        foreach (array_chunk($ids, 500) as $chunk) {
            AiBatchJob::whereIn('id', $chunk)
                ->where('status', 'pending')
                ->whereNull('exported_at')
                ->update([
                    'export_requested_at' => $now,
                    'last_export_token'   => $token,
                ]);
        }
        return $token;
    }

    /**
     * Two-phase step 2: invoked after the browser confirms receipt of downloaded export,
     * marking jobs exported and moving manual pending jobs to 'processing' atomically.
     */
    public function confirmBatchExport(Request $request)
    {
        $request->validate([
            'export_token' => 'nullable|string|max:64',
            'job_ids'      => 'nullable|array|max:10000',
            'job_ids.*'    => 'integer',
        ]);

        if (!$this->hasExportTrackingColumns()) {
            return response()->json(['success' => true, 'confirmed_count' => 0]);
        }

        $token = $request->input('export_token');
        $jobIds = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('job_ids', [])))));

        if (empty($token) && empty($jobIds)) {
            return response()->json(['success' => false, 'message' => 'Missing export_token or job_ids.'], 422);
        }

        $now = now();
        $confirmedCount = 0;

        DB::transaction(function () use ($token, $jobIds, $now, &$confirmedCount) {
            $query = AiBatchJob::query();
            if (!empty($jobIds)) {
                $query->whereIn('id', $jobIds);
                if (!empty($token)) {
                    $query->where(function ($q) use ($token) {
                        $q->where('last_export_token', $token)->orWhereNull('exported_at');
                    });
                }
            } else {
                $query->where('last_export_token', $token);
            }

            $targetJobs = $query->lockForUpdate()->get(['id', 'provider', 'status', 'exported_at']);
            $allTargetIds = $targetJobs->pluck('id')->all();
            $manualPendingIds = $targetJobs
                ->filter(fn($j) => $j->provider === 'manual' && $j->status === 'pending')
                ->pluck('id')
                ->all();

            foreach (array_chunk($allTargetIds, 500) as $chunk) {
                AiBatchJob::whereIn('id', $chunk)->update([
                    'exported_at'         => DB::raw('COALESCE(exported_at, ' . DB::getPdo()->quote($now->toDateTimeString()) . ')'),
                    'export_count'        => DB::raw('export_count + 1'),
                    'last_export_token'   => null,
                    'export_requested_at' => null,
                    'updated_at'          => $now,
                ]);
            }

            foreach (array_chunk($manualPendingIds, 500) as $chunk) {
                AiBatchJob::whereIn('id', $chunk)
                    ->where('provider', 'manual')
                    ->where('status', 'pending')
                    ->update([
                        'status'     => 'processing',
                        'updated_at' => $now,
                    ]);
            }

            $confirmedCount = count($allTargetIds);
        });

        return response()->json([
            'success'         => true,
            'confirmed_count' => $confirmedCount,
            'message'         => "Confirmed export of {$confirmedCount} batch job(s).",
        ], 200, $this->noCacheHeaders());
    }

    /**
     * Dismiss an unconfirmed export attempt banner (e.g., if user aborted save) without hiding jobs.
     */
    public function dismissPendingExportRecovery(Request $request)
    {
        $request->validate([
            'export_token' => 'required|string|max:64',
        ]);

        if ($this->hasExportTrackingColumns()) {
            AiBatchJob::where('last_export_token', $request->input('export_token'))
                ->whereNull('exported_at')
                ->update([
                    'last_export_token'   => null,
                    'export_requested_at' => null,
                ]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Generate a collision-free filename for a batch job inside bulk exports.
     */
    private function formatUniqueBatchFilename(AiBatchJob $job, array &$usedFilenames): string
    {
        $baseName = $this->getBatchJobFilenameCode($job);
        $filename = $baseName . '.json';

        if (isset($usedFilenames[$filename])) {
            $usedFilenames[$filename]++;
            $filename = $baseName . '_' . $usedFilenames[$filename] . '.json';
        } else {
            $usedFilenames[$filename] = 1;
        }

        return $filename;
    }

    public function downloadBatchJson(AiBatchJob $job)
    {
        $payload  = $this->buildCleanBatchPayload($job);
        $content  = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $filename = $this->getBatchJobFilenameCode($job) . '.json';

        $exportToken = ($job->status === 'pending' && empty($job->exported_at))
            ? $this->markPendingExportAttempt(collect([$job]))
            : null;

        $headers = [
            'Content-Type'        => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];
        if ($exportToken) {
            $headers['X-Export-Token'] = $exportToken;
            $headers['Access-Control-Expose-Headers'] = 'X-Export-Token';
        }

        return response($content, 200, $this->noCacheHeaders($headers));
    }

    public function downloadBulkBatchJson(Request $request)
    {
        @set_time_limit(300);

        $selectCols = ['id', 'provider', 'batch_id', 'prompt_type', 'status', 'input_payload'];
        if ($this->hasExportTrackingColumns()) {
            $selectCols[] = 'exported_at';
        }

        $jobs = $this->buildBatchJobsDownloadQuery($request)
            ->orderBy('id', 'desc')
            ->get($selectCols);

        if ($jobs->isEmpty()) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No batch jobs found matching your download criteria.',
                ], 404);
            }
            return back()->with('error', 'No batch jobs found matching your download criteria.');
        }

        $statusLabel = $request->filled('ids') ? 'selected' : ($request->status ?: 'pending');
        $zipFileName = 'batch_jobs_' . $statusLabel . '_' . now()->format('Ymd_His') . '.zip';
        $zipPath     = tempnam(sys_get_temp_dir(), 'batch_zip_');

        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'Failed to create ZIP archive on server.');
        }

        $payloads = $this->buildCleanBatchPayloadsForJobs($jobs);
        $usedFilenames = [];
        foreach ($jobs as $job) {
            $payload  = $payloads[$job->id] ?? ['batch_id' => $job->batch_id ?: ('BATCH-' . $job->id)];
            $json     = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $filename = $this->formatUniqueBatchFilename($job, $usedFilenames);

            $zip->addFromString($filename, $json);
        }

        $zip->close();

        $exportToken = null;
        if ($request->status !== 'all') {
            $exportToken = $this->markPendingExportAttempt($jobs);
        }

        $extraHeaders = ['Content-Type' => 'application/zip'];
        if ($exportToken) {
            $extraHeaders['X-Export-Token'] = $exportToken;
            $extraHeaders['X-Export-Count'] = (string) $jobs->where('status', 'pending')->count();
            $extraHeaders['Access-Control-Expose-Headers'] = 'X-Export-Token, X-Export-Count';
        }

        $response = response()->download($zipPath, $zipFileName, $this->noCacheHeaders($extraHeaders))->deleteFileAfterSend(true);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
        return $response;
    }

    public function getBulkBatchPayloads(Request $request)
    {
        @set_time_limit(300);

        $selectCols = ['id', 'provider', 'batch_id', 'prompt_type', 'status', 'input_payload'];
        if ($this->hasExportTrackingColumns()) {
            $selectCols[] = 'exported_at';
        }

        $jobs = $this->buildBatchJobsDownloadQuery($request)
            ->orderBy('id', 'desc')
            ->get($selectCols);

        $payloads = $this->buildCleanBatchPayloadsForJobs($jobs);
        $usedFilenames = [];
        $items = [];
        foreach ($jobs as $job) {
            $payload  = $payloads[$job->id] ?? ['batch_id' => $job->batch_id ?: ('BATCH-' . $job->id)];
            $filename = $this->formatUniqueBatchFilename($job, $usedFilenames);

            $items[] = [
                'id'       => $job->id,
                'batch_id' => $job->batch_id,
                'filename' => $filename,
                'payload'  => $payload,
            ];
        }

        $exportToken = null;
        if ($request->status !== 'all' && !empty($items)) {
            $exportToken = $this->markPendingExportAttempt($jobs);
        }

        return response()->json([
            'success'          => true,
            'count'            => count($items),
            'export_token'     => $exportToken,
            'confirm_required' => $exportToken !== null,
            'items'            => $items,
        ], 200, $this->noCacheHeaders());
    }

    public function downloadCategories()
    {
        $categories = Category::whereNull('parent_id')
            ->whereNull('target_category_id')
            ->with([
                'translation' => fn($q) => $q->where('lang_id', 1),
                'children' => fn($q) => $q->whereNull('target_category_id')
                    ->orderBy('id')
                    ->with(['translation' => fn($tq) => $tq->where('lang_id', 1)]),
            ])
            ->orderBy('id')
            ->get()
            ->map(function($parent) {
                $parentLabels = $parent->getGlanceLabels(1);
                return [
                    'category_id'   => $parent->id,
                    'category_name' => optional($parent->translation)->name ?? ('Category #' . $parent->id),
                    'option_3'      => $parentLabels['option_3'] ?? null,
                    'option_4'      => $parentLabels['option_4'] ?? null,
                    'subcategories' => $parent->children->map(function($child) use ($parent) {
                        $child->setRelation('parent', $parent);
                        $childLabels = $child->getGlanceLabels(1);
                        return [
                            'subcategory_id'   => $child->id,
                            'subcategory_name' => optional($child->translation)->name ?? ('Subcategory #' . $child->id),
                            'option_3'         => $childLabels['option_3'] ?? null,
                            'option_4'         => $childLabels['option_4'] ?? null,
                        ];
                    })->values(),
                ];
            });

        $json = json_encode($categories, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response($json, 200, $this->noCacheHeaders([
            'Content-Type'        => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="localio_categories_and_ids.json"',
        ]));
    }

    public function downloadCountries()
    {
        $countries = \App\Models\Country::where('status', 1)
            ->orderBy('name')
            ->get()
            ->map(fn($c) => [
                'country_id'   => $c->id,
                'country_name' => $c->name,
            ])
            ->values();

        $json = json_encode($countries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response($json, 200, $this->noCacheHeaders([
            'Content-Type'        => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="localio_country_ids.json"',
        ]));
    }

    public function downloadProsCons()
    {
        $categories = Category::with([
            'translation' => fn($q) => $q->where('lang_id', 1),
            'proCons' => fn($q) => $q->where('status', 1)->orderBy('type')->orderBy('id'),
        ])
        ->whereHas('proCons', fn($q) => $q->where('status', 1))
        ->orderBy('id')
        ->get()
        ->map(function ($cat) {
            $catName = optional($cat->translation)->name ?? ($cat->name ?? ('Category #' . $cat->id));
            $pros = $cat->proCons->where('type', 'pro')->values()->map(fn($item) => [
                'id'          => $item->id,
                'text'        => $item->text,
                'description' => $item->description ?? '',
                'aliases'     => $item->aliases ?: [],
            ]);
            $cons = $cat->proCons->where('type', 'con')->values()->map(fn($item) => [
                'id'          => $item->id,
                'text'        => $item->text,
                'description' => $item->description ?? '',
                'aliases'     => $item->aliases ?: [],
            ]);

            return [
                'category_id'   => $cat->id,
                'category_name' => $catName,
                'total_pros'    => $pros->count(),
                'total_cons'    => $cons->count(),
                'pros'          => $pros,
                'cons'          => $cons,
            ];
        })
        ->values();

        $json = json_encode($categories, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response($json, 200, $this->noCacheHeaders([
            'Content-Type'        => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="localio_pros_and_cons_and_ids.json"',
        ]));
    }

    public function downloadFeatures()
    {
        $categories = Category::with([
            'translation' => fn($q) => $q->where('lang_id', 1),
            'features' => fn($q) => $q->where('status', 'active')
                ->whereHas('translations')
                ->with(['translations'])
                ->orderBy('id'),
        ])
        ->whereHas('features', fn($q) => $q->where('status', 'active')->whereHas('translations'))
        ->orderBy('id')
        ->get()
        ->map(function ($cat) {
            $catName = optional($cat->translation)->name ?? ($cat->name ?? ('Category #' . $cat->id));
            $features = $cat->features->map(function ($f) {
                $fName = $f->translations->firstWhere('lang_id', 1)?->name ?? ($f->translations->first()?->name ?? ('Feature #' . $f->id));
                return [
                    'feature_id'   => $f->id,
                    'feature_name' => $fName,
                ];
            })->values();

            return [
                'category_id'    => $cat->id,
                'category_name'  => $catName,
                'total_features' => $features->count(),
                'features'       => $features,
            ];
        })
        ->values();

        $json = json_encode($categories, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return response($json, 200, $this->noCacheHeaders([
            'Content-Type'        => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="localio_features_and_ids.json"',
        ]));
    }

    // -------------------------------------------------------------------------
    // UPLOAD BATCH RESULT JSON / ZIP (From ChatGPT) - Supports Multiple Files & Background ZIP
    // -------------------------------------------------------------------------
    public function uploadBatchZipChunk(\Illuminate\Http\Request $request, \App\Services\BatchZipImportService $zipService)
    {
        $request->validate([
            'import_id'   => 'nullable|string|max:100',
            'chunk_index' => 'required|integer|min:0',
            'chunk'       => 'required|file|max:10240',
        ]);

        try {
            $importId = $request->filled('import_id')
                ? $zipService->sanitizeImportId($request->input('import_id'))
                : $zipService->generateImportId();

            $zipService->saveChunk($importId, (int) $request->input('chunk_index'), $request->file('chunk'));

            return response()->json([
                'success'     => true,
                'import_id'   => $importId,
                'chunk_index' => (int) $request->input('chunk_index'),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function startBatchZipImport(\Illuminate\Http\Request $request, \App\Services\BatchZipImportService $zipService)
    {
        $request->validate([
            'import_id'    => 'required|string|max:100',
            'filename'     => 'required|string|max:255',
            'total_chunks' => 'required|integer|min:1|max:500',
        ]);

        try {
            $status = $zipService->assembleAndStart(
                $request->input('import_id'),
                $request->input('filename'),
                (int) $request->input('total_chunks'),
                auth()->id()
            );

            return response()->json([
                'success'     => true,
                'background'  => true,
                'import_id'   => $status['import_id'],
                'total_files' => $status['total_files'],
                'status'      => $status,
                'message'     => $status['message'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to start batch ZIP import: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to start ZIP import: ' . $e->getMessage()], 500);
        }
    }

    public function getBatchZipImportStatus(string $importId, \App\Services\BatchZipImportService $zipService)
    {
        try {
            $status = $zipService->getStatus($importId);
            if (!$status) {
                return response()->json(['success' => false, 'message' => 'Import not found.'], 404);
            }

            return response()->json([
                'success' => true,
                'status'  => $status,
            ], 200, $this->noCacheHeaders());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function stageBatchJsonFiles(\Illuminate\Http\Request $request, \App\Services\BatchZipImportService $zipService)
    {
        $request->validate([
            'import_id'      => 'nullable|string|max:100',
            'result_files'   => 'required|array|min:1|max:20',
            'result_files.*' => 'file|max:10240',
        ]);

        try {
            $importId = $request->filled('import_id')
                ? $zipService->sanitizeImportId($request->input('import_id'))
                : $zipService->generateJsonImportId();

            $files = $request->file('result_files');
            $res = $zipService->stageJsonBatch($importId, is_array($files) ? $files : [$files], auth()->id());

            return response()->json([
                'success'           => $res['success'],
                'import_id'         => $res['import_id'],
                'staged_count'      => $res['staged_count'],
                'staged_duplicates' => $res['staged_duplicates'],
                'total_staged'      => $res['total_staged'],
                'rejected'          => $res['rejected'],
                'status'            => $res['status'],
                'message'           => !empty($res['rejected'])
                    ? ($res['rejected'][0]['name'] . ': ' . $res['rejected'][0]['error'])
                    : "Staged {$res['staged_count']} JSON file(s).",
            ], $res['success'] ? 200 : 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to stage JSON batch chunk: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to stage JSON files cleanly.'], 500);
        }
    }

    public function startStagedJsonImport(\Illuminate\Http\Request $request, \App\Services\BatchZipImportService $zipService)
    {
        $request->validate([
            'import_id' => 'required|string|max:100',
            'job_id'    => 'nullable|integer|exists:ai_batch_jobs,id',
        ]);

        try {
            $status = $zipService->startStagedJsonImport(
                $request->input('import_id'),
                auth()->id(),
                $request->filled('job_id') ? (int) $request->input('job_id') : null
            );

            return response()->json([
                'success'     => true,
                'background'  => true,
                'import_id'   => $status['import_id'],
                'total_files' => $status['total_files'],
                'status'      => $status,
                'message'     => $status['message'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to start staged JSON background import: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to start background JSON import.'], 500);
        }
    }

    public function retryFailedBatchImport(string $importId, \App\Services\BatchZipImportService $zipService)
    {
        try {
            $status = $zipService->retryFailedJsonImport($importId, auth()->id());

            return response()->json([
                'success' => true,
                'status'  => $status,
                'message' => $status['message'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Failed to retry failed batch import: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 409);
        }
    }

    public function cancelBatchImport(string $importId, \App\Services\BatchZipImportService $zipService)
    {
        try {
            $status = $zipService->cancelImport($importId);

            return response()->json([
                'success' => true,
                'status'  => $status,
                'message' => $status['message'],
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 404);
        } catch (\Throwable $e) {
            Log::error('Failed to cancel batch import: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Unable to cancel import.'], 500);
        }
    }

    public function uploadBatchResult(Request $request, ?AiBatchJob $job = null)
    {
        $request->validate([
            'result_files'   => 'nullable|array',
            'result_files.*' => 'file|max:102400',
            'result_file'    => 'nullable|file|max:102400',
            'result_text'    => 'nullable|string',
        ]);

        // Direct .zip upload support (queues in background immediately)
        $uploadedZip = null;
        if ($request->hasFile('result_files')) {
            $files = is_array($request->file('result_files')) ? $request->file('result_files') : [$request->file('result_files')];
            foreach ($files as $f) {
                if ($f && $f->isValid() && strtolower($f->getClientOriginalExtension()) === 'zip') {
                    $uploadedZip = $f;
                    break;
                }
            }
        } elseif ($request->hasFile('result_file')) {
            $f = $request->file('result_file');
            if ($f && $f->isValid() && strtolower($f->getClientOriginalExtension()) === 'zip') {
                $uploadedZip = $f;
            }
        }

        if ($uploadedZip) {
            try {
                $zipService = app(\App\Services\BatchZipImportService::class);
                $importId = $zipService->generateImportId();
                $status = $zipService->initializeZipImportFromPath(
                    $importId,
                    $uploadedZip->getRealPath(),
                    $uploadedZip->getClientOriginalName(),
                    auth()->id()
                );

                return ($request->expectsJson() || $request->ajax())
                    ? response()->json([
                        'success'     => true,
                        'background'  => true,
                        'import_id'   => $status['import_id'],
                        'total_files' => $status['total_files'],
                        'status'      => $status,
                        'message'     => $status['message'],
                    ])
                    : back()->with('success', $status['message']);
            } catch (\Throwable $e) {
                return ($request->expectsJson() || $request->ajax())
                    ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                    : back()->with('error', $e->getMessage());
            }
        }

        $payloads = [];

        // 1. Multiple files
        if ($request->hasFile('result_files')) {
            $files = $request->file('result_files');
            if (!is_array($files)) {
                $files = [$files];
            }
            foreach ($files as $file) {
                if ($file && $file->isValid()) {
                    $payloads[] = [
                        'name' => $file->getClientOriginalName(),
                        'json' => file_get_contents($file->getRealPath()),
                    ];
                }
            }
        }

        // 2. Fallback to single file
        if (empty($payloads) && $request->hasFile('result_file')) {
            $file = $request->file('result_file');
            if ($file && $file->isValid()) {
                $payloads[] = [
                    'name' => $file->getClientOriginalName(),
                    'json' => file_get_contents($file->getRealPath()),
                ];
            }
        }

        // 3. Fallback to pasted text
        if (empty($payloads) && $request->filled('result_text')) {
            $payloads[] = [
                'name' => 'Pasted JSON',
                'json' => trim($request->result_text),
            ];
        }

        if (empty($payloads)) {
            $err = 'Please upload at least one JSON file or paste the JSON text.';
            return ($request->expectsJson() || $request->ajax())
                ? response()->json(['success' => false, 'message' => $err], 422)
                : back()->with('error', $err);
        }

        $processedFiles    = 0;
        $appliedFiles      = 0;
        $skippedDuplicates = 0;
        $failedFiles       = 0;
        $jobsAffected      = [];
        $totalItems        = 0;
        $totalFields       = 0;
        $totalCreated      = 0;
        $errors            = [];

        foreach ($payloads as $p) {
            $res = $this->processSingleBatchResultJson($p['json'], $job, $p['name'] ?? null);
            if ($res['success']) {
                $processedFiles++;
                if (!empty($res['already_applied'])) {
                    $skippedDuplicates++;
                } else {
                    $appliedFiles++;
                }
                if (!empty($res['job_id'])) {
                    $jobsAffected[$res['job_id']] = $res['batch_id'] ?? ('#' . $res['job_id']);
                }
                $totalItems   += $res['applied_items_count'] ?? 0;
                $totalFields  += $res['applied_fields_count'] ?? 0;
                $totalCreated += $res['newly_created_count'] ?? 0;
            } else {
                $failedFiles++;
                $errors[] = $p['name'] . ': ' . ($res['error'] ?? 'Unknown error');
            }
        }

        $jobsCount = count($jobsAffected);
        $summaryMsg = "Batch processing complete: {$appliedFiles} file(s) applied across {$jobsCount} batch job(s)";
        if ($skippedDuplicates > 0) {
            $summaryMsg .= ", {$skippedDuplicates} duplicate(s) safely skipped";
        }
        if ($totalItems > 0) {
            $summaryMsg .= " (applied to {$totalItems} record(s)";
            if ($totalCreated > 0) {
                $summaryMsg .= ", including {$totalCreated} newly created";
            }
            $summaryMsg .= " across {$totalFields} field(s))";
        }
        $summaryMsg .= ".";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success'              => $processedFiles > 0,
                'processed_files'      => $processedFiles,
                'applied_files'        => $appliedFiles,
                'skipped_duplicates'   => $skippedDuplicates,
                'failed_files'         => $failedFiles,
                'jobs_count'           => $jobsCount,
                'total_applied_items'  => $totalItems,
                'total_applied_fields' => $totalFields,
                'total_newly_created'  => $totalCreated,
                'errors'               => $errors,
                'message'              => $summaryMsg,
            ], $processedFiles > 0 ? 200 : 422);
        }

        if ($failedFiles > 0 && $processedFiles === 0) {
            return back()->with('error', 'All files failed to process: ' . implode('; ', $errors));
        }

        if ($failedFiles > 0) {
            return back()->with('warning', $summaryMsg . ' Note: ' . $failedFiles . ' file(s) failed: ' . implode('; ', $errors));
        }

        return back()->with('success', $summaryMsg);
    }

    /**
     * Compute a key-order-insensitive canonical SHA-256 hash for safe duplicate detection
     * while allowing reprocessing whenever any field value legitimately changes.
     */
    private function computeCanonicalJsonHash($value): string
    {
        $normalize = function ($node) use (&$normalize) {
            if (!is_array($node)) {
                return $node;
            }
            if (!array_is_list($node)) {
                ksort($node);
            }
            foreach ($node as $k => $v) {
                $node[$k] = $normalize($v);
            }
            return $node;
        };
        $normalized = $normalize($value);
        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private function isDuplicateCompletedPayload(?AiBatchJob $job, string $rawHash, string $canonicalHash): bool
    {
        if (!$job || $job->status !== 'completed' || empty($job->raw_response)) {
            return false;
        }
        $existingClean = trim((string) $job->raw_response);
        if (hash('sha256', $existingClean) === $rawHash) {
            return true;
        }
        $existingDecoded = json_decode($existingClean, true);
        if (is_array($existingDecoded)) {
            return $this->computeCanonicalJsonHash($existingDecoded) === $canonicalHash;
        }
        return false;
    }

    /**
     * Process a single JSON payload string for features or businesses.
     */
    public function processSingleBatchResultJson(string $rawJson, ?AiBatchJob $job = null, ?string $filename = null): array
    {
        // Clean any markdown code blocks if user pasted ```json ... ```
        $cleanJson = preg_replace('/^```(?:json)?\s*/i', '', $rawJson);
        $cleanJson = preg_replace('/\s*```$/', '', $cleanJson);
        $cleanJson = trim($cleanJson);

        if (empty($cleanJson)) {
            return ['success' => false, 'error' => 'Empty JSON content'];
        }

        $parsed = json_decode($cleanJson, true);
        if (!is_array($parsed)) {
            return ['success' => false, 'error' => 'Invalid JSON syntax: ' . json_last_error_msg()];
        }

        // Auto-detect batch job if not provided in URL
        if (!$job || !$job->exists) {
            $batchId = $parsed['batch_id'] ?? ($parsed['id'] ?? ($parsed['batch_job_id'] ?? null));

            if (!$batchId && isset($parsed['businesses']) && is_array($parsed['businesses'])) {
                foreach ($parsed['businesses'] as $b) {
                    if (is_array($b) && isset($b['batch_id'])) {
                        $batchId = $b['batch_id'];
                        break;
                    }
                }
            }
            if (!$batchId && isset($parsed['features']) && is_array($parsed['features'])) {
                foreach ($parsed['features'] as $f) {
                    if (is_array($f) && isset($f['batch_id'])) {
                        $batchId = $f['batch_id'];
                        break;
                    }
                }
            }

            if ($batchId) {
                $job = AiBatchJob::where('batch_id', $batchId)->first();
                if (!$job) {
                    $job = AiBatchJob::where('batch_id', 'like', "%{$batchId}")->first();
                }
                if (!$job && is_numeric($batchId)) {
                    $job = AiBatchJob::find($batchId);
                }
                if (!$job && preg_match('/BATCH-(\d+)/i', (string)$batchId, $m)) {
                    $job = AiBatchJob::find($m[1]);
                }
            }

            // Fallback: match by filename if provided (e.g. 5HUUQRBU.json or BATCH-MANUAL-5HUUQRBU.json)
            if (!$job && $filename && $filename !== 'Pasted JSON') {
                $fnCode = pathinfo($filename, PATHINFO_FILENAME);
                $fnCode = preg_replace('/^BATCH-(?:FEAT-)?MANUAL-/i', '', $fnCode);
                $fnCode = preg_replace('/[^A-Za-z0-9_-]/', '', $fnCode);
                if (!empty($fnCode)) {
                    $job = AiBatchJob::where('batch_id', 'like', "%{$fnCode}")->first();
                    if (!$job && is_numeric($fnCode)) {
                        $job = AiBatchJob::find($fnCode);
                    }
                }
            }

            // Fallback: match by business IDs in queue items
            if (!$job) {
                $bList = $parsed['businesses'] ?? (array_is_list($parsed) ? $parsed : []);
                $candidateBizIds = [];
                foreach ($bList as $b) {
                    if (!is_array($b)) continue;
                    $bId = $b['business_id'] ?? ($b['id'] ?? null);
                    if ($bId) $candidateBizIds[] = $bId;
                }
                if (!empty($candidateBizIds)) {
                    $matchedJobId = AiContentQueue::where('resource_type', 'business')
                        ->whereIn('resource_id', $candidateBizIds)
                        ->whereNotNull('batch_job_id')
                        ->latest('id')
                        ->value('batch_job_id');
                    if ($matchedJobId) {
                        $job = AiBatchJob::find($matchedJobId);
                    }
                }
            }

            if (!$job) {
                return [
                    'success' => false,
                    'error' => 'Could not detect which batch job this result belongs to. Please make sure the JSON includes "batch_id": "BATCH-..." matching one of your batch jobs.'
                ];
            }
        }

        $isFeatureJob = ($job->queueItems()->where('resource_type', 'category_feature')->exists())
            || str_starts_with($job->prompt_type ?: '', 'feature:')
            || isset($parsed['features']);

        // Fast-path idempotency check before entering heavy validation or DB locks
        $payloadHash   = hash('sha256', $cleanJson);
        $canonicalHash = $this->computeCanonicalJsonHash($parsed);
        if ($this->isDuplicateCompletedPayload($job, $payloadHash, $canonicalHash)) {
            return [
                'success'              => true,
                'already_applied'      => true,
                'job_id'               => $job->id,
                'batch_id'             => $job->batch_id,
                'type'                 => $isFeatureJob ? 'features' : 'businesses',
                'applied_items_count'  => 0,
                'applied_fields_count' => 0,
                'newly_created_count'  => 0,
            ];
        }

        if ($isFeatureJob) {
            $featureList = [];
            if (isset($parsed['features']) && is_array($parsed['features'])) {
                $featureList = $parsed['features'];
            } elseif (isset($parsed['results']) && is_array($parsed['results'])) {
                $featureList = $parsed['results'];
            } elseif (array_is_list($parsed)) {
                $featureList = $parsed;
            } else {
                $featureList = [$parsed];
            }

            $appliedFeaturesCount = 0;
            $appliedFieldsCount   = 0;

            DB::beginTransaction();
            try {
                // Serialize concurrent workers on the same batch job row inside the transaction
                $lockedJob = AiBatchJob::where('id', $job->id)->lockForUpdate()->first();
                if ($lockedJob) {
                    $job = $lockedJob;
                }
                if ($this->isDuplicateCompletedPayload($job, $payloadHash, $canonicalHash)) {
                    DB::rollBack();
                    return [
                        'success'              => true,
                        'already_applied'      => true,
                        'job_id'               => $job->id,
                        'batch_id'             => $job->batch_id,
                        'type'                 => 'features',
                        'applied_items_count'  => 0,
                        'applied_fields_count' => 0,
                        'newly_created_count'  => 0,
                    ];
                }

                foreach ($featureList as $fData) {
                    if (!is_array($fData)) continue;

                    $rawFeatId = $fData['feature_id'] ?? ($fData['id'] ?? null);
                    $featName  = trim($fData['feature_name'] ?? ($fData['name'] ?? ''));

                    $feat = null;
                    if ($rawFeatId) {
                        $feat = Feature::find($rawFeatId);
                    }
                    if (!$feat && !empty($featName)) {
                        $jobFeatIds = $job->queueItems()->where('resource_type', 'category_feature')->pluck('resource_id')->unique();
                        $feat = Feature::whereIn('id', $jobFeatIds)
                            ->whereHas('translations', function ($q) use ($featName) {
                                $q->where('lang_id', 1)->where('name', 'like', $featName);
                            })->first();
                    }

                    if (!$feat) {
                        Log::warning("Batch result feature not found or not matched: ID '{$rawFeatId}', name '{$featName}'");
                        continue;
                    }

                    $featId = $feat->id;
                    $appliedFeaturesCount++;

                    $jobFields = $job->queueItems()
                        ->where('resource_type', 'category_feature')
                        ->where('resource_id', $featId)
                        ->pluck('content_field')
                        ->toArray();

                    if (empty($jobFields)) {
                        $jobFields = self::FEATURE_CONTENT_FIELDS;
                    }

                    foreach ($jobFields as $field) {
                        $normalizedData = [];

                        if ($field === 'header') {
                            if (isset($fData['header']) && is_array($fData['header'])) {
                                $normalizedData = [
                                    'page_title'  => $fData['header']['page_title'] ?? ($fData['header']['title'] ?? ''),
                                    'description' => $fData['header']['description'] ?? ($fData['header']['text'] ?? ''),
                                ];
                            } else {
                                $normalizedData = [
                                    'page_title'  => $fData['page_title'] ?? ($fData['title'] ?? ''),
                                    'description' => $fData['description'] ?? ($fData['header_text'] ?? ''),
                                ];
                            }
                        } elseif ($field === 'top_rated') {
                            $src = (isset($fData['top_rated']) && is_array($fData['top_rated'])) ? $fData['top_rated'] : $fData;
                            $normalizedData = [
                                'top_rated_listing_headline' => $src['top_rated_listing_headline'] ?? ($src['headline'] ?? ''),
                                'top_rated_listing_subtext'  => $src['top_rated_listing_subtext'] ?? ($src['subtext'] ?? ''),
                            ];
                        } elseif ($field === 'top_10') {
                            $src = (isset($fData['top_10']) && is_array($fData['top_10'])) ? $fData['top_10'] : $fData;
                            $normalizedData = [
                                'compare_alternatives_headline' => $src['compare_alternatives_headline'] ?? ($src['headline'] ?? ''),
                                'compare_alternatives_subtext'  => $src['compare_alternatives_subtext'] ?? ($src['subtext'] ?? ''),
                            ];
                        } elseif ($field === 'pros_cons') {
                            $src = (isset($fData['pros_cons']) && is_array($fData['pros_cons'])) ? $fData['pros_cons'] : $fData;
                            $normalizedData = [
                                'community_says_headline' => $src['community_says_headline'] ?? ($src['headline'] ?? ''),
                                'community_says_subtext'  => $src['community_says_subtext'] ?? ($src['subtext'] ?? ''),
                            ];
                        } elseif ($field === 'explore_comparisons') {
                            $src = (isset($fData['explore_comparisons']) && is_array($fData['explore_comparisons'])) ? $fData['explore_comparisons'] : $fData;
                            $normalizedData = [
                                'explore_subcategories_headline' => $src['explore_subcategories_headline'] ?? '',
                                'explore_subcategories_subtext'  => $src['explore_subcategories_subtext'] ?? '',
                                'popular_comparisons_headline'   => $src['popular_comparisons_headline'] ?? '',
                                'popular_comparisons_subtext'    => $src['popular_comparisons_subtext'] ?? '',
                            ];
                        } elseif ($field === 'metatags') {
                            $src = (isset($fData['metatags']) && is_array($fData['metatags'])) ? $fData['metatags'] : $fData;
                            $normalizedData = [
                                'meta_title'       => $src['meta_title'] ?? '',
                                'meta_description' => $src['meta_description'] ?? '',
                            ];
                        }

                        $queueItem = AiContentQueue::firstOrNew([
                            'batch_job_id'  => $job->id,
                            'resource_type' => 'category_feature',
                            'resource_id'   => $featId,
                            'content_field' => $field,
                        ]);

                        $queueItem->openai_request_id = "feat_{$featId}_{$field}";
                        $queueItem->status            = 'completed';
                        $queueItem->result            = json_encode($normalizedData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        $queueItem->save();

                        $this->applyResultToRecord($queueItem, $normalizedData);
                        $appliedFieldsCount++;
                    }
                }

                $job->update([
                    'status'          => 'completed',
                    'completed_items' => $appliedFieldsCount,
                    'completed_at'    => now(),
                    'raw_response'    => $cleanJson,
                ]);

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error("Failed to process feature batch result: " . $e->getMessage());
                return [
                    'success' => false,
                    'error'   => 'Error applying feature batch data: ' . $e->getMessage(),
                ];
            }

            return [
                'success'             => true,
                'job_id'              => $job->id,
                'batch_id'            => $job->batch_id,
                'type'                => 'features',
                'applied_items_count' => $appliedFeaturesCount,
                'applied_fields_count'=> $appliedFieldsCount,
                'newly_created_count' => 0,
            ];
        }

        // If wrapped in {"businesses": [...]} or {"results": [...]}
        $businessList = [];
        if (isset($parsed['businesses']) && is_array($parsed['businesses'])) {
            $businessList = $parsed['businesses'];
        } elseif (isset($parsed['results']) && is_array($parsed['results'])) {
            $businessList = $parsed['results'];
        } elseif (array_is_list($parsed)) {
            $businessList = $parsed;
        } else {
            $businessList = [$parsed];
        }

        // STRICT PRE-VALIDATION (with bounded preloaded lookups to avoid N+1 SQL queries):
        // Validate all features, pros, and cons against database records BEFORE modifying any business.
        // If any feature, pro, or con does not exist in the database, reject this file.
        $validationErrors = [];
        $parsedValidationRows = [];
        $candidateNumericFeatureIds = [];
        $candidateNumericProIds = [];
        $candidateNumericConIds = [];

        $extractFeatureList = function ($bData) {
            $featItems = $bData['feature_ids'] ?? ($bData['features'] ?? null);
            if (empty($featItems)) {
                return [];
            }
            if (!is_array($featItems)) {
                $featItems = array_filter(array_map('trim', explode("\n", (string)$featItems)));
            }
            return $featItems;
        };

        $extractProConLists = function ($bData) {
            $rawPros = [];
            $rawCons = [];
            if (isset($bData['pros_cons']) && is_array($bData['pros_cons'])) {
                if (isset($bData['pros_cons']['pro_ids']) || isset($bData['pros_cons']['pros']) || isset($bData['pros_cons']['con_ids']) || isset($bData['pros_cons']['cons'])) {
                    $rawPros = $bData['pros_cons']['pro_ids'] ?? ($bData['pros_cons']['pros'] ?? []);
                    $rawCons = $bData['pros_cons']['con_ids'] ?? ($bData['pros_cons']['cons'] ?? []);
                } else {
                    foreach ($bData['pros_cons'] as $pcItem) {
                        if (!is_array($pcItem)) continue;
                        $t = strtolower($pcItem['type'] ?? 'pro');
                        if ($t === 'con') {
                            $rawCons[] = $pcItem;
                        } else {
                            $rawPros[] = $pcItem;
                        }
                    }
                }
            }
            if (empty($rawPros) && isset($bData['pro_ids'])) $rawPros = $bData['pro_ids'];
            if (empty($rawPros) && isset($bData['pros'])) $rawPros = $bData['pros'];
            if (empty($rawCons) && isset($bData['con_ids'])) $rawCons = $bData['con_ids'];
            if (empty($rawCons) && isset($bData['cons'])) $rawCons = $bData['cons'];
            if (!is_array($rawPros)) $rawPros = array_filter(array_map('trim', explode("\n", (string)$rawPros)));
            if (!is_array($rawCons)) $rawCons = array_filter(array_map('trim', explode("\n", (string)$rawCons)));
            return [$rawPros, $rawCons];
        };

        foreach ($businessList as $bIndex => $bData) {
            if (!is_array($bData)) continue;
            $bLabel = trim($bData['business_name'] ?? ($bData['name'] ?? ($bData['business_id'] ?? ('Item #' . ($bIndex + 1)))));
            $featItems = $extractFeatureList($bData);
            [$rawPros, $rawCons] = $extractProConLists($bData);

            foreach ($featItems as $featItem) {
                $val = is_array($featItem) ? ($featItem['feature_id'] ?? ($featItem['id'] ?? ($featItem['name'] ?? ($featItem['feature_name'] ?? null)))) : $featItem;
                if ($val !== null && $val !== '' && is_numeric($val)) {
                    $candidateNumericFeatureIds[] = (int)$val;
                }
            }
            foreach ($rawPros as $pItem) {
                $pId = is_array($pItem) ? ($pItem['id'] ?? ($pItem['category_pro_con_id'] ?? null)) : (is_numeric($pItem) ? (int)$pItem : null);
                if ($pId) $candidateNumericProIds[] = (int)$pId;
            }
            foreach ($rawCons as $cItem) {
                $cId = is_array($cItem) ? ($cItem['id'] ?? ($cItem['category_pro_con_id'] ?? null)) : (is_numeric($cItem) ? (int)$cItem : null);
                if ($cId) $candidateNumericConIds[] = (int)$cId;
            }

            $parsedValidationRows[] = [$bLabel, $featItems, $rawPros, $rawCons];
        }

        // Bounded preloaded sets for numeric IDs
        $validFeatureIdSet = [];
        foreach (array_chunk(array_values(array_unique($candidateNumericFeatureIds)), 500) as $idChunk) {
            foreach (Feature::whereIn('id', $idChunk)->where('status', 'active')->pluck('id') as $fid) {
                $validFeatureIdSet[(int)$fid] = true;
            }
        }
        $validProIdSet = [];
        foreach (array_chunk(array_values(array_unique($candidateNumericProIds)), 500) as $idChunk) {
            foreach (\App\Models\CategoryProCon::whereIn('id', $idChunk)->where('type', 'pro')->where('status', 1)->pluck('id') as $pid) {
                $validProIdSet[(int)$pid] = true;
            }
        }
        $validConIdSet = [];
        foreach (array_chunk(array_values(array_unique($candidateNumericConIds)), 500) as $idChunk) {
            foreach (\App\Models\CategoryProCon::whereIn('id', $idChunk)->where('type', 'con')->where('status', 1)->pluck('id') as $cid) {
                $validConIdSet[(int)$cid] = true;
            }
        }

        // Memoized string validation caches (preserve exact SQL LIKE / JSON_CONTAINS rules without repeated queries)
        $featureStringCache = [];
        $proConStringCache = [];

        foreach ($parsedValidationRows as [$bLabel, $featItems, $rawPros, $rawCons]) {
            // 1. Validate features
            foreach ($featItems as $featItem) {
                $val = is_array($featItem) ? ($featItem['feature_id'] ?? ($featItem['id'] ?? ($featItem['name'] ?? ($featItem['feature_name'] ?? null)))) : $featItem;
                if ($val === null || $val === '') continue;

                $exists = false;
                if (is_numeric($val)) {
                    $exists = isset($validFeatureIdSet[(int)$val]);
                } elseif (is_string($val)) {
                    $cleanFeat = trim($val);
                    $cacheKey = mb_strtolower($cleanFeat);
                    if (!array_key_exists($cacheKey, $featureStringCache)) {
                        $featureStringCache[$cacheKey] = Feature::where('status', 'active')
                            ->whereHas('translations', function($t) use ($cleanFeat) {
                                $t->where('name', 'like', $cleanFeat);
                            })->exists();
                    }
                    $exists = $featureStringCache[$cacheKey];
                }
                if (!$exists) {
                    $validationErrors[] = "Feature '{$val}' for '{$bLabel}' does not exist in active features database.";
                }
            }

            // 2. Validate pros
            foreach ($rawPros as $pItem) {
                $pId = is_array($pItem) ? ($pItem['id'] ?? ($pItem['category_pro_con_id'] ?? null)) : (is_numeric($pItem) ? (int)$pItem : null);
                $pText = is_array($pItem) ? ($pItem['text'] ?? ($pItem['name'] ?? null)) : (is_string($pItem) && !is_numeric($pItem) ? trim($pItem) : null);

                $exists = false;
                if ($pId) {
                    $exists = isset($validProIdSet[(int)$pId]);
                } elseif (!empty($pText)) {
                    $cleanText = trim($pText);
                    $cacheKey = 'pro:' . mb_strtolower($cleanText);
                    if (!array_key_exists($cacheKey, $proConStringCache)) {
                        $proConStringCache[$cacheKey] = \App\Models\CategoryProCon::where('type', 'pro')->where('status', 1)
                            ->where(function($q) use ($cleanText) {
                                $q->whereRaw('LOWER(text) = ?', [strtolower($cleanText)])
                                  ->orWhereJsonContains('aliases', $cleanText);
                            })->exists();
                    }
                    $exists = $proConStringCache[$cacheKey];
                }
                if (!$exists) {
                    $itemIdentifier = $pId ?: $pText ?: json_encode($pItem);
                    $validationErrors[] = "Pro '{$itemIdentifier}' for '{$bLabel}' does not exist in active pros database.";
                }
            }

            // 3. Validate cons
            foreach ($rawCons as $cItem) {
                $cId = is_array($cItem) ? ($cItem['id'] ?? ($cItem['category_pro_con_id'] ?? null)) : (is_numeric($cItem) ? (int)$cItem : null);
                $cText = is_array($cItem) ? ($cItem['text'] ?? ($cItem['name'] ?? null)) : (is_string($cItem) && !is_numeric($cItem) ? trim($cItem) : null);

                $exists = false;
                if ($cId) {
                    $exists = isset($validConIdSet[(int)$cId]);
                } elseif (!empty($cText)) {
                    $cleanText = trim($cText);
                    $cacheKey = 'con:' . mb_strtolower($cleanText);
                    if (!array_key_exists($cacheKey, $proConStringCache)) {
                        $proConStringCache[$cacheKey] = \App\Models\CategoryProCon::where('type', 'con')->where('status', 1)
                            ->where(function($q) use ($cleanText) {
                                $q->whereRaw('LOWER(text) = ?', [strtolower($cleanText)])
                                  ->orWhereJsonContains('aliases', $cleanText);
                            })->exists();
                    }
                    $exists = $proConStringCache[$cacheKey];
                }
                if (!$exists) {
                    $itemIdentifier = $cId ?: $cText ?: json_encode($cItem);
                    $validationErrors[] = "Con '{$itemIdentifier}' for '{$bLabel}' does not exist in active cons database.";
                }
            }
        }

        if (!empty($validationErrors)) {
            $msg = 'Validation failed: ' . implode('; ', array_slice($validationErrors, 0, 5));
            if (count($validationErrors) > 5) {
                $msg .= ' (and ' . (count($validationErrors) - 5) . ' more)';
            }
            return [
                'success' => false,
                'error'   => $msg,
            ];
        }

        $appliedBusinessesCount = 0;
        $appliedFieldsCount     = 0;
        $newlyCreatedCount      = 0;

        DB::beginTransaction();
        try {
            // Serialize concurrent workers targeting the same batch job row via MySQL InnoDB row lock
            if ($job && $job->exists) {
                $lockedJob = AiBatchJob::where('id', $job->id)->lockForUpdate()->first();
                if ($lockedJob) {
                    $job = $lockedJob;
                }
            }

            if ($this->isDuplicateCompletedPayload($job, $payloadHash, $canonicalHash)) {
                DB::rollBack();
                return [
                    'success'              => true,
                    'already_applied'      => true,
                    'job_id'               => $job->id,
                    'batch_id'             => $job->batch_id,
                    'type'                 => 'businesses',
                    'applied_items_count'  => 0,
                    'applied_fields_count' => 0,
                    'newly_created_count'  => 0,
                ];
            }

            foreach ($businessList as $bData) {
            if (!is_array($bData)) continue;

            $rawBizId = $bData['business_id'] ?? ($bData['id'] ?? null);
            $rawName  = $bData['business_name'] ?? ($bData['name'] ?? '');
            $bizName  = (is_string($rawName) || is_numeric($rawName)) ? trim((string)$rawName) : '';
            $rawUrl   = $bData['business_url'] ?? ($bData['url'] ?? ($bData['permanent_url'] ?? ($bData['website'] ?? ($bData['website_url'] ?? ''))));
            $bizUrl   = $this->sanitizeBusinessUrl($rawUrl);

            $biz = null;

            // 1. If rawBizId is provided, check if it matches a business in this batch job or globally
            if ($rawBizId) {
                if ($job && $job->queueItems()->where('resource_type', 'business')->where('resource_id', $rawBizId)->exists()) {
                    $biz = Business::find($rawBizId);
                } elseif (!$biz) {
                    $biz = Business::find($rawBizId);
                }
            }

            // 2. Try matching by business name against businesses in this batch job
            if (!$biz && !empty($bizName) && $job) {
                $jobBizIds = $job->queueItems()->where('resource_type', 'business')->pluck('resource_id')->unique();
                $biz = Business::whereIn('id', $jobBizIds)
                    ->whereHas('translations', function($q) use ($bizName) {
                        $q->where('name', 'like', "%{$bizName}%");
                    })->first();
            }

            // 2b. Try matching by URL against businesses in this batch job
            if (!$biz && !empty($bizUrl) && $job) {
                $jobBizIds = $job->queueItems()->where('resource_type', 'business')->pluck('resource_id')->unique();
                $biz = $this->findBusinessByUrl($bizUrl, null, $jobBizIds);
            }

            // 3. Try matching globally by business name in translations (exact, case-insensitive, or cleaned)
            if (!$biz && !empty($bizName)) {
                $cleanName = trim(preg_replace('/\s*\([^)]*\)/', '', $bizName)); // remove trailing (Web Hosting)
                $matchedBizId = BusinessTranslation::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($bizName))])->value('business_id')
                    ?? BusinessTranslation::whereRaw('LOWER(TRIM(name)) = ?', [strtolower(trim($cleanName))])->value('business_id');
                if ($matchedBizId) {
                    $biz = Business::find($matchedBizId);
                }
            }

            // 3b. Try matching globally by permanent URL (exact normalized match)
            if (!$biz && !empty($bizUrl)) {
                $biz = $this->findBusinessByUrl($bizUrl);
            }

            // 4. Fallback: If no ID, name, or URL could match and this batch job only has 1 business in its queue items
            if (!$biz && $job && empty($rawBizId)) {
                $jobBizIds = $job->queueItems()->where('resource_type', 'business')->pluck('resource_id')->unique()->values();
                if ($jobBizIds->count() === 1) {
                    $biz = Business::find($jobBizIds->first());
                }
            }

            // 6. If business still does not exist, re-check with lockForUpdate before auto-creating to prevent duplicates
            if (!$biz && !empty($bizName)) {
                $cleanName = trim(preg_replace('/\s*\([^)]*\)/', '', $bizName));
                $lockedMatchId = BusinessTranslation::whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($cleanName)])
                    ->lockForUpdate()
                    ->value('business_id');
                if ($lockedMatchId) {
                    $biz = Business::find($lockedMatchId);
                } elseif (!empty($bizUrl)) {
                    $biz = $this->findBusinessByUrl($bizUrl);
                }

                if (!$biz) {
                    $baseSlug = Str::slug($cleanName);
                    if (empty($baseSlug)) {
                        $baseSlug = 'business-' . time() . '-' . rand(100, 999);
                    }
                    $slug = $baseSlug;
                    $counter = 1;
                    while (BusinessTranslation::where('slug', $slug)->exists()) {
                        $slug = $baseSlug . '-' . $counter;
                        $counter++;
                    }

                    $affLinkInitial = is_string($bData['affiliate_link'] ?? ($bData['affiliate_url'] ?? '')) ? trim((string)($bData['affiliate_link'] ?? ($bData['affiliate_url'] ?? ''))) : '';
                    $isAffInitial = (!empty($affLinkInitial) || !empty($bData['is_affiliate'])) ? 1 : 0;
                    $biz = Business::create([
                        'permanent_url'        => $bizUrl ?: null,
                        'affiliate_link'       => $affLinkInitial ?: null,
                        'status'               => 0,
                        'created_by'           => auth()->id() ?? 1,
                        'is_affiliate'         => $isAffInitial,
                        'active_all_countries' => 1,
                        'category_id'          => null,
                    ]);

                    BusinessTranslation::create([
                        'business_id' => $biz->id,
                        'lang_id'     => 1,
                        'name'        => $cleanName,
                        'slug'        => $slug,
                        'status'      => 0,
                    ]);

                    $biz->languages()->syncWithoutDetaching([1]);
                    $newlyCreatedCount = ($newlyCreatedCount ?? 0) + 1;
                }
            }

            if (!$biz) continue;
            $bizId = $biz->id;
            $appliedBusinessesCount++;
            $bizAppliedFields = 0;

            // Automatically fix/update permanent_url on existing businesses when batch provides a valid URL
            if (!empty($bizUrl)) {
                $this->updateBusinessUrlFromBatch($biz, $bizUrl);
            }

            // Order fields so 'categories' is processed first to set category_id before pros_cons & features!
            $orderedFields = self::CONTENT_FIELDS;
            if (($catIdx = array_search('categories', $orderedFields)) !== false) {
                unset($orderedFields[$catIdx]);
                array_unshift($orderedFields, 'categories');
            }

            // Preload existing queue items for this batch + business once instead of per-field SELECTs
            $existingQueueByField = $job
                ? AiContentQueue::where('batch_job_id', $job->id)
                    ->where('resource_type', 'business')
                    ->where('resource_id', $bizId)
                    ->get()
                    ->keyBy('content_field')
                : collect();

            $ensureDefaultLangForBiz = true;
            foreach ($orderedFields as $field) {
                $fieldVal = null;
                $hasField = false;

                if ($field === 'categories') {
                    $catField = $bData['categories'] ?? [];
                    if (!is_array($catField)) {
                        $catField = ['category_name' => $catField];
                    }
                    foreach ([
                        'primary_category_id', 'primary_category', 'primary_category_name',
                        'primary_subcategory_id', 'primary_subcategory', 'primary_subcategory_name',
                        'category_id', 'category', 'category_name',
                        'subcategory_id', 'subcategory', 'subcategory_name',
                        'parent_category_id', 'parent_category_name', 'parent_category',
                        'category_ids', 'subcategory_ids', 'subcategories'
                    ] as $k) {
                        if (isset($bData[$k]) && !isset($catField[$k])) {
                            $catField[$k] = $bData[$k];
                        }
                    }
                    if (!empty($catField) || isset($bData['categories'])) {
                        $fieldVal = $catField;
                        $hasField = true;
                    }
                } elseif ($field === 'rating') {
                    if (array_key_exists('rating', $bData)) {
                        $fieldVal = $bData['rating'];
                        $hasField = true;
                    } elseif ($existingQueueByField->has('rating')) {
                        // Batch job requested rating, but result omitted it -> accept as null
                        $fieldVal = null;
                        $hasField = true;
                    }
                } else {
                    if (isset($bData[$field])) {
                        $fieldVal = $bData[$field];
                        $hasField = true;
                    }
                }

                if (!$hasField) continue;

                $normalizedData = [];
                if ($field === 'categories') {
                    if (is_array($fieldVal)) {
                        if (array_is_list($fieldVal)) {
                            $normalizedData = $fieldVal;
                        } else {
                            $rawPriCat = $fieldVal['primary_category_id'] ?? ($fieldVal['category_id'] ?? null);
                            $primaryCatId = is_numeric($rawPriCat) ? (int)$rawPriCat : $rawPriCat;
                            $rawPriSub = $fieldVal['primary_subcategory_id'] ?? ($fieldVal['subcategory_id'] ?? null);
                            $primarySubId = is_numeric($rawPriSub) ? (int)$rawPriSub : $rawPriSub;
                            $normalizeIdList = function ($list) {
                                if (!is_array($list)) return [];
                                $out = [];
                                foreach ($list as $v) {
                                    if (is_numeric($v) && (int)$v > 0) {
                                        $out[] = (int)$v;
                                    } elseif (is_string($v) && trim($v) !== '') {
                                        $out[] = trim($v);
                                    }
                                }
                                return array_values($out);
                            };
                            $catIds = isset($fieldVal['category_ids']) ? $normalizeIdList($fieldVal['category_ids']) : [];
                            $subIds = isset($fieldVal['subcategory_ids']) ? $normalizeIdList($fieldVal['subcategory_ids']) : [];

                            $normalizedData = [
                                'primary_category_id'    => $primaryCatId,
                                'primary_subcategory_id' => $primarySubId,
                                'category_ids'           => $catIds,
                                'subcategory_ids'        => $subIds,
                            ];
                            if (isset($fieldVal['subcategories'])) $normalizedData['subcategories'] = $fieldVal['subcategories'];
                            if (isset($fieldVal['primary_category'])) $normalizedData['primary_category'] = $fieldVal['primary_category'];
                            if (isset($fieldVal['primary_subcategory'])) $normalizedData['primary_subcategory'] = $fieldVal['primary_subcategory'];
                            if (isset($fieldVal['primary_category_name'])) $normalizedData['primary_category_name'] = $fieldVal['primary_category_name'];
                            if (isset($fieldVal['primary_subcategory_name'])) $normalizedData['primary_subcategory_name'] = $fieldVal['primary_subcategory_name'];
                            if (isset($fieldVal['category'])) $normalizedData['category'] = $fieldVal['category'];
                            if (isset($fieldVal['category_name'])) $normalizedData['category_name'] = $fieldVal['category_name'];
                            if (isset($fieldVal['subcategory'])) $normalizedData['subcategory'] = $fieldVal['subcategory'];
                            if (isset($fieldVal['subcategory_name'])) $normalizedData['subcategory_name'] = $fieldVal['subcategory_name'];
                            if (isset($fieldVal['parent_category_id'])) $normalizedData['parent_category_id'] = $fieldVal['parent_category_id'];
                            if (isset($fieldVal['parent_category_name'])) $normalizedData['parent_category_name'] = $fieldVal['parent_category_name'];
                        }
                    } elseif (is_numeric($fieldVal) || is_string($fieldVal)) {
                        $normalizedData = ['category_id' => $fieldVal];
                    }
                } elseif (in_array($field, ['short_description', 'long_description', 'what_is', 'reviews_description'])) {
                    $normalizedData = [$field => is_string($fieldVal) ? trim($fieldVal) : ''];
                } elseif ($field === 'usps' && is_array($fieldVal)) {
                    $normalizedData = ['usps' => array_values(array_filter(array_map('trim', $fieldVal)))];
                } elseif ($field === 'faqs' && is_array($fieldVal)) {
                    $normalizedData = ['faqs' => $fieldVal];
                } elseif ($field === 'services' && is_array($fieldVal)) {
                    $normalizedData = $fieldVal;
                } elseif ($field === 'pros_cons' && is_array($fieldVal)) {
                    $normalizedData = [
                        'pro_ids' => isset($fieldVal['pro_ids']) && is_array($fieldVal['pro_ids']) ? array_values(array_map('intval', $fieldVal['pro_ids'])) : [],
                        'con_ids' => isset($fieldVal['con_ids']) && is_array($fieldVal['con_ids']) ? array_values(array_map('intval', $fieldVal['con_ids'])) : [],
                    ];
                } elseif ($field === 'features' && is_array($fieldVal)) {
                    $normalizedData = ['features' => $fieldVal];
                } elseif ($field === 'active_countries' && is_array($fieldVal)) {
                    $activeAll = !empty($fieldVal['active_all_countries']);
                    if ($activeAll) {
                        $normalizedData = ['active_all_countries' => true];
                    } else {
                        $countryIds = $fieldVal['country_ids'] ?? [];
                        $countryCodes = $fieldVal['country_codes'] ?? ($fieldVal['countries'] ?? []);
                        $normalizedData = [
                            'active_all_countries' => false,
                            'country_ids'          => is_array($countryIds) ? array_values(array_filter(array_map('intval', $countryIds))) : [],
                            'country_codes'        => is_array($countryCodes) ? array_values($countryCodes) : [],
                        ];
                    }
                } elseif ($field === 'rating') {
                    $rVal = is_array($fieldVal) ? ($fieldVal['rating'] ?? $fieldVal['value'] ?? null) : $fieldVal;
                    if ($rVal !== null && $rVal !== '' && is_numeric($rVal)) {
                        $rFloat = round((float)$rVal, 2);
                        $rFloat = max(1.0, min(5.0, $rFloat));
                        $normalizedData = ['rating' => $rFloat];
                    } else {
                        $normalizedData = ['rating' => null];
                    }
                }

                // Use preloaded queue item or instantiate new record
                $queueItem = $existingQueueByField->get($field) ?? new AiContentQueue([
                    'batch_job_id'  => $job ? $job->id : null,
                    'resource_type' => 'business',
                    'resource_id'   => $bizId,
                    'content_field' => $field,
                ]);

                $queueItem->openai_request_id = "biz_{$bizId}_{$field}";
                $queueItem->status            = 'completed';
                $queueItem->result            = json_encode($normalizedData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $queueItem->save();

                // Apply directly to database record (defer translation sync until after all fields for this business complete)
                try {
                    $this->applyResultToRecord($queueItem, $normalizedData, false, false, $ensureDefaultLangForBiz);
                    $ensureDefaultLangForBiz = false;
                    $appliedFieldsCount++;
                    $isSubstantive = ($field !== 'rating' || ($normalizedData['rating'] ?? null) !== null);
                    if ($isSubstantive) {
                        $bizAppliedFields++;
                    }
                    if ($field === 'categories') {
                        $biz->refresh();
                    }
                } catch (\Exception $e) {
                    Log::error("Failed to auto-apply field {$field} for business {$bizId}: " . $e->getMessage());
                }
            }

            // Ingest basic business information ("At a glance" fields)
            $bGlanceLabels = $biz->getGlanceLabels(1);
            $bOpt3Label = $bGlanceLabels['option_3'] ?? null;
            $bOpt4Label = $bGlanceLabels['option_4'] ?? null;

            $glanceUpdates = [];
            if (array_key_exists('main_offering', $bData)) {
                $glanceUpdates['main_offering'] = (is_string($bData['main_offering']) && trim($bData['main_offering']) !== '') ? trim($bData['main_offering']) : null;
            }
            if (array_key_exists('suitable_for', $bData)) {
                $glanceUpdates['suitable_for'] = (is_string($bData['suitable_for']) && trim($bData['suitable_for']) !== '') ? trim($bData['suitable_for']) : null;
            }

            $hasOpt3Key = array_key_exists('glance_option_3', $bData) || array_key_exists('option_3', $bData) || array_key_exists('hosting_options', $bData);
            if ($hasOpt3Key) {
                $rawOpt3 = $bData['glance_option_3'] ?? ($bData['option_3'] ?? ($bData['hosting_options'] ?? null));
                $glanceUpdates['glance_option_3'] = (is_string($rawOpt3) && trim($rawOpt3) !== '') ? trim($rawOpt3) : null;
            }

            $hasOpt4Key = array_key_exists('glance_option_4', $bData) || array_key_exists('option_4', $bData) || array_key_exists('website_tools', $bData);
            if ($hasOpt4Key) {
                $rawOpt4 = $bData['glance_option_4'] ?? ($bData['option_4'] ?? ($bData['website_tools'] ?? null));
                $glanceUpdates['glance_option_4'] = (is_string($rawOpt4) && trim($rawOpt4) !== '') ? trim($rawOpt4) : null;
            }

            if (!empty($glanceUpdates)) {
                BusinessTranslation::where('business_id', $bizId)
                    ->where('lang_id', 1)
                    ->update($glanceUpdates);
            }

            // Ingest service guide & comparison fit summary
            $serviceGuideUpdates = [];
            $sGuideVal = $bData['services']['service_guide_html'] ?? ($bData['services']['service_guide'] ?? ($bData['service_guide_html'] ?? ($bData['service_guide'] ?? null)));
            if ($sGuideVal !== null) {
                $serviceGuideUpdates['service_guide_html'] = is_string($sGuideVal) ? trim($sGuideVal) : null;
            }
            $cFitVal = $bData['services']['comparison_fit_summary'] ?? ($bData['services']['fit_summary'] ?? ($bData['comparison_fit_summary'] ?? ($bData['fit_summary'] ?? null)));
            if ($cFitVal !== null) {
                $serviceGuideUpdates['comparison_fit_summary'] = is_string($cFitVal) ? trim($cFitVal) : null;
            }
            if (!empty($serviceGuideUpdates)) {
                BusinessTranslation::where('business_id', $bizId)
                    ->where('lang_id', 1)
                    ->update($serviceGuideUpdates);
            }

            // Also ingest affiliate link / websites from batch result if provided
            $affLink = trim($bData['affiliate_link'] ?? ($bData['affiliate_url'] ?? ($bData['affiliate'] ?? '')));
            if (!empty($affLink)) {
                $biz->affiliate_link = $affLink;
                $biz->is_affiliate = 1;
                $biz->save();
            } elseif (isset($bData['is_affiliate'])) {
                $biz->is_affiliate = $bData['is_affiliate'] ? 1 : 0;
                $biz->save();
            }
            if (!empty($bData['websites']) && is_array($bData['websites'])) {
                $hasAff = false;
                foreach ($bData['websites'] as $wEntry) {
                    if (!is_array($wEntry)) continue;
                    $cId = $wEntry['country_id'] ?? null;
                    if (!$cId && !empty($wEntry['country_code'])) {
                        $cId = \App\Models\Country::where('country_code', strtoupper($wEntry['country_code']))->value('id');
                    }
                    $wUrl = trim($wEntry['url'] ?? ($wEntry['website_url'] ?? ''));
                    $wAff = isset($wEntry['is_affiliate']) ? (bool)$wEntry['is_affiliate'] : true;
                    if ($cId && !empty($wUrl)) {
                        \App\Models\BusinessWebsite::updateOrCreate(
                            ['business_id' => $biz->id, 'country_id' => $cId],
                            ['website_url' => $wUrl, 'is_affiliate' => $wAff ? 1 : 0, 'status' => 1]
                        );
                        if ($wAff) $hasAff = true;
                    }
                }
                if ($hasAff) {
                    $biz->is_affiliate = 1;
                    $biz->save();
                }
            }

            $hasUploadedBatchInfo = $bizAppliedFields > 0
                || !empty($glanceUpdates)
                || !empty($serviceGuideUpdates)
                || !empty($affLink)
                || (!empty($bData['websites']) && is_array($bData['websites']));

            if ($hasUploadedBatchInfo) {
                // Activate business on frontend now that content has been added
                $biz->update(['status' => 1]);
                BusinessTranslation::where('business_id', $bizId)->update(['status' => 1]);
            }

            // Sync English translation source hashes ONCE per affected business after all fields & glance updates
            try {
                \App\Services\BusinessTranslationService::syncBusinessEnglishSource($bizId);
            } catch (\Throwable $e) {
                Log::warning("Could not sync business English translation hashes for business {$bizId}: " . $e->getMessage());
            }
        }

            // Update batch job atomically inside the same transaction as business/queue writes
            $completedCount = $job->queueItems()->where('status', 'completed')->count();
            $job->update([
                'status'          => 'completed',
                'completed_items' => $completedCount > 0 ? $completedCount : $appliedFieldsCount,
                'completed_at'    => now(),
                'raw_response'    => $cleanJson,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error("Failed to process batch result: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            $msgLower = strtolower($e->getMessage());
            $isTransient = false;
            foreach (['deadlock', 'lock wait timeout', 'server has gone away', 'lost connection', 'try restarting transaction', 'sqlstate[40001]', 'sqlstate[hy000]'] as $needle) {
                if (str_contains($msgLower, $needle)) {
                    $isTransient = true;
                    break;
                }
            }
            return [
                'success'   => false,
                'transient' => $isTransient,
                'error'     => 'Error applying batch data: ' . $e->getMessage(),
            ];
        }

        return [
            'success'              => true,
            'job_id'               => $job->id,
            'batch_id'             => $job->batch_id,
            'type'                 => 'businesses',
            'applied_items_count'  => $appliedBusinessesCount,
            'applied_fields_count' => $appliedFieldsCount,
            'newly_created_count'  => $newlyCreatedCount,
        ];
    }

    // -------------------------------------------------------------------------
    // EXAMPLE OUTPUT JSON FOR CHATGPT
    // -------------------------------------------------------------------------
    public static function getBatchResultExampleJson(): string
    {
        $example = [
            'batch_id'   => 'BATCH-MANUAL-SAMPLE1234',
            'businesses' => [
                [
                    "business_id"         => 101,
                    "business_name"       => "HostGator",
                    "business_url"        => "https://www.hostgator.com",
                    "short_description"   => "Leading web hosting provider offering shared, VPS, and dedicated servers with unmetered bandwidth.",
                    "long_description"    => "HostGator is a global provider of web hosting and related services. Founded in a Florida dorm room, it has grown into a world-leading provider of Shared, Reseller, VPS, and Dedicated web hosting.",
                    "usps"                => [
                        "99.9% Uptime Guarantee",
                        "Free SSL Certificate Included",
                        "One-Click WordPress Installs",
                        "24/7/365 Live Support"
                    ],
                    "what_is"             => "A comprehensive web hosting platform catering to personal blogs, small businesses, and scalable enterprise web apps.",
                    "main_offering"       => "Web hosting and domain services",
                    "suitable_for"        => "Website owners, bloggers, small businesses, and online stores",
                    "glance_option_3"     => "Shared hosting, WordPress hosting, VPS, and dedicated servers",
                    "glance_option_4"     => "WordPress installation, website management, and ecommerce tools",
                    "reviews_description" => "A reliable, beginner-friendly web hosting solution with flexible pricing tiers and 24/7 customer support.",
                    "pros_cons"           => [
                        "pro_ids" => [20, 22, 24],
                        "con_ids" => [21, 23]
                    ],
                    "features"            => [1007, 1008, 1012],
                    "services"            => [
                        "top_text"               => "Whether launching your first site or scaling enterprise operations, HostGator delivers flexible cloud servers and management.",
                        "service_guide_html"     => "<h3>Managing WordPress websites or PHP applications?</h3><p>Cloudways Flexible provides managed hosting with infrastructure choices and tools for managing multiple applications.</p><h3>Running a WordPress store with changing traffic?</h3><p>Cloudways Autonomous adjusts hosting resources automatically as demand changes.</p><h3>Developing Node.js applications?</h3><p>Cloudways Velocity provides a managed environment for deploying and updating applications.</p>",
                        "comparison_fit_summary" => "Suitable for website owners, agencies, and developers seeking managed cloud hosting, application management tools, and flexible infrastructure options.",
                        "bottom_text"            => "Includes automated SSL certificates, email accounts, control panel administration, and daily website backups."
                    ],
                    "faqs"                => [
                        [
                            "category" => "Domains & Plans",
                            "question" => "Does HostGator provide a free domain name?",
                            "answer"   => "Yes, HostGator includes a free domain name for the first year with select annual hosting plans."
                        ],
                        [
                            "category" => "Migration & Setup",
                            "question" => "Can I easily migrate an existing site to HostGator?",
                            "answer"   => "Yes, HostGator offers free cPanel website migration assistance for qualifying new accounts."
                        ]
                    ],
                    "categories"          => [
                        "primary_category_id"    => 11,
                        "primary_subcategory_id" => null,
                        "category_ids"           => [11, 30],
                        "subcategory_ids"        => [19, 20, 23, 32, 33, 50]
                    ],
                    "active_countries"    => [
                        "active_all_countries" => true
                    ],
                    "rating"              => 4.7
                ],
                [
                    "business_id"         => 102,
                    "business_name"       => "CloudFlare & Enterprise Hosting (Primary Subcategory Example)",
                    "short_description"   => "High-performance edge cloud platform providing CDN, DNS, DDoS protection, and cloud server hosting.",
                    "long_description"    => "An integrated global cloud platform that delivers security, performance, and reliability across edge networks and cloud infrastructure.",
                    "usps"                => [
                        "Global Anycast Network across 300+ cities",
                        "Enterprise DDoS protection",
                        "Integrated Serverless Workers",
                        "Sub-millisecond DNS resolution"
                    ],
                    "what_is"             => "A unified cloud infrastructure and edge networking platform.",
                    "reviews_description" => "Industry-standard CDN and edge compute provider with robust enterprise security capabilities.",
                    "pros_cons"           => [
                        "pro_ids" => [25, 26],
                        "con_ids" => [27]
                    ],
                    "services"            => [
                        "top_text"    => "Secure regional infrastructure optimized for low latency and high availability.",
                        "bottom_text" => "Automated edge routing and enterprise threat intelligence."
                    ],
                    "faqs"                => [
                        [
                            "category" => "Coverage & Availability",
                            "question" => "Which countries do you operate in?",
                            "answer"   => "Services are distributed globally across more than 100 countries."
                        ]
                    ],
                    "categories"          => [
                        "primary_category_id"    => null,
                        "primary_subcategory_id" => 23,
                        "category_ids"           => [],
                        "subcategory_ids"        => [23, 20]
                    ],
                    "active_countries"    => [
                        "active_all_countries" => false,
                        "country_ids"          => [1, 2, 3, 4, 5]
                    ],
                    "rating"              => 4.8
                ]
            ]
        ];

        return json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }


    public static function getFeatureBatchResultExampleJson(): string
    {
        $example = [
            [
                "feature_id"   => 1007,
                "feature_name" => "Server resource isolation",
                "header"       => [
                    "page_title"  => "Top Web Hosting with Server Resource Isolation",
                    "description" => "Discover leading web hosting providers featuring dedicated server resource isolation for enhanced stability, security, and consistent high performance."
                ]
            ],
            [
                "feature_id"   => 1006,
                "feature_name" => "Control panel",
                "header"       => [
                    "page_title"  => "Best Web Hosting with Intuitive Control Panel",
                    "description" => "Compare top-tier hosting plans providing comprehensive control panel management, effortless database configuration, and 1-click script deployments."
                ]
            ]
        ];

        return json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }


    /**
     * Apply Categories and Subcategories to a Business from IDs or names.
     * Returns true if at least one valid category or subcategory was applied.
     */
    public static function applyCategoriesToBusiness(Business $business, $catData): bool
    {
        $primaryCatId = null;
        $secondaryCatIds = [];
        $subCatIds = [];

        $resolveCatId = fn($val) => self::resolveCategoryIdStatic($val);

        if (is_string($catData) || is_numeric($catData)) {
            $resolved = $resolveCatId($catData);
            if ($resolved) {
                $primaryCatId = $resolved;
            }
        } elseif (is_array($catData)) {
            // Check primary subcategory FIRST so a subcategory can be the primary category!
            $rawPrimarySub = $catData['primary_subcategory_id'] ?? ($catData['primary_subcategory'] ?? ($catData['primary_subcategory_name'] ?? ($catData['subcategory_id'] ?? ($catData['subcategory_name'] ?? ($catData['subcategory'] ?? null)))));
            $rawPrimaryCat = $catData['primary_category_id'] ?? ($catData['primary_category'] ?? ($catData['primary_category_name'] ?? ($catData['category_id'] ?? ($catData['category_name'] ?? ($catData['category'] ?? null)))));

            if (!empty($rawPrimarySub) && ($cid = $resolveCatId($rawPrimarySub))) {
                $primaryCatId = $cid;
                // If a parent category was also provided, add it to secondary
                if (!empty($rawPrimaryCat) && ($pCid = $resolveCatId($rawPrimaryCat)) && $pCid !== $primaryCatId) {
                    $secondaryCatIds[] = $pCid;
                }
            } elseif (!empty($rawPrimaryCat) && ($cid = $resolveCatId($rawPrimaryCat))) {
                $primaryCatId = $cid;
            }

            // Also check parent_category_id / parent_category_name if provided
            $rawParentCat = $catData['parent_category_id'] ?? ($catData['parent_category_name'] ?? ($catData['parent_category'] ?? null));
            if (!empty($rawParentCat) && ($pCid = $resolveCatId($rawParentCat)) && $pCid !== $primaryCatId) {
                $secondaryCatIds[] = $pCid;
            }

            // category_ids
            $cIds = $catData['category_ids'] ?? [];
            if (!empty($cIds)) {
                if (!is_array($cIds)) $cIds = [$cIds];
                foreach ($cIds as $cid) {
                    $resolved = $resolveCatId($cid);
                    if ($resolved) {
                        if ($primaryCatId === null) {
                            $primaryCatId = $resolved;
                        } else {
                            $secondaryCatIds[] = $resolved;
                        }
                    }
                }
            }

            // subcategory_ids / subcategories
            $subs = $catData['subcategory_ids'] ?? ($catData['subcategories'] ?? []);
            if (!empty($subs)) {
                if (!is_array($subs)) $subs = [$subs];
                foreach ($subs as $sub) {
                    $resolved = $resolveCatId($sub);
                    if ($resolved) {
                        if ($primaryCatId === null) {
                            $primaryCatId = $resolved;
                        } else {
                            $subCatIds[] = $resolved;
                        }
                    }
                }
            }

            // Fallback: single category_id or category_name if still not resolved
            if ($primaryCatId === null) {
                $rawCid = $catData['category_id'] ?? null;
                $catName = $catData['category_name'] ?? ($catData['category'] ?? null);
                if ($rawCid && ($resolved = $resolveCatId($rawCid))) {
                    $primaryCatId = $resolved;
                } elseif ($catName && ($resolved = $resolveCatId($catName))) {
                    $primaryCatId = $resolved;
                }
            }

            // If it's a list: ["Web hosting", "Cloud hosting"] or [11, 23] or [{"name": "..."}, ...]
            if (array_is_list($catData)) {
                foreach ($catData as $entry) {
                    if (is_string($entry) || is_numeric($entry)) {
                        $resolved = $resolveCatId($entry);
                        if ($resolved) {
                            if ($primaryCatId === null) $primaryCatId = $resolved;
                            else $secondaryCatIds[] = $resolved;
                        }
                        continue;
                    }
                    if (is_array($entry)) {
                        $cId = $entry['category_id'] ?? ($entry['id'] ?? ($entry['name'] ?? ($entry['category_name'] ?? null)));
                        $resolved = $resolveCatId($cId);
                        if ($resolved) {
                            if ($primaryCatId === null) $primaryCatId = $resolved;
                            else $secondaryCatIds[] = $resolved;
                        }
                        $eSubs = $entry['subcategory_ids'] ?? ($entry['subcategories'] ?? []);
                        if (!is_array($eSubs)) $eSubs = [$eSubs];
                        foreach ($eSubs as $s) {
                            $resolvedS = $resolveCatId($s);
                            if ($resolvedS) {
                                $subCatIds[] = $resolvedS;
                            }
                        }
                    }
                }
            }
        }

        if ($primaryCatId) {
            $business->update(['category_id' => $primaryCatId]);

            // If the primary category is a subcategory (has a parent_id),
            // automatically ensure the parent category is included in the pivot table
            $catRecord = Category::find($primaryCatId);
            if ($catRecord && !empty($catRecord->parent_id)) {
                $secondaryCatIds[] = (int)$catRecord->parent_id;
            }
        }

        // Clean sync without accumulating old categories!
        $allPivotIds = array_values(array_unique(array_filter(array_merge($secondaryCatIds, $subCatIds))));
        if ($primaryCatId) {
            $allPivotIds = array_values(array_diff($allPivotIds, [$primaryCatId]));
        }

        $explicitSecondaryGiven = is_array($catData) && (
            isset($catData['subcategory_ids']) || 
            isset($catData['category_ids']) || 
            isset($catData['subcategories']) || 
            array_is_list($catData)
        );

        if ($explicitSecondaryGiven) {
            $business->subCategories()->sync($allPivotIds);
        } elseif (!empty($allPivotIds)) {
            $business->subCategories()->syncWithoutDetaching($allPivotIds);
        }

        return ($primaryCatId !== null || !empty($allPivotIds));
    }

    public static function applyProsConsToBusiness(Business $business, array $data): int
    {
        $businessId = $business->id;

        // Gather all category IDs the business belongs to (including parent categories)
        $parentCatIds = [];
        if ($business->category && !empty($business->category->parent_id)) {
            $parentCatIds[] = (int)$business->category->parent_id;
        }
        if ($business->subCategories) {
            foreach ($business->subCategories as $sc) {
                if (!empty($sc->parent_id)) {
                    $parentCatIds[] = (int)$sc->parent_id;
                }
            }
        }
        $allCategoryIds = array_values(array_unique(array_filter(array_merge(
            [$business->category_id],
            $parentCatIds,
            $business->subCategories ? $business->subCategories->pluck('id')->toArray() : []
        ))));

        $rawItems = [];
        if (isset($data['pros_cons']) && is_array($data['pros_cons'])) {
            $rawItems = $data['pros_cons'];
        } elseif (isset($data[0]) && is_array($data[0])) {
            $rawItems = $data;
        }

        $rawPros = [];
        $rawCons = [];

        if (!empty($rawItems)) {
            foreach ($rawItems as $item) {
                if (!is_array($item)) continue;
                $t = strtolower($item['type'] ?? 'pro');
                if ($t === 'con') {
                    $rawCons[] = $item;
                } else {
                    $rawPros[] = $item;
                }
            }
        } else {
            $rawPros = $data['pro_ids'] ?? ($data['pros'] ?? []);
            $rawCons = $data['con_ids'] ?? ($data['cons'] ?? []);
        }

        $normalizeList = function($items, $defaultType) use ($allCategoryIds) {
            if (!is_array($items)) {
                $items = array_filter(array_map('trim', explode("\n", (string)$items)));
            }

            $results = [];
            foreach ($items as $item) {
                $id = null;
                $text = null;
                $description = null;
                $weight = 5;
                $aliases = [];

                if (is_array($item)) {
                    $id = $item['id'] ?? ($item['category_pro_con_id'] ?? null);
                    $text = $item['text'] ?? ($item['name'] ?? null);
                    $description = $item['description'] ?? ($item['desc'] ?? null);
                    if (isset($item['weight']) && is_numeric($item['weight'])) {
                        $weight = max(1, min(10, (int)$item['weight']));
                    }
                    if (isset($item['aliases']) && is_array($item['aliases'])) {
                        $aliases = $item['aliases'];
                    }
                } elseif (is_numeric($item)) {
                    $id = (int)$item;
                } elseif (is_string($item)) {
                    $text = trim($item);
                }

                $found = null;
                if ($id) {
                    $query = \App\Models\CategoryProCon::where('id', (int)$id)->where('type', $defaultType)->where('status', 1);
                    if (!empty($allCategoryIds)) {
                        $found = (clone $query)->whereIn('category_id', $allCategoryIds)->first();
                    }
                    if (!$found) {
                        $found = $query->first();
                    }
                }

                if (!$found && !empty($text)) {
                    $cleanText = trim($text);
                    $query = \App\Models\CategoryProCon::where('type', $defaultType)->where('status', 1);
                    if (!empty($allCategoryIds)) {
                        $found = (clone $query)->whereIn('category_id', $allCategoryIds)
                            ->where(function($q) use ($cleanText, $aliases) {
                                $q->whereRaw('LOWER(text) = ?', [strtolower($cleanText)])
                                  ->orWhereJsonContains('aliases', $cleanText);
                                foreach ($aliases as $al) {
                                    $q->orWhereRaw('LOWER(text) = ?', [strtolower($al)])
                                      ->orWhereJsonContains('aliases', $al);
                                }
                            })->first();
                    }
                    if (!$found) {
                        $found = $query->where(function($q) use ($cleanText, $aliases) {
                            $q->whereRaw('LOWER(text) = ?', [strtolower($cleanText)])
                              ->orWhereJsonContains('aliases', $cleanText);
                            foreach ($aliases as $al) {
                                $q->orWhereRaw('LOWER(text) = ?', [strtolower($al)])
                                  ->orWhereJsonContains('aliases', $al);
                            }
                        })->first();
                    }
                }

                // Strictly only accept and persist pros/cons that exist in the database!
                if ($found) {
                    $finalDesc = !empty($description) ? $description : ($found->description ?: null);
                    $results[] = [
                        'category_pro_con_id' => $found->id,
                        'type'                => $defaultType,
                        'text'                => $found->text,
                        'description'         => $finalDesc,
                        'weight'              => $weight,
                    ];
                }
            }

            // Order by importance: highest weight first (10 to 1)
            usort($results, fn($a, $b) => ($b['weight'] ?? 5) <=> ($a['weight'] ?? 5));
            return $results;
        };

        $matchedPros = $normalizeList($rawPros, 'pro');
        $matchedCons = $normalizeList($rawCons, 'con');

        $incomingCompare = collect(array_merge($matchedPros, $matchedCons))->map(fn($item) => [
            'category_pro_con_id' => (int)$item['category_pro_con_id'],
            'type'                => (string)$item['type'],
            'description'         => $item['description'],
            'weight'              => (int)$item['weight'],
        ])->values()->all();

        $existingCompare = \App\Models\BusinessProCon::where('business_id', $businessId)
            ->orderBy('id')
            ->get(['category_pro_con_id', 'type', 'description', 'weight'])
            ->map(fn($row) => [
                'category_pro_con_id' => (int)$row->category_pro_con_id,
                'type'                => (string)$row->type,
                'description'         => $row->description,
                'weight'              => (int)$row->weight,
            ])->values()->all();

        if ($existingCompare !== $incomingCompare) {
            \App\Models\BusinessProCon::where('business_id', $businessId)->delete();

            foreach ($matchedPros as $pro) {
                \App\Models\BusinessProCon::create([
                    'business_id'         => $businessId,
                    'category_pro_con_id' => $pro['category_pro_con_id'],
                    'type'                => 'pro',
                    'text'                => $pro['text'],
                    'description'         => $pro['description'],
                    'weight'              => $pro['weight'],
                ]);
            }

            foreach ($matchedCons as $con) {
                \App\Models\BusinessProCon::create([
                    'business_id'         => $businessId,
                    'category_pro_con_id' => $con['category_pro_con_id'],
                    'type'                => 'con',
                    'text'                => $con['text'],
                    'description'         => $con['description'],
                    'weight'              => $con['weight'],
                ]);
            }

            $business->pro_cons_intro = collect($matchedPros)->pluck('text')->implode("\n");
            $business->pro_cons_summary = collect($matchedCons)->pluck('text')->implode("\n");
            $business->save();
        }

        return count($matchedPros) + count($matchedCons);
    }

    /**
     * Apply Features to a Business strictly from existing Feature records.
     */
    public static function applyFeaturesToBusiness(Business $business, $featuresInput): int
    {
        if (empty($featuresInput)) return 0;

        if (!is_array($featuresInput)) {
            $featuresInput = array_filter(array_map('trim', explode("\n", (string)$featuresInput)));
        }

        $candidateCatIds = [];
        if ($business->category_id) {
            $candidateCatIds[] = (int)$business->category_id;
            if ($business->category && !empty($business->category->parent_id)) {
                $candidateCatIds[] = (int)$business->category->parent_id;
            }
        }
        if ($business->subCategories) {
            foreach ($business->subCategories as $sc) {
                $candidateCatIds[] = (int)$sc->id;
                if (!empty($sc->parent_id)) {
                    $candidateCatIds[] = (int)$sc->parent_id;
                }
            }
        }
        $candidateCatIds = array_values(array_unique(array_filter($candidateCatIds)));

        $validFeatureIds = [];

        foreach ($featuresInput as $item) {
            $val = is_array($item) ? ($item['feature_id'] ?? ($item['id'] ?? ($item['name'] ?? null))) : $item;
            if (!$val) continue;

            if (is_numeric($val)) {
                $featId = (int)$val;
                $featQuery = Feature::where('id', $featId)->where('status', 'active');
                if (!empty($candidateCatIds) && (clone $featQuery)->whereIn('category_id', $candidateCatIds)->exists()) {
                    $validFeatureIds[] = $featId;
                } elseif ($featQuery->exists()) {
                    $validFeatureIds[] = $featId;
                }
            } elseif (is_string($val) && trim($val) !== '') {
                $cleanName = trim($val);
                $featQuery = Feature::where('status', 'active')
                    ->whereHas('translations', function($t) use ($cleanName) {
                        $t->where('lang_id', 1)->where('name', 'like', $cleanName);
                    });
                if (!empty($candidateCatIds)) {
                    $matched = (clone $featQuery)->whereIn('category_id', $candidateCatIds)->value('id');
                } else {
                    $matched = null;
                }
                if (!$matched) {
                    $matched = $featQuery->value('id');
                }
                if ($matched) {
                    $validFeatureIds[] = $matched;
                }
            }
        }

        $validFeatureIds = array_values(array_unique($validFeatureIds));
        if (!empty($validFeatureIds)) {
            $business->features()->sync($validFeatureIds);
            return count($validFeatureIds);
        }

        return 0;
    }
}
