<?php

namespace App\Http\Controllers;

use App\Services\SiteSearch;
use Illuminate\Http\Request;

final class SiteSearchController extends Controller
{
    public function __invoke(Request $request, string $locale)
    {
        $tabs = [
            'all' => static_text('all_filter_option') ?: __('All'), 'businesses' => __('Businesses'), 'categories' => static_text('categories_nav_label') ?: __('Categories'),
            'features' => __('Features'), 'discussions' => static_text('tab_discussions') ?: __('Discussions'), 'comparisons' => __('Comparisons'),
        ];
        $input = $request->query();
        $term = SiteSearch::term($input['query'] ?? '');
        $tab = in_array($input['tab'] ?? '', array_keys($tabs), true) ? $input['tab'] : 'all';
        $businessTab = in_array($tab, ['all', 'businesses', 'comparisons'], true);
        $sorts = ['relevance' => __('Most relevant')];
        if ($businessTab) {
            $sorts += ['rating' => static_text('sort_highest_rated') ?: __('Highest rated'), 'reviews' => __('Most reviewed')];
        }
        $sorts += ['asc' => __('Name A-Z'), 'desc' => __('Name Z-A')];
        $sort = in_array($input['sort'] ?? '', array_keys($sorts), true) ? $input['sort'] : 'relevance';
        $rating = in_array($input['rating'] ?? '', ['3', '4'], true) ? (int) $input['rating'] : 0;
        $categories = collect(array_slice((array) ($input['category'] ?? []), 0, 50))
            ->filter(fn ($id) => is_string($id) && preg_match('/^[1-9][0-9]{0,8}$/D', $id))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
        $page = filter_var($input['page'] ?? 1, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 10000],
        ]) ?: 1;
        $params = array_filter(['query' => $term, 'tab' => $tab, 'category' => $categories,
            'rating' => $rating, 'sort' => $sort], fn ($v) => !in_array($v, [0, []], true));
        $base = route('site.search', ['locale' => $locale]);
        $link = fn (array $changes) => $base.'?'.http_build_query(array_replace($params, $changes));
        $groups = [];
        $facets = collect();
        $pager = null;
        if ($term !== '') {
            $language = pageLanguageId($locale) ?? getCurrentLanguageID();
            $search = new SiteSearch($term, $language, getCurrentCountry(), $categories, $rating, $sort);
            if ($businessTab) {
                $facets = $search->facets();
            }
            $types = $tab === 'all' ? ['businesses', 'categories', 'features', 'discussions'] : [$tab];
            if ($tab === 'all' && $page > 1) {
                $types = ['businesses'];
            }
            foreach ($types as $type) {
                $query = match ($type) {
                    'categories' => $search->categoryResults(
                        $tab === 'all' ? ($groups['businesses'] ?? collect())->pluck('category_id')->filter()->all() : null
                    ),
                    'features' => $search->features(),
                    'discussions' => $search->discussions(),
                    default => $search->businesses($type === 'comparisons'),
                };
                if ($tab === 'all' && $type !== 'businesses') {
                    $rows = $query->limit(3)->get();
                } else {
                    $pager = $query->simplePaginate($tab === 'all' ? 3 : 12, ['*'], 'page', $page);
                    $rows = $pager->getCollection();
                }
                if ($rows->isNotEmpty()) {
                    $groups[$type] = $rows;
                }
            }
            if (isset($groups['businesses'])) {
                $items = $groups['businesses'];
                if ($request->user()) {
                    $saved = $request->user()->wishlists()->whereIn('business_id', $items->pluck('id'))->pluck('business_id');
                    $request->attributes->set('searchWishlist', $items->mapWithKeys(fn ($row) => [$row->id => $saved->contains($row->id)]));
                }
                if ($tab === 'all') {
                    // The existing comparisons directory is per business.
                    $groups['comparisons'] = $items;
                }
            }
        }
        $discussionSegment = pageLanguage($locale)?->discussions_slug ?: 'discussions';
        return view('User.search', compact('base', 'locale', 'term', 'tab', 'tabs', 'businessTab', 'sorts',
            'sort', 'categories', 'rating', 'facets', 'groups', 'link', 'pager', 'page', 'discussionSegment'));
    }
}
