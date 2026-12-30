<?php

namespace App\Services;

use App\Models\EntitySectionTranslation as Section;
use App\Models\TranslationBatch as Batch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CategorySectionBatch
{
    public const TYPE = 'category_translation';

    public static function categories()
    {
        return DB::table('categories')->join('category_translations as en', function ($join) {
            $join->on('en.category_id', '=', 'categories.id')->where('en.lang_id', 1);
        })->where('categories.status', 1)
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('category_translations as earlier')
                    ->whereColumn('earlier.category_id', 'categories.id')->where('earlier.lang_id', 1)
                    ->whereColumn('earlier.id', '<', 'en.id');
            });
    }

    private static function check(bool $ok, string $message): void
    {
        if (!$ok) throw ValidationException::withMessages(['sections' => $message]);
    }

    private static function key($row): string
    {
        return $row->entity_id.':'.$row->field_key;
    }

    private static function sources()
    {
        return Section::where('entity_type', 'category')->where('lang_id', 1)
            ->whereIn('entity_id', self::categories()->select('categories.id'));
    }

    // Serialize overlapping selections on the English rows. The database also enforces
    // unique (entity_type, entity_id, field_key, lang_id) for simultaneous manual edits.
    public static function create(array $ids, array $languages): int
    {
        self::check(count($ids) * count($languages) <= 3000, 'Choose fewer sections or languages.');
        return DB::transaction(function () use ($ids, $languages) {
            $sources = self::sources()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            self::check($sources->count() === count($ids), 'A selected English section is unavailable. Refresh the page.');
            $taken = Section::where('entity_type', 'category')->whereIn('lang_id', $languages)
                ->where(function ($q) use ($sources) {
                    foreach ($sources as $source) {
                        $q->orWhere(['entity_id' => $source->entity_id, 'field_key' => $source->field_key]);
                    }
                })->lockForUpdate()->get(['id','entity_id','field_key','lang_id','status','batch_id',
                    'translated_headline','translated_subtext'])
                ->keyBy(fn ($row) => self::key($row).':'.$row->lang_id);
            $pending = [];
            $count = 0;
            foreach ($languages as $lang) {
                foreach ($sources as $source) {
                    $row = $taken->get(self::key($source).':'.$lang);
                    if ($row && ($row->batch_id || !in_array($row->status, ['missing','outdated'], true)
                        || filled($row->translated_headline) || filled($row->translated_subtext))) continue;
                    if (blank($source->source_headline) && blank($source->source_subtext)) continue;
                    $pending[] = ['existing' => (bool) $row, 'entity_type' => 'category', 'entity_id' => $source->entity_id,
                        'field_key' => $source->field_key, 'section_group' => $source->section_group,
                        'lang_id' => $lang, 'source_hash' => $source->source_hash,
                        'source_headline' => $source->source_headline, 'source_subtext' => $source->source_subtext,
                        'status' => Section::STATUS_BATCHED];
                    $count++;
                    if (count($pending) === 25) {
                        self::reserve($pending);
                        $pending = [];
                    }
                }
            }
            if ($pending) self::reserve($pending);
            return $count;
        }, 3);
    }

    private static function reserve(array $rows): void
    {
        $batch = Batch::create(['type' => self::TYPE, 'model' => 'manual', 'status' => Batch::STATUS_WAITING,
            'request_count' => count($rows)]);
        $new = $locked = [];
        foreach ($rows as $row) {
            $exists = $row['existing'];
            unset($row['existing']);
            $row['batch_id'] = $batch->id;
            $row['created_at'] = $row['updated_at'] = now();
            if ($exists) $locked[] = $row;
            else $new[] = $row;
        }
        // A concurrent editor may have filled a gap since the read. Abort on any unique conflict.
        if ($new) Section::insert($new);
        if ($locked) Section::upsert($locked, ['entity_type','entity_id','field_key','lang_id'],
            ['batch_id','status','section_group','source_headline','source_subtext','source_hash']);
    }

    public static function payload(Batch $batch, array $codes): array
    {
        $rows = $batch->entityTranslations()->where('entity_type', 'category')->where('lang_id', '>', 1)->get();
        self::check($rows->count() === $batch->request_count, 'Batch contents changed. Recreate this batch.');
        $items = [];
        foreach ($rows as $row) {
            self::check(isset($codes[$row->lang_id]), 'A target language is no longer active.');
            $items[] = ['custom_id' => 'section_'.$row->id, 'target_locale' => $codes[$row->lang_id],
                'field_key' => $row->field_key, 'english_headline' => $row->source_headline,
                'english_subtext' => $row->source_subtext, 'translated_headline' => $row->translated_headline ?? '',
                'translated_subtext' => $row->translated_subtext ?? ''];
        }
        return ['batch_id' => $batch->id, 'type' => self::TYPE,
            'instructions' => 'Return this JSON with each nonempty English field translated into its target_locale. Keep IDs and locales unchanged. Use plain text.',
            'translations' => $items];
    }

    public static function complete(int $id, array $items, array $codes): int
    {
        return DB::transaction(function () use ($id, $items, $codes) {
            $batch = Batch::where('type', self::TYPE)->lockForUpdate()->find($id);
            self::check($batch && $batch->status === Batch::STATUS_WAITING, 'Batch is already complete or unavailable.');
            $rows = $batch->entityTranslations()->where('entity_type', 'category')->where('lang_id', '>', 1)
                ->lockForUpdate()->get()->keyBy(fn ($r) => 'section_'.$r->id);
            self::check(count($items) === $batch->request_count && count($items) === $rows->count(), 'Return every item exactly once.');
            $sources = self::sources()->whereIn('entity_id', $rows->pluck('entity_id'))
                ->whereIn('field_key', $rows->pluck('field_key'))->lockForUpdate()->get()->keyBy(self::key(...));
            $changed = [];
            foreach ($items as $item) {
                self::check(is_array($item), 'Each translation must be a JSON object.');
                $key = $item['custom_id'] ?? null;
                $row = is_string($key) ? $rows->pull($key) : null;
                self::check($row && $row->status === Section::STATUS_BATCHED && blank($row->translated_headline)
                    && blank($row->translated_subtext) && isset($codes[$row->lang_id])
                    && $codes[$row->lang_id] === ($item['target_locale'] ?? null), 'Unknown, duplicate, edited or mismatched translation.');
                $source = $sources->get(self::key($row));
                self::check($source && $source->source_hash === $row->source_hash
                    && $source->source_headline === $row->source_headline && $source->source_subtext === $row->source_subtext,
                    'The English section changed. Delete this job and select the current section again.');
                foreach (['headline','subtext'] as $field) {
                    $text = $item['translated_'.$field] ?? '';
                    self::check(is_string($text) && strlen($text) <= 32000 && strip_tags($text) === $text
                        && filled($text) === filled($source->{'source_'.$field}), "Check the translated $field for $key. Use plain text.");
                    $row->{'translated_'.$field} = trim($text);
                }
                $row->updated_at = now();
                $row->status = Section::STATUS_COMPLETED;
                $changed[] = $row->getAttributes();
            }
            Section::upsert($changed, ['entity_type','entity_id','field_key','lang_id'],
                ['translated_headline','translated_subtext','status','updated_at']);
            event('translation.category-sections.completed', [array_unique(array_column($changed, 'entity_id'))]);
            $batch->update(['status' => Batch::STATUS_COMPLETED, 'successful_count' => count($items), 'completed_at' => now()]);
            return count($items);
        }, 3);
    }

    public static function remove(int $id): void
    {
        DB::transaction(function () use ($id) {
            $batch = Batch::where('type', self::TYPE)->lockForUpdate()->findOrFail($id);
            $batch->entityTranslations()->where('entity_type', 'category')->where('lang_id', '>', 1)
                ->where('status', 'batched')->update(['status' => 'missing']);
            $batch->entityTranslations()->where('entity_type', 'category')->update(['batch_id' => null]);
            $batch->delete();
        });
    }
}
