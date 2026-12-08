<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Feature;
use App\Models\Category;
use App\Services\FeatureImportService;
use Illuminate\Support\Facades\DB;

class FeatureController extends Controller
{
    public function __construct(private FeatureImportService $featureImportService)
    {
    }
    public function index(Request $request)
    {
        $lang_id = getCurrentLanguageID();
        $selectedCategoryId = $request->query('category_id');
        $search = trim((string)$request->query('search'));
        $perPage = (int)$request->query('per_page', 25);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $featuresQuery = Feature::whereHas('translations', function ($query) use ($lang_id) {
            $query->where('lang_id', $lang_id);
        })->with([
            'category.translations' => function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id);
            },
            'translations' => function ($query) use ($lang_id) {
                $query->where('lang_id', $lang_id);
            }
        ]);

        if (!empty($selectedCategoryId)) {
            $featuresQuery->where('category_id', $selectedCategoryId);
        }

        if (!empty($search)) {
            $featuresQuery->where(function ($q) use ($search, $lang_id) {
                $q->where('id', $search)
                  ->orWhereHas('translations', function ($tq) use ($search, $lang_id) {
                      $tq->where('lang_id', $lang_id)
                         ->where(function ($sub) use ($search) {
                             $sub->where('name', 'like', "%{$search}%")
                                 ->orWhere('feature_cap', 'like', "%{$search}%")
                                 ->orWhere('group_key', 'like', "%{$search}%");
                         });
                  });
            });
        }

        $features = $featuresQuery->orderBy('id', 'desc')->paginate($perPage)->withQueryString();

        // Retrieve top-level categories only with eager loaded translations (single fast query)
        $categories = $this->getTopLevelCategories($lang_id);
        $orphanCount = $this->featureImportService->countOrphanedFeatures(!empty($selectedCategoryId) ? (int) $selectedCategoryId : null);

        return view('Admin.features.index', compact('features', 'categories', 'selectedCategoryId', 'search', 'perPage', 'orphanCount'));
    }

    public function create()
    {
        $lang_id = getCurrentLanguageID();
        // Retrieve top-level categories only
        $categories = $this->getTopLevelCategories($lang_id);

        return view('Admin.features.add', compact('categories'));
    }

    public function store(Request $request)
    {
        $lang_id = getCurrentLanguageID();
        $request->merge([
            'status' => $request->status == 1 ? 'active' : 'inactive',
        ]);

        $name = trim($request->feature_cap ?: ($request->category_cap ?: ($request->name ?: '')));
        $request->merge(['name' => $name]);

        $categoryId = (int) $request->category_ids;

        $request->validate([
            'category_ids' => 'required|exists:categories,id',
            'status'       => 'required|in:active,inactive',
            'name'         => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($categoryId, $lang_id) {
                    if ($this->featureNameExistsInCategory($categoryId, $lang_id, $value)) {
                        $fail('The name has already been taken in this category.');
                    }
                },
            ],
            'feature_cap'     => 'nullable|string',
            'features_tc'     => 'nullable|string',
            'feature_tc'      => 'nullable|string',
            'feature_lc'      => 'nullable|string',
            'feature_with_lc' => 'nullable|string',
        ]);
        $feature = null;
        DB::beginTransaction();

        try {
            // Create feature
            $feature = Feature::create([
                'category_id' => $categoryId,
                'status'      => $request->status,
            ]);

            $attrs = $this->featureImportService->buildTranslationAttributes(
                $name,
                $name,
                $request->features_tc ?? ($request->feature_tc ?? ($request->category_tc ?? null)),
                $request->feature_lc ?? ($request->category_lc ?? null),
                $request->feature_with_lc ?? null
            );

            // Create translations - populate both feature_* and category_* fields
            $feature->translations()->create(array_merge(['lang_id' => $lang_id], $attrs));
            DB::commit();

            return redirect()->route('features')->with('success', 'Feature created successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            if ($feature?->id && !DB::table('feature_translations')->where('feature_id', $feature->id)->exists()) {
                DB::table('features')->where('id', $feature->id)->delete();
            }
            return redirect()->route('features.create')->with('error', 'Error creating feature: ' . $e->getMessage());
        }
    }

    public function jsonUpload(Request $request)
    {
        $lang_id = getCurrentLanguageID();

        $request->validate([
            'category_id' => 'required|exists:categories,id',
            'json_data'   => 'nullable|string',
            'json_file'   => 'nullable|file|max:10240',
        ]);

        $category = Category::findOrFail($request->category_id);
        if (!empty($category->parent_id) && $category->parent_id != 0) {
            return redirect()->back()->with('error', 'Features can only be assigned to top-level categories, not subcategories.');
        }

        $rawJson = null;
        if ($request->hasFile('json_file') && $request->file('json_file')->isValid()) {
            $rawJson = file_get_contents($request->file('json_file')->getRealPath());
        } elseif ($request->filled('json_data')) {
            $rawJson = $request->json_data;
        }

        if (empty($rawJson) || !is_string($rawJson) || trim($rawJson) === '') {
            return redirect()->back()->with('error', 'Please provide JSON data either by pasting it or by uploading a .json file.');
        }

        try {
            $items = $this->featureImportService->decodeJsonPayload($rawJson);
            $stats = $this->featureImportService->importForCategory((int) $request->category_id, $items, $lang_id);

            return redirect()->route('features', ['category_id' => $request->category_id])
                ->with('success', "Successfully processed {$stats['processed']} features ({$stats['created']} created, {$stats['updated']} updated).");
        } catch (\InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error uploading JSON: ' . $e->getMessage());
        }
    }

    public function zipUpload(Request $request)
    {
        $lang_id = getCurrentLanguageID();

        $request->validate([
            'zip_file'      => 'required|file|mimes:zip|max:51200',
            'clean_orphans' => 'nullable|boolean',
        ]);

        @set_time_limit(300);

        try {
            $summary = $this->featureImportService->importFromZip(
                $request->file('zip_file')->getRealPath(),
                $lang_id,
                (bool) $request->boolean('clean_orphans')
            );

            $msg = "Processed {$summary['total_processed']} features across {$summary['categories_matched']} categories ({$summary['created']} created, {$summary['updated']} updated).";
            if ($summary['orphans_cleaned'] > 0) {
                $msg .= " Cleaned {$summary['orphans_cleaned']} orphaned feature(s).";
            }
            if (!empty($summary['skipped_files'])) {
                $skippedList = implode(', ', array_column($summary['skipped_files'], 'file'));
                $msg .= " Skipped unmatched files: {$skippedList}.";
            }

            return redirect()->route('features')->with('success', $msg);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error importing ZIP: ' . $e->getMessage());
        }
    }

    public function cleanupOrphans(Request $request)
    {
        $categoryId = $request->input('category_id') ? (int) $request->input('category_id') : null;

        try {
            $deleted = $this->featureImportService->cleanupOrphanedFeatures($categoryId);
            $routeParams = $categoryId ? ['category_id' => $categoryId] : [];
            $msg = $deleted > 0
                ? "Successfully removed {$deleted} orphaned feature(s) missing translations."
                : 'No orphaned features found.';

            return redirect()->route('features', $routeParams)->with('success', $msg);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error cleaning orphaned features: ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        $lang_id = getCurrentLanguageID();

        $feature = Feature::with([
            'category',
            'translations' => function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id);
            }
        ])->findOrFail($id);

        // Retrieve top-level categories only
        $categories = $this->getTopLevelCategories($lang_id);

        return view('Admin.features.edit', compact('feature', 'categories', 'lang_id'));
    }

    public function update(Request $request, $id)
    {
        $lang_id = getCurrentLanguageID();

        $request->merge([
            'status' => $request->status == 1 ? 'active' : 'inactive',
        ]);

        $name = trim($request->feature_cap ?: ($request->category_cap ?: ($request->name ?: '')));
        $request->merge(['name' => $name]);

        $categoryId = (int) $request->category_ids;

        $request->validate([
            'category_ids' => 'required|exists:categories,id',
            'status'       => 'required|in:active,inactive',
            'name'         => [
                'required',
                'string',
                function ($attribute, $value, $fail) use ($categoryId, $lang_id, $id) {
                    if ($this->featureNameExistsInCategory($categoryId, $lang_id, $value, (int) $id)) {
                        $fail('The name has already been taken in this category.');
                    }
                },
            ],
            'feature_cap'     => 'nullable|string',
            'features_tc'     => 'nullable|string',
            'feature_tc'      => 'nullable|string',
            'feature_lc'      => 'nullable|string',
            'feature_with_lc' => 'nullable|string',
        ]);

        DB::beginTransaction();

        try {
            $feature = Feature::findOrFail($id);

            // Update feature fields
            $feature->update([
                'category_id' => $categoryId,
                'status'      => $request->status,
            ]);

            $attrs = $this->featureImportService->buildTranslationAttributes(
                $name,
                $name,
                $request->features_tc ?? ($request->feature_tc ?? ($request->category_tc ?? null)),
                $request->feature_lc ?? ($request->category_lc ?? null),
                $request->feature_with_lc ?? null
            );

            // Update or create translation for current language
            $feature->translations()->updateOrCreate(
                ['lang_id' => $lang_id],
                $attrs
            );
            DB::commit();
            return redirect()->route('features')->with('success', 'Feature updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Error updating feature: ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        $feature = Feature::find($id);
        if (!$feature) {
            return redirect()->route('features')->with('error', 'Feature not found.');
        }

        DB::beginTransaction();
        try {
            DB::table('business_feature')->where('feature_id', $id)->delete();
            DB::table('product_features')->where('feature_id', $id)->delete();
            DB::table('category_features')->where('feature_id', $id)->delete();
            DB::table('feature_business_reviews')->where('feature_id', $id)->delete();
            DB::table('category_feature_contents')->where('feature_id', $id)->delete();
            $feature->translations()->delete();
            $feature->delete();

            DB::commit();
            return redirect()->route('features')->with('success', 'Feature deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('features')->with('error', 'Error deleting feature: ' . $e->getMessage());
        }
    }

    public function deleteAll(Request $request)
    {
        $categoryId = $request->input('category_id') ?? $request->query('category_id');

        DB::beginTransaction();
        try {
            if (!empty($categoryId)) {
                $featureIds = Feature::where('category_id', $categoryId)->pluck('id')->toArray();
                $count = count($featureIds);

                if ($count === 0) {
                    return redirect()->route('features', ['category_id' => $categoryId])
                        ->with('error', 'No features found to delete in the selected category.');
                }

                // Clean up related records for these features
                DB::table('business_feature')->whereIn('feature_id', $featureIds)->delete();
                DB::table('product_features')->whereIn('feature_id', $featureIds)->delete();
                DB::table('category_features')->whereIn('feature_id', $featureIds)->delete();
                DB::table('feature_business_reviews')->whereIn('feature_id', $featureIds)->delete();
                DB::table('category_feature_contents')->whereIn('feature_id', $featureIds)->delete();
                DB::table('feature_translations')->whereIn('feature_id', $featureIds)->delete();

                Feature::whereIn('id', $featureIds)->delete();

                DB::commit();
                return redirect()->route('features')->with('success', "Successfully deleted all {$count} features for the selected category.");
            } else {
                $count = Feature::count();

                // Global delete: clean up all feature tables including any legacy orphaned records
                DB::table('business_feature')->delete();
                DB::table('product_features')->delete();
                DB::table('category_features')->delete();
                DB::table('feature_business_reviews')->delete();
                DB::table('category_feature_contents')->delete();
                DB::table('feature_translations')->delete();
                Feature::query()->delete();

                DB::commit();
                return redirect()->route('features')->with('success', "Successfully deleted all {$count} features.");
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('features', !empty($categoryId) ? ['category_id' => $categoryId] : [])
                ->with('error', 'Error deleting features: ' . $e->getMessage());
        }
    }

    private function featureNameExistsInCategory(int $categoryId, int $langId, string $name, ?int $ignoreFeatureId = null): bool
    {
        $query = DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->where('f.category_id', $categoryId)
            ->where('ft.lang_id', $langId)
            ->where('ft.name', trim($name));

        if ($ignoreFeatureId !== null) {
            $query->where('f.id', '!=', $ignoreFeatureId);
        }

        return $query->exists();
    }

    /**
     * Retrieve top-level categories with eager loaded translations.
     */
    private function getTopLevelCategories(int $lang_id)
    {
        return Category::where(function ($query) {
            $query->whereNull('parent_id')->orWhere('parent_id', 0);
        })->with([
            'translations' => function ($q) use ($lang_id) {
                $q->where('lang_id', $lang_id);
            },
            'categoryTranslations'
        ])->get()->map(function ($cat) {
            $catName = $cat->translations?->name 
                ?? $cat->categoryTranslations->firstWhere('lang_id', 1)?->name 
                ?? $cat->categoryTranslations->first()?->name 
                ?? ('Category #' . $cat->id);
            $cat->translated_name = $catName;
            return $cat;
        })->sortBy('translated_name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
