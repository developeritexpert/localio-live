<?php

namespace App\Services;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Eloquent\Model;

final class PublicEdgeTags
{
    // One tag per entity across all locales. Translation IDs also cover direct row deletes.
    private const TABLES = [
        'businesses' => ['business', null],
        'business_sub_category' => ['business', 'business_id'],
        'business_translations' => ['bt', 'business_id'],
        'categories' => ['category', null],
        'category_translations' => ['ct', 'category_id'],
        'features' => ['feature', null],
        'feature_translations' => ['ft', 'feature_id'],
        'business_faqs' => ['faq', 'business_id'],
        'business_faq_translations' => ['answer', 'business_faq_id'],
    ];

    private const OWNERS = [
        'business_id' => 'business', 'category_id' => 'category',
        'feature_id' => 'feature', 'business_faq_id' => 'faq',
    ];

    public static function forPage(array $data, $listing, $cards, $feature, array $listingIds = []): array
    {
        $tags = [];
        $add = static function ($type, $id) use (&$tags) {
            if ((int) $id > 0) {
                $tags["localio-$type"] = true;
                $tags["localio-$type-".(int) $id] = true;
            }
        };
        $business = static function ($item) use ($add) {
            $add('business', $item->id);
            $add('category', $item->category_id);
            if ($item->relationLoaded('translations')) $add('bt', $item->translations->first()?->id);
        };
        if (isset($data['business'])) $business($data['business']);
        foreach ($data['businesses'] ?? [] as $item) $business($item);
        foreach ($cards ?? [] as $item) $business($item);
        // Include empty destinations and child/alias IDs used by the parent listing query.
        foreach ($listingIds as $id) {
            $add('category', $id);
            if (count($tags) > 200) return [];
        }
        $category = $listing ?? $data['category'] ?? null;
        if ($category) {
            $add('category', $category->id);
            $add('category', $category->parent_id);
            if ($category->relationLoaded('translations')) $add('ct', $category->translations?->id);
            if ($category->relationLoaded('parent') && $category->parent?->relationLoaded('translations')) {
                $add('ct', $category->parent->translations?->id);
            }
        }
        if ($translation = $data['categoryTranslation'] ?? null) {
            $add('category', $translation->category_id);
            $add('ct', $translation->id);
        }
        if (isset($data['parentTrans'])) $add('ct', $data['parentTrans']->id);
        if ($feature) {
            $add('feature', $feature->id);
            foreach ($feature->translations as $label) $add('ft', $label->id ?? null);
        }
        foreach ($data['allFaqs'] ?? [] as $faq) {
            $add('faq', $faq->id);
            $add('answer', $faq->translations->first()?->id);
            if (count($tags) > 200) return [];
        }
        return count($tags) <= 200 ? array_keys($tags) : [];
    }

    public static function forModel(Model $model): array
    {
        [$type, $owner] = self::TABLES[$model->getTable()] ?? [null, null];
        if (!$type) return [];
        $tags = [];
        if ($type === 'business' && ($model->wasChanged('category_id') || $model->wasChanged('status')
            || $model->wasRecentlyCreated || !$model->exists)) {
            foreach ([$model->getRawOriginal('category_id'), $model->category_id] as $categoryId) {
                if ((int) $categoryId > 0) $tags[] = 'localio-category-'.(int) $categoryId;
            }
        }
        foreach ([$model->getOriginal($owner ?? 'id'), $model->getAttribute($owner ?? 'id')] as $id) {
            if ((int) $id > 0) $tags[] = 'localio-'.($owner ? self::OWNERS[$owner] : $type).'-'.(int) $id;
        }
        return $tags;
    }

    // Query-builder operations skip model observers. Read only bound IDs, never issue lookup queries.
    public static function forWrite(QueryExecuted $event, string $table): array
    {
        if (!isset(self::TABLES[$table])) return [];
        [$type, $owner] = self::TABLES[$table];
        $sql = strtolower(str_replace([chr(34), chr(96)], '', $event->sql));
        $tags = [];
        $ids = [];
        if ($owner && preg_match('/^insert(?: ignore)? into \w+ \(([^)]+)\) values /', $sql, $m)) {
            $columns = array_map('trim', explode(',', $m[1]));
            if ($table === 'business_sub_category') {
                $category = array_search('category_id', $columns, true);
                if ($category === false) return ['localio-category', 'localio-business'];
                for ($i = $category; $i < count($event->bindings); $i += count($columns)) {
                    if (count($tags) >= 100) return ['localio-category', 'localio-business'];
                    $tags[] = 'localio-category-'.(int) $event->bindings[$i];
                }
            }
            $index = array_search($owner, $columns, true);
            if ($index === false) return [];
            $type = self::OWNERS[$owner];
            for ($i = $index; $i < count($event->bindings) && count($ids) < 101; $i += count($columns)) {
                $ids[] = $event->bindings[$i];
            }
        } elseif (preg_match('/^(?:delete from|update) /', $sql)) {
            $safetyTags = str_starts_with($sql, 'delete ') || preg_match('/\bstatus\s*=/', explode(' where ', $sql)[0])
                ? ["localio-$type"] : [];
            $set = explode(' where ', $sql)[0];
            if (in_array($table, ['businesses', 'business_sub_category'], true)
                && preg_match('/\bcategory_id\s*=\s*\?/', $set, $assignment, PREG_OFFSET_CAPTURE)) {
                $offset = substr_count(substr($set, 0, $assignment[0][1]), '?');
                $destination = (int) ($event->bindings[$offset] ?? 0);
                if ($destination > 0) $tags[] = "localio-category-$destination";
                $safetyTags = ['localio-business', ...$tags];
            }
            // Translation text and SEO columns vary by model. Ignore timestamp-only touches.
            $translationEdit = str_ends_with($table, '_translations')
                && preg_match('/(?:set |, )(?:\w+\.)?(?!updated_at\b)\w+\s*=/', $set);
            if ($translationEdit) $safetyTags = ["localio-$type"];
            if (!$translationEdit && str_starts_with($sql, 'update ') && !preg_match('/\b(status|slug|comparison_slug|name|target_category_id|parent_id|category_id|feature_id|business_id|lang_id|faqs|question|answer)\s*=/', explode(' where ', $sql)[0])) return [];
            if (!preg_match('/\bwhere (?:\w+\.)?(\w+) (?:= (\?)|in \(([\d?, ]+)\))/', $sql, $m, PREG_OFFSET_CAPTURE)) return $safetyTags;
            $column = $m[1][0];
            if ($table === 'business_sub_category' && $column === 'category_id') $type = 'category';
            elseif ($owner && $column === $owner) $type = self::OWNERS[$owner];
            elseif ($column !== 'id') return $safetyTags;
            $offset = substr_count(substr($sql, 0, $m[0][1]), '?');
            foreach (explode(',', $m[3][0] ?? '?', 101) as $param) {
                $ids[] = trim($param) === '?' ? ($event->bindings[$offset++] ?? null) : trim($param);
            }
        }
        if (count($ids) > 100) return ["localio-$type", ...$tags];
        foreach ($ids as $id) {
            if (ctype_digit((string) $id) && $id > 0) $tags[] = "localio-$type-".(int) $id;
        }
        return $tags;
    }
}
