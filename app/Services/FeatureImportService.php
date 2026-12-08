<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Feature;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class FeatureImportService
{
    /**
     * Common noise tokens stripped from JSON filenames when matching category names.
     */
    private const FILENAME_NOISE_TOKENS = [
        'features', 'feature', 'final', 'qa', 'v2', 'v3', 'v12',
        'expanded', 'completeness', 'complete', 'publication', 'ready',
        'release', 'reviewed', 'coverage', 'gap', 'audit', 'production',
    ];

    /**
     * Build normalized translation attribute payload from raw feature fields.
     */
    public function buildTranslationAttributes(
        string $name,
        ?string $featureCap = null,
        ?string $featureTc = null,
        ?string $featureLc = null,
        ?string $featureWithLc = null
    ): array {
        $cap    = trim((string) $featureCap) ?: $name;
        $tc     = trim((string) $featureTc) ?: mb_convert_case($cap, MB_CASE_TITLE, 'UTF-8');
        $lc     = trim((string) $featureLc) ?: mb_strtolower($cap, 'UTF-8');
        $withLc = trim((string) $featureWithLc) ?: ('with ' . $lc);

        return [
            'name'            => $name,
            'feature_cap'     => $cap,
            'feature_tc'      => $tc,
            'features_tc'     => $tc,
            'feature_lc'      => $lc,
            'feature_with_lc' => $withLc,
            'category_cap'    => $cap,
            'category_tc'     => $tc,
            'category_lc'     => $lc,
        ];
    }

    /**
     * Decode a JSON string (with optional BOM and {"features": [...]} / {"data": [...]} wrappers).
     *
     * @throws \InvalidArgumentException
     */
    public function decodeJsonPayload(string $rawJson): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', trim($rawJson));
        if ($clean === '') {
            throw new \InvalidArgumentException('Empty JSON payload.');
        }

        $items = json_decode($clean, true);
        if (!is_array($items)) {
            throw new \InvalidArgumentException('Invalid JSON format provided. Please ensure the syntax is valid JSON.');
        }

        if (isset($items['features']) && is_array($items['features'])) {
            $items = $items['features'];
        } elseif (isset($items['data']) && is_array($items['data'])) {
            $items = $items['data'];
        }

        return $items;
    }

    /**
     * Import or update features strictly scoped to a single top-level category.
     * Existing features in other categories with the same name are never moved or overwritten.
     */
    public function importForCategory(int $categoryId, array $items, int $langId = 1): array
    {
        $category = Category::findOrFail($categoryId);
        if (!empty($category->parent_id) && (int) $category->parent_id !== 0) {
            throw new \InvalidArgumentException('Features can only be assigned to top-level categories, not subcategories.');
        }

        $newlyCreatedFeatureIds = [];
        DB::beginTransaction();
        try {
            // Pre-load existing translations scoped strictly to this category so shared names
            // in other categories are never stolen, and large imports avoid N+1 SELECT queries.
            $existingRows = DB::table('feature_translations as ft')
                ->join('features as f', 'f.id', '=', 'ft.feature_id')
                ->where('f.category_id', $categoryId)
                ->where('ft.lang_id', $langId)
                ->select('ft.id as trans_id', 'ft.feature_id', 'ft.name', 'ft.feature_cap', 'ft.category_cap', 'ft.features_tc', 'ft.feature_tc')
                ->get();

            $baseEnglishFeatureIds = [];
            if ($langId !== 1) {
                $baseEnglishFeatureIds = DB::table('feature_translations as ft')
                    ->join('features as f', 'f.id', '=', 'ft.feature_id')
                    ->where('f.category_id', $categoryId)
                    ->where('ft.lang_id', 1)
                    ->pluck('ft.feature_id')
                    ->flip()
                    ->all();
            }

            $lookupByKey = [];
            foreach ($existingRows as $row) {
                $this->indexLookupRow($lookupByKey, (int) $row->feature_id, (int) $row->trans_id, $row);
            }

            $processed = 0;
            $created   = 0;
            $updated   = 0;
            $now       = now();

            foreach ($items as $rawItem) {
                if (!is_array($rawItem)) {
                    continue;
                }

                $item = [];
                foreach ($rawItem as $k => $v) {
                    $cleanKey = strtolower(trim((string) $k, " \t\n\r\0\x0B[]'\""));
                    $item[$cleanKey] = is_string($v) ? trim($v) : $v;
                }

                $featureCap    = $item['feature_cap'] ?? ($item['category_cap'] ?? ($item['name'] ?? ($item['feature_name'] ?? '')));
                $featureTc     = $item['features_tc'] ?? ($item['feature_tc'] ?? ($item['category_tc'] ?? ''));
                $featureLc     = $item['feature_lc'] ?? ($item['category_lc'] ?? '');
                $featureWithLc = $item['feature_with_lc'] ?? '';
                $groupKey      = !empty($item['group_key']) ? trim((string) $item['group_key']) : (!empty($item['category']) ? trim((string) $item['category']) : null);
                $hasPriority   = array_key_exists('key_priority', $item) || array_key_exists('priority', $item);
                $keyPriority   = $hasPriority ? max(0, min(10, (int) ($item['key_priority'] ?? $item['priority']))) : 0;

                if (empty($featureCap) && !empty($featureTc)) {
                    $featureCap = $featureTc;
                }
                if (empty($featureCap) && !empty($featureLc)) {
                    $featureCap = ucfirst($featureLc);
                }
                if (empty($featureCap)) {
                    continue;
                }

                $name        = !empty($item['name']) ? $item['name'] : $featureCap;
                $description = $item['description'] ?? null;
                $attrs       = $this->buildTranslationAttributes($name, $featureCap, $featureTc, $featureLc, $featureWithLc);

                $matched = $this->findInLookup($lookupByKey, $attrs['name'], $attrs['feature_cap'], $attrs['features_tc']);

                if ($matched) {
                    $featUpdate = ['category_id' => $categoryId, 'updated_at' => $now];
                    if ($groupKey !== null) {
                        $featUpdate['group_key'] = $groupKey;
                    }
                    if ($hasPriority) {
                        $featUpdate['key_priority'] = $keyPriority;
                    }
                    DB::table('features')->where('id', $matched['feature_id'])->update($featUpdate);

                    $transUpdate = array_merge($attrs, ['updated_at' => $now]);
                    if ($groupKey !== null) {
                        $transUpdate['group_key'] = $groupKey;
                    }
                    if ($hasPriority) {
                        $transUpdate['key_priority'] = $keyPriority;
                    }
                    if (!empty($description)) {
                        $transUpdate['description'] = $description;
                    }

                    DB::table('feature_translations')->where('id', $matched['trans_id'])->update($transUpdate);

                    if ($langId !== 1 && !isset($baseEnglishFeatureIds[$matched['feature_id']])) {
                        $baseInsert = array_merge($transUpdate, [
                            'feature_id'   => $matched['feature_id'],
                            'lang_id'      => 1,
                            'group_key'    => $groupKey,
                            'key_priority' => $keyPriority,
                            'created_at'   => $now,
                        ]);
                        DB::table('feature_translations')->insert($baseInsert);
                        $baseEnglishFeatureIds[$matched['feature_id']] = true;
                    }

                    $this->indexLookupRow($lookupByKey, $matched['feature_id'], $matched['trans_id'], (object) $attrs);
                    $updated++;
                } else {
                    $feature = Feature::create([
                        'category_id'  => $categoryId,
                        'status'       => 'active',
                        'group_key'    => $groupKey,
                        'key_priority' => $keyPriority,
                    ]);
                    $newlyCreatedFeatureIds[] = (int) $feature->id;

                    $insertData = array_merge($attrs, [
                        'feature_id'   => $feature->id,
                        'lang_id'      => $langId,
                        'group_key'    => $groupKey,
                        'key_priority' => $keyPriority,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ]);
                    if (!empty($description)) {
                        $insertData['description'] = $description;
                    }

                    $transId = (int) DB::table('feature_translations')->insertGetId($insertData);

                    // Ensure canonical lang_id=1 row always exists so exports and fallbacks never see "Feature #id"
                    if ($langId !== 1) {
                        $baseInsert = $insertData;
                        $baseInsert['lang_id'] = 1;
                        DB::table('feature_translations')->insert($baseInsert);
                        $baseEnglishFeatureIds[$feature->id] = true;
                    }

                    $this->indexLookupRow($lookupByKey, (int) $feature->id, $transId, (object) $attrs);
                    $created++;
                }

                $processed++;
            }

            DB::commit();

            return [
                'processed' => $processed,
                'created'   => $created,
                'updated'   => $updated,
            ];
        } catch (\Throwable $e) {
            DB::rollBack();
            // If `features` uses a non-transactional engine (e.g. MyISAM), ensure rolled-back
            // translations do not leave orphaned rows in `features`.
            if (!empty($newlyCreatedFeatureIds)) {
                foreach (array_chunk($newlyCreatedFeatureIds, 500) as $chunk) {
                    DB::table('features')->whereIn('id', $chunk)->delete();
                }
            }
            throw $e;
        }
    }

    /**
     * Count orphaned feature rows that have zero records in feature_translations.
     */
    public function countOrphanedFeatures(?int $categoryId = null): int
    {
        $query = DB::table('features as f')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('feature_translations as ft')
                  ->whereColumn('ft.feature_id', 'f.id');
            });

        if ($categoryId !== null) {
            $query->where('f.category_id', $categoryId);
        }

        return $query->count();
    }

    /**
     * Delete orphaned feature rows (those with zero feature_translations) and their pivot links.
     */
    public function cleanupOrphanedFeatures(?int $categoryId = null): int
    {
        $query = DB::table('features as f')
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                  ->from('feature_translations as ft')
                  ->whereColumn('ft.feature_id', 'f.id');
            });

        if ($categoryId !== null) {
            $query->where('f.category_id', $categoryId);
        }

        $orphanIds = $query->pluck('f.id')->toArray();
        if (empty($orphanIds)) {
            return 0;
        }

        DB::beginTransaction();
        try {
            foreach (array_chunk($orphanIds, 500) as $chunk) {
                DB::table('business_feature')->whereIn('feature_id', $chunk)->delete();
                DB::table('product_features')->whereIn('feature_id', $chunk)->delete();
                DB::table('category_features')->whereIn('feature_id', $chunk)->delete();
                DB::table('feature_business_reviews')->whereIn('feature_id', $chunk)->delete();
                DB::table('category_feature_contents')->whereIn('feature_id', $chunk)->delete();
                DB::table('features')->whereIn('id', $chunk)->delete();
            }
            DB::commit();
            return count($orphanIds);
        } catch (\Throwable $e) {
            DB::rollBack();
            // If `features` uses a non-transactional engine (e.g. MyISAM), ensure rolled-back
            // translations do not leave orphaned rows in `features`.
            if (!empty($newlyCreatedFeatureIds)) {
                foreach (array_chunk($newlyCreatedFeatureIds, 500) as $chunk) {
                    DB::table('features')->whereIn('id', $chunk)->delete();
                }
            }
            throw $e;
        }
    }

    /**
     * Resolve a top-level Category model from a JSON filename (e.g. "Domains-and-DNS-features-final-QA.json").
     */
    public function resolveCategoryFromFilename(string $filename, Collection $topLevelCategories): ?Category
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $fileTokens = $this->normalizeTokens($base);
        if (empty($fileTokens)) {
            return null;
        }

        $fileJoined = implode(' ', $fileTokens);
        $fileSet = array_values(array_unique($fileTokens));

        $bestCategory = null;
        $bestScore = -1;

        foreach ($topLevelCategories as $cat) {
            $catName = $cat->translated_name
                ?? ($cat->translation?->name
                ?? ($cat->categoryTranslations?->firstWhere('lang_id', 1)?->name
                ?? ($cat->categoryTranslations?->first()?->name ?? '')));

            $catTokens = $this->normalizeTokens($catName);
            if (empty($catTokens)) {
                continue;
            }

            if (implode(' ', $catTokens) === $fileJoined) {
                return $cat;
            }

            $catSet = array_values(array_unique($catTokens));
            $intersection = count(array_intersect($fileSet, $catSet));
            $diff = count(array_diff($fileSet, $catSet)) + count(array_diff($catSet, $fileSet));

            if ($intersection === count($catSet) && $diff === 0) {
                return $cat;
            }

            if ($intersection > 0) {
                $score = ($intersection * 100) - $diff;
                if ($score > $bestScore && $intersection === count($catSet)) {
                    $bestScore = $score;
                    $bestCategory = $cat;
                }
            }
        }

        return $bestCategory;
    }

    /**
     * Import all category JSON files from a ZIP archive, matching each filename to a top-level category.
     *
     * @throws \RuntimeException
     */
    public function importFromZip(string $zipPath, int $langId = 1, bool $cleanOrphans = false, bool $dryRun = false): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('PHP ZipArchive extension is not enabled.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Unable to open ZIP archive.');
        }

        $topLevelCategories = Category::where(function ($q) {
            $q->whereNull('parent_id')->orWhere('parent_id', 0);
        })->with(['categoryTranslations'])->get()->map(function ($cat) {
            $cat->translated_name = $cat->categoryTranslations->firstWhere('lang_id', 1)?->name
                ?? $cat->categoryTranslations->first()?->name
                ?? ('Category #' . $cat->id);
            return $cat;
        });

        $summary = [
            'categories_matched' => 0,
            'total_processed'    => 0,
            'created'            => 0,
            'updated'            => 0,
            'orphans_cleaned'    => 0,
            'skipped_files'      => [],
            'details'            => [],
        ];

        try {
            if ($cleanOrphans && !$dryRun) {
                $summary['orphans_cleaned'] = $this->cleanupOrphanedFeatures();
            } elseif ($cleanOrphans && $dryRun) {
                $summary['orphans_cleaned'] = $this->countOrphanedFeatures();
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (
                    !$entryName
                    || str_ends_with($entryName, '/')
                    || str_contains($entryName, '__MACOSX/')
                    || strtolower(pathinfo($entryName, PATHINFO_EXTENSION)) !== 'json'
                ) {
                    continue;
                }

                $category = $this->resolveCategoryFromFilename($entryName, $topLevelCategories);
                if (!$category) {
                    $summary['skipped_files'][] = [
                        'file'   => basename($entryName),
                        'reason' => 'No matching top-level category found',
                    ];
                    continue;
                }

                $rawJson = $zip->getFromIndex($i);
                if ($rawJson === false) {
                    $summary['skipped_files'][] = [
                        'file'   => basename($entryName),
                        'reason' => 'Failed to read entry from ZIP',
                    ];
                    continue;
                }

                $items = $this->decodeJsonPayload($rawJson);
                $summary['categories_matched']++;

                if ($dryRun) {
                    $count = count(array_filter($items, 'is_array'));
                    $summary['total_processed'] += $count;
                    $summary['details'][] = [
                        'file'          => basename($entryName),
                        'category_id'   => $category->id,
                        'category_name' => $category->translated_name,
                        'processed'     => $count,
                        'created'       => 0,
                        'updated'       => 0,
                    ];
                } else {
                    $res = $this->importForCategory((int) $category->id, $items, $langId);
                    $summary['total_processed'] += $res['processed'];
                    $summary['created']         += $res['created'];
                    $summary['updated']         += $res['updated'];
                    $summary['details'][] = [
                        'file'          => basename($entryName),
                        'category_id'   => $category->id,
                        'category_name' => $category->translated_name,
                        'processed'     => $res['processed'],
                        'created'       => $res['created'],
                        'updated'       => $res['updated'],
                    ];
                }
            }
        } finally {
            $zip->close();
        }

        return $summary;
    }

    private function normalizeTokens(string $text): array
    {
        $clean = mb_strtolower($text, 'UTF-8');
        $clean = str_replace('&', ' and ', $clean);
        $clean = preg_replace('/[^a-z0-9]+/', ' ', $clean);
        $parts = array_values(array_filter(explode(' ', trim($clean))));

        $noise = array_flip(self::FILENAME_NOISE_TOKENS);
        $tokens = [];
        foreach ($parts as $p) {
            if ($p === 'and' || isset($noise[$p])) {
                continue;
            }
            $tokens[] = $p;
        }
        return $tokens;
    }

    private function indexLookupRow(array &$map, int $featureId, int $transId, object $row): void
    {
        $entry = ['feature_id' => $featureId, 'trans_id' => $transId];
        foreach (['name', 'feature_cap', 'category_cap', 'features_tc', 'feature_tc'] as $col) {
            $val = $row->$col ?? null;
            if (is_string($val) && trim($val) !== '') {
                $key = mb_strtolower(trim($val), 'UTF-8');
                $map[$col][$key] = $entry;
            }
        }
    }

    private function findInLookup(array $map, string $name, string $featureCap, string $featureTc): ?array
    {
        $candidates = [
            ['name', $name],
            ['feature_cap', $featureCap],
            ['category_cap', $featureCap],
            ['name', $featureCap],
            ['features_tc', $featureTc],
            ['feature_tc', $featureTc],
        ];

        foreach ($candidates as [$col, $val]) {
            $k = mb_strtolower(trim($val), 'UTF-8');
            if ($k !== '' && isset($map[$col][$k])) {
                return $map[$col][$k];
            }
        }

        return null;
    }
}
