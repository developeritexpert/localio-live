<?php

namespace App\Services;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\Http;

final class PublicEdgePurge
{
    // One bounded set per connection and savepoint, including query-builder imports.
    private array $pending = [];

    public function observe(QueryExecuted $event): void
    {
        if (!preg_match('~^\s*(?:insert(?:\s+ignore)?\s+into|replace\s+into|update|delete\s+from)\s+[\x60"]?([a-z0-9_]+)~i', $event->sql, $m)) {
            return;
        }
        $table = strtolower($m[1]);
        // Authentication updates the remember token on every logout.
        if ($table === 'users' && !preg_match('/\b(name|first_name|last_name|status|avatar|image|profile_picture)\b/i', $event->sql)) return;
        $groups = match (true) {
            in_array($table, ['affiliate_clicks','business_review_invitations','review_reports','review_moderation_logs'], true) => [],
            (bool) preg_match('/^(web_setting|entity_section|terms_|categor|subcategor|language|country|countries|translation|static_|setting|site_|menu|navigation|footer|header|page_|promotion|banner)/', $table) => ['*'],
            str_starts_with($table, 'polic') => ['legal'],
            str_contains($table, 'faq'), str_contains($table, 'discussion') =>
                ['business','category','subcategory','feature','home','alternatives','comparisons','pair','top','categories'],
            (bool) preg_match('/^(filter|pro_cons|business|review|rating|feature|pricing|price|affiliate|product|comparison|alternative|market|home|top_|plan|currency|currencies|service|vendor|users$)/', $table) => ['listings'],
            default => [],
        };
        if (!$groups) return;

        $paths = PublicEdgePages::inventory();
        if (config('public_pages.disclosure') === true) $paths[PublicPageCachePolicy::PILOT] = 'disclosure';
        foreach ($paths as $path => $group) {
            if ($groups === ['*'] || in_array($group, $groups, true)
                || ($groups === ['listings'] && !in_array($group, ['legal','disclosure'], true))) {
                $this->pending[$event->connectionName][$event->connection->transactionLevel()][$path] = true;
            }
        }
    }

    public function boundary(TransactionCommitted|TransactionRolledBack $event): void
    {
        $name = $event->connectionName;
        $level = $event->connection->transactionLevel();
        foreach ($this->pending[$name] ?? [] as $depth => $paths) {
            if ($depth <= $level) continue;
            if ($event instanceof TransactionCommitted) {
                $this->pending[$name][$level] = ($this->pending[$name][$level] ?? []) + $paths;
            }
            unset($this->pending[$name][$depth]);
        }
    }

    public function flush(): void
    {
        $urls = [];
        foreach ($this->pending as $name => $levels) {
            $urls += $levels[0] ?? [];
            unset($this->pending[$name][0]);
        }
        if ($urls) self::send(array_keys($urls));
    }

    public static function send(array $paths): void
    {
        $allowed = PublicEdgePages::inventory();
        if (config('public_pages.disclosure') === true) $allowed[PublicPageCachePolicy::PILOT] = 'disclosure';
        $files = array_map(fn ($path) => 'https://localio.com'.$path, array_keys(array_intersect_key($allowed, array_flip($paths))));
        if (!$files || !PublicPageCachePolicy::hasPurgeCredentials()) return;

        try {
            $result = Http::withToken(config('public_pages.purge_token'))
                ->withoutRedirecting()->connectTimeout(1)->timeout(2)
                ->post('https://api.cloudflare.com/client/v4/zones/'.config('public_pages.zone').'/purge_cache',
                    ['files' => $files]);
            if ($result->successful() && $result->json('success') === true) return;
        } catch (\Throwable) {
            // Never log headers, credentials or the response body.
        }
        logger()->warning('Public URL purge failed. Verify edge expiry.');
    }
}
