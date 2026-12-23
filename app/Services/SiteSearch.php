<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SiteSearch
{
    private string $pattern;

    public function __construct(
        private string $term,
        private int $language,
        private ?int $country,
        private array $categories = [],
        private int $rating = 0,
        private string $sort = 'relevance'
    ) {
        // Treat SQL wildcards in the search box as literal characters.
        $this->pattern = strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']);
    }

    public static function term(mixed $input): string
    {
        return is_string($input) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $input) ?? ''), 0, 100) : '';
    }

    private function visible(): Builder
    {
        return Business::frontendVisible($this->language)
            ->whereHas('languages', fn ($q) => $q->where('language_id', $this->language))
            ->where(function ($q) {
                $q->where('active_all_countries', 1);
                if ($this->country) {
                    $q->orWhereHas('countries', fn ($c) => $c->where('country_id', $this->country));
                }
            })->toBase()
            ->join('business_translations as bt', 'bt.business_id', '=', 'businesses.id')
            ->where('bt.lang_id', $this->language)->where('bt.status', 1)
            ->where('bt.slug', '<>', '')->where('bt.name', '<>', '');
    }

    private function categories(): Builder
    {
        return DB::table('categories as c')
            ->join('category_translations as ct', 'ct.category_id', '=', 'c.id')
            ->where('c.status', 1)->where('ct.status', 1)->where('ct.lang_id', $this->language)
            ->where('ct.slug', '<>', '')->where('ct.name', '<>', '');
    }

    private function match(Builder $query, string $column): Builder
    {
        return $query->whereRaw("$column LIKE ? ESCAPE '!'", ['%'.$this->pattern.'%']);
    }

    private function rank(Builder $query, string $column, string $id): Builder
    {
        $query->orderByRaw("CASE WHEN $column = ? THEN 0 ELSE 1 END", [$this->term]);
        // On All, review metrics only apply to the business cards.
        if ($this->sort === 'relevance' || ($id !== 'businesses.id' && in_array($this->sort, ['rating', 'reviews'], true))) {
            $query->orderByRaw("CASE WHEN $column LIKE ? ESCAPE '!' THEN 0 ELSE 1 END", [$this->pattern.'%']);
        } elseif ($this->sort === 'rating') {
            $query->orderByDesc('score');
        } elseif ($this->sort === 'reviews') {
            $query->orderByDesc('review_count');
        }
        return $query->orderBy($column, $this->sort === 'desc' ? 'desc' : 'asc')->orderBy($id);
    }

    private function matches(): Builder
    {
        return $this->match($this->visible(), 'bt.name');
    }

    public function preview(): array
    {
        return $this->rank($this->matches(), 'bt.name', 'businesses.id')
            ->limit(10)->get(['bt.name', 'bt.slug'])->map(fn ($row) => (array) $row)->all();
    }

    public function facets()
    {
        // Limit to categories represented by matching businesses, independent of the current page.
        $ids = $this->matches()->select('businesses.category_id')->distinct();
        return $this->categories()->where(function ($q) use ($ids) {
            $q->whereIn('c.id', $ids)->orWhereIn('c.id', $this->categories);
        })->orderBy('ct.name')->get(['c.id', 'ct.name']);
    }

    public function businesses(bool $comparisons = false): Builder
    {
        if ($comparisons && !$this->rating && !in_array($this->sort, ['reviews', 'rating'], true)) {
            $matches = $this->matches()->select('businesses.id', 'bt.name', 'bt.slug')
                ->when($this->categories, fn ($q) => $q->whereIn('businesses.category_id', $this->categories));
            return $this->rank($matches, 'bt.name', 'businesses.id');
        }

        $reviews = DB::table('reviews')->whereColumn('business_id', 'businesses.id')
            ->whereIn('status', ['active', 'published']);
        $query = $this->matches()
            ->leftJoinSub($this->categories()->select('c.id', 'ct.name'), 'cat', 'cat.id', '=', 'businesses.category_id')
            ->when($this->categories, fn ($q) => $q->whereIn('cat.id', $this->categories))
            ->select('businesses.id', 'bt.name', 'bt.slug', 'businesses.icon_id', 'cat.id as category_id', 'cat.name as category')
            ->selectRaw('LEFT(bt.short_description, 450) AS summary, bt.name = ? AS exact_match', [$this->term])
            ->selectSub((clone $reviews)->selectRaw('COUNT(*)'), 'review_count')
            ->selectSub($reviews->selectRaw('ROUND(IF(COUNT(*) >= 10, AVG(rating), NULLIF(businesses.admin_rating, 0)), 1)'), 'score')
            ->when($this->rating, fn ($q) => $q->having('score', '>=', $this->rating));
        return $this->rank($query, 'bt.name', 'businesses.id');
    }

    public function categoryResults(?array $relatedIds = null): Builder
    {
        // The overview already knows the primary categories of its business cards.
        $query = $this->categories()->where(function ($q) use ($relatedIds) {
            $this->match($q, 'ct.name');
            $q->orWhereIn('c.id', $relatedIds ?? $this->matches()->select('businesses.category_id'));
        })->select('c.id', 'ct.name', 'ct.slug')->selectRaw('LEFT(ct.description, 300) AS summary');
        return $this->rank($query, 'ct.name', 'c.id');
    }

    public function features(): Builder
    {
        // MySQL otherwise walks every category and fetches each translation individually.
        $query = DB::table('feature_translations as ft')
            ->join('features as f', 'f.id', '=', 'ft.feature_id')
            ->joinSub($this->categories()->select('c.id', 'ct.slug', 'ct.name'), 'cat', 'cat.id', '=', 'f.category_id')
            ->where('f.status', 'active')->where('ft.lang_id', $this->language)
            ->selectRaw((DB::getDriverName() === 'mysql' ? 'STRAIGHT_JOIN ' : '').'f.id, ft.name, cat.slug, cat.name AS category');
        return $this->rank($this->match($query, 'ft.name'), 'ft.name', 'f.id');
    }

    public function discussions(): Builder
    {
        $query = DB::table('business_discussions as d')
            ->leftJoinSub($this->visible()->select('businesses.id', 'bt.slug', 'bt.name'), 'b', 'b.id', '=', 'd.business_id')
            ->leftJoinSub($this->categories()->select('c.id', 'ct.slug', 'ct.name'), 'cat', 'cat.id', '=', 'd.category_id')
            ->where('d.status', 'active')->where('d.is_top_rated', false)
            ->where(fn ($q) => $q->whereNotNull('b.id')
                ->orWhere(fn ($c) => $c->whereNull('d.business_id')->whereNotNull('cat.id')))
            ->where(fn ($q) => $this->match($q, 'd.title')
                ->orWhere(fn ($b) => $this->match($b, 'b.name'))
                ->orWhere(fn ($c) => $c->whereNull('d.business_id')->whereRaw("cat.name LIKE ? ESCAPE '!'", ['%'.$this->pattern.'%'])))
            ->select('d.id', 'd.title as name')->selectRaw('COALESCE(b.slug, cat.slug) AS slug');
        return $this->rank($query, 'd.title', 'd.id');
    }
}
