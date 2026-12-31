<?php

namespace App\Services;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\File;

final class SitemapChanges
{
    public const SOURCES = [
        'business' => ['businesses', 'business_translations', 'business_country', 'business_faqs',
            'business_faq_translations', 'reviews', 'review_translations', 'business_discussions'],
        'category' => ['categories', 'category_translations', 'business_discussions', 'top_product_contents'],
        'feature' => ['features', 'feature_translations', 'categories', 'category_translations'],
        'guide' => ['expert_guide_articles', 'expert_guide_article_translations',
            'expert_guide_categories', 'expert_guide_category_translations'],
        'page' => ['static_content_keys', 'static_content_translations', 'top_product_contents', 'category_page_contents', 'business_discussions', 'home_contents', 'who_we_ares', 'help_center_contents', 'contact_contents',
            'policy_translataion', 'terms_translations', 'expert_guides', 'how_it_works', 'get_listed'],
    ];

    public function handle(QueryExecuted $event): void
    {
        // Also catches upserts, pivot sync, quiet saves and query-builder imports.
        if (!preg_match('/^\s*(?:insert(?:\s+(?:ignore|or\s+\w+))?\s+into|replace\s+into|update(?:\s+ignore)?|delete(?:\s+[\x60"]?\w+[\x60"]?)?\s+from|truncate(?:\s+table)?)\s+[\x60"]?(\w+)/i', $event->sql, $match)) {
            return;
        }
        $table = strtolower($match[1]);
        // Ignore only simple assignments that cannot affect membership or a URL.
        $fields = [
            'businesses'=>'status active_all_countries',
            'business_translations'=>'name slug status business_id lang_id description short_description',
            'reviews'=>'business_id status',
            'review_translations'=>'reviews_id language_id',
            'business_faq_translations'=>'business_faq_id lang_id question answer',
            'category_translations'=>'category_id lang_id slug name status faqs',
            'feature_translations'=>'feature_id lang_id name',
            'static_content_translations'=>'static_content_key_id lang_id value',
            'static_content_keys'=>'key default_value',
            'top_product_contents'=>'lang_id type meta_key meta_value',
        ];
        $sql = strtolower(str_replace(['"', chr(96)], '', trim($event->sql)));
        $scope = [];
        $columns = [];
        if (isset($fields[$table]) && preg_match('/^update \w+ set (.+?) where (.+)$/D', $sql, $update)
            && preg_match('/^\w+ = \?(, \w+ = \?)*$/D', $update[1])) {
            $columns = explode(', ', str_replace(' = ?', '', $update[1]));
            if (!array_intersect($columns, explode(' ', 'id '.$fields[$table]))) {
                return;
            }
            if ($table === 'reviews' && $update[2] === 'id = ?' && !array_intersect(['business_id','id'], $columns)) {
                $scope = ['review'=>[(int)($event->bindings[count($columns)] ?? 0)]];
            }
            if ($table === 'businesses' && $update[2] === 'id = ?' && !in_array('id', $columns, true)) {
                $scope = ['business'=>[(int)($event->bindings[count($columns)] ?? 0)]];
            }
        }
        // Review imports update text/status only. Any newly inserted row still affects its language.
        if ($table === 'review_translations' && str_contains($sql, ' on duplicate key update ')) {
            [$insertSql, $assignments] = explode(' on duplicate key update ', $sql, 2);
            if (preg_match('/^(?:(?:translated_title|translated_text|translated_at|status|updated_at) = values\(\w+\)(?:, |$))+$/D', $assignments)) {
                $sql = $insertSql;
            }
        }
        // For ambiguous writes, retain the conservative full-family marker.
        if (isset($fields[$table]) && preg_match('/^insert(?: or ignore| ignore)? into \w+ \(([\w, ]+)\) values ([?, ()]+)$/D', $sql, $insert)) {
            $keys = explode(', ', $insert[1]);
            $key = $table === 'reviews' ? 'business_id' : ($table === 'review_translations' ? 'language_id' : 'lang_id');
            $pos = array_search($key, $keys, true);
            if ($pos !== false && count($keys) * substr_count($insert[2], '(') === count($event->bindings)) {
                $ids = [];
                for ($i=$pos; $i<count($event->bindings) && count($ids)<=64; $i+=count($keys)) {
                    $ids[(int)$event->bindings[$i]] = true;
                }
                $scope = [$table === 'reviews' ? 'business' : 'lang'=>array_keys($ids)];
            }
        }
        // View/vote counters cannot change any canonical URL or robots directive.
        if (preg_match('/^update\s/i', $event->sql) && in_array($table, ['business_discussions', 'business_faqs'], true)
            && !preg_match('/\b(?:status|business_id|category_id|is_top_rated|id)\b/i', explode(' where ', strtolower($event->sql), 2)[0])) {
            return;
        }
        foreach (self::SOURCES as $group => $tables) {
            if (!in_array($table, $tables, true) && !in_array($table, ['countries', 'languages', 'country_languages'], true)
                && !($group === 'business' && $table === 'category_translations')) {
                continue;
            }
            // Category slug collisions also affect fallback resolution in other locales.
            $target = $scope;
            if ($table === 'category_translations') {
                if ($columns && !array_intersect(['slug','id','category_id','lang_id'], $columns)
                    && ($group === 'business' || ($group === 'feature' && !array_intersect(['name','status'], $columns)))) {
                    continue;
                }
                if ($group !== 'category') {
                    $target = [];
                }
            }
            // A persistent marker covers all writes until the worker atomically claims it.
            $event->connection->afterCommit(static function () use ($group, $target) {
                try {
                    self::mark($group, $target);
                } catch (\Throwable $error) {
                    report($error);
                }
            });
        }
    }

    public static function mark(string $group, array $scope = []): void
    {
        self::locked(function () use ($group, $scope) {
            $path = config('sitemaps.root')."/$group.pending";
            clearstatcache(true, $path);
            $exists = is_file($path);
            $since = $exists ? filemtime($path) : time();
            $previous = $exists ? json_decode(file_get_contents($path), true) : null;
            if ($exists && !$previous) {
                return; // A full family scan already covers this mutation.
            }
            $key = array_key_first($scope);
            $ids = $key ? array_unique(array_merge($previous[$key] ?? [], $scope[$key])) : [];
            if (!$ids || min($ids) < 1 || count($ids)>64 || ($previous && !isset($previous[$key]))) {
                $next = [];
            } else {
                $next = [$key=>array_values($ids)];
            }
            if ($previous !== $next) {
                file_put_contents($path, json_encode($next, JSON_THROW_ON_ERROR));
                touch($path, $since);
            }
        });
    }

    // Serialize only marker merging and claiming, never SQL or XML work.
    public static function locked(callable $callback): void
    {
        $root = config('sitemaps.root');
        File::ensureDirectoryExists($root, 0755);
        $lock = fopen("$root/markers.lock", 'c');
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Cannot lock sitemap markers');
            }
            $callback();
        } finally {
            fclose($lock);
        }
    }
}
