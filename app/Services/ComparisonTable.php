<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class ComparisonTable
{
    public const BATCH = 240;
    private const SEARCH_LIMIT = 1000;
    private const GROUP_SQL = "case f.group_key
        when 'Plans' then 'Key features'
        when 'Tools' then 'Management tools' when 'Build' then 'Management tools'
        when 'DNS' then 'Hosting & performance' when 'Domains' then 'Hosting & performance'
        when 'Performance' then 'Hosting & performance' when 'Security' then 'Security & backups'
        else coalesce(nullif(f.group_key,''),'Other') end";

    private const ORDER = ['Key features','Hosting & performance','Management tools','Security & backups','Support'];

    public static function fragment(): bool
    {
        return request()->hasAny(['comparison_group', 'comparison_search']);
    }

    public function render($businesses, int $language, $categoryTranslation = null, ?string $comparison_slug = null)
    {
        $ids = $businesses->pluck('id')->all();
        $category = $businesses->first()->category_id ?? $categoryTranslation?->category_id;
        if (self::fragment()) {
            abort_unless(count($ids) >= 1 && count($ids) <= 4, 404);
            $request = request();
            // Bound limiter storage even on the file driver. Only affect deferred requests.
            $key = 'comparison-fragments:'.substr(hash('sha256', (string)$request->ip()), 0, 3);
            if (RateLimiter::tooManyAttempts($key, 60) || RateLimiter::hit($key, 60) > 60) {
                return response('Too many requests', 429, [
                    'Retry-After' => max(1, RateLimiter::availableIn($key)),
                    'Cache-Control' => 'private, no-store',
                ]);
            }
            $params = $request->query->all();
            $type = array_key_exists('comparison_search', $params) ? 'comparison_search' : 'comparison_group';
            abort_unless(count($params) === 2 && isset($params['start']) && array_key_exists($type, $params)
                && substr_count((string)$request->server->get('QUERY_STRING'), '&') === 1, 400);
            $start = $this->offset($params['start']);
            $search = $params['comparison_search'] ?? '';
            if ($request->query->has('comparison_search')) {
                abort_unless($request->ajax() && is_string($search) && mb_strlen($search) <= 80, 400);
                abort_unless($start % 20 === 0 && $start < self::SEARCH_LIMIT, 400);
                return response()->json($this->choices($category, $ids, $language, trim($search), $start))
                    ->header('Cache-Control', 'private, no-store');
            }
            $group = $params['comparison_group'];
            abort_unless(is_string($group) && $group !== '' && strlen($group) <= 255, 400);
            abort_unless($start % self::BATCH <= 10, 400);
            $rows = $this->features($category, $ids, $language, $group, $start);
            abort_if($rows->isEmpty() || $rows->first()->section !== $group, 404);
            $features = $rows->take(self::BATCH);
            $next = $rows->count() > self::BATCH ? self::link($group, $start+self::BATCH) : null;
            $values = $this->values($ids, $features->pluck('id')->all());
            $data = compact('features', 'businesses', 'values', 'next', 'group');
            if ($request->ajax()) {
                return response()->json(['html'=>view('User.product.partials.comparison_rows', $data)->render(), 'next'=>$next])
                    ->header('Cache-Control', 'private, no-store')->header('Vary', 'X-Requested-With');
            }
            return response()->view('User.product.comparison_features', $data)
                ->header('X-Robots-Tag', 'noindex, follow')
                ->header('Cache-Control', 'private, no-store')->header('Vary', 'X-Requested-With');
        }

        $featureTabs = [];
        $values = [];
        $fallbackFeatures = [];
        if ($ids) {
            $rows = $this->features($category, $ids, $language);
            // Allocate one row per tab per round. Short groups leave room for the others.
            $counts = $rows->sortBy('pos')->take(50)->countBy('section');
            foreach ($rows->groupBy('section') as $name => $items) {
                $visible = $items->take($counts->get($name, 0));
                $featureTabs[] = [
                    'name'=>$name, 'slug'=>Str::slug($name).'-'.count($featureTabs),
                    'features'=>$visible, 'total'=>$items->first()->total,
                ];
            }
            $values = $this->values($ids, collect($featureTabs)->pluck('features')->flatten(1)->pluck('id')->all());
            $withoutUsps = $businesses->filter(fn ($b) => $b->usps->isEmpty())->pluck('id');
            if ($withoutUsps->isNotEmpty()) {
                $ranked = DB::table('business_feature as bf')->whereIn('bf.business_id', $withoutUsps)
                    ->selectRaw('bf.business_id, bf.feature_id, row_number() over (partition by bf.business_id order by bf.id) as pos');
                $fallbackFeatures = DB::query()->fromSub($ranked, 'r')
                    ->leftJoin('feature_translations as t', fn ($j) => $j->on('t.feature_id','r.feature_id')->where('t.lang_id',$language))
                    ->where('r.pos','<=',5)->orderBy('r.pos')->get(['r.business_id','t.name'])->groupBy('business_id');
            }
        }

        $alternatives = $this->alternatives($businesses, $ids);
        return view('User.product.product_comparison', compact('businesses','categoryTranslation','comparison_slug','alternatives',
            'featureTabs','values','fallbackFeatures'));
    }

    // One limited branch per compared business, then eager load the combined shortlist once.
    private function alternatives($businesses, array $ids)
    {
        $union = null;
        foreach ($businesses as $business) {
            $cats = $business->subCategories->pluck('id')->push($business->category_id)->filter()->unique();
            $branch = Business::whereNotIn('id', $ids)
                ->when($cats->isNotEmpty(), fn ($q) => $q->where(fn ($q) => $q->whereIn('category_id', $cats)
                    ->orWhereHas('subCategories', fn ($sub) => $sub->whereIn('categories.id', $cats))))
                ->select('businesses.*')->selectRaw('? as compared_id', [$business->id])->limit(4);
            $union = $union ? $union->unionAll($branch) : $branch;
        }
        if (!$union) {
            return collect();
        }
        $shortlist = $union->get();
        if ($shortlist->pluck('compared_id')->unique()->count() < count($ids)) {
            $shortlist = $shortlist->concat(Business::whereNotIn('id',$ids)->select('businesses.*')
                ->selectRaw('0 as compared_id')->limit(4)->get());
        }
        $active = fn ($q) => $q->whereIn('status', ['published','active']);
        $shortlist->load(['translations:business_id,name,slug','products:id'])
            ->loadCount(['reviews as active_reviews_count'=>$active])
            ->loadAvg(['reviews as average_rating'=>$active], 'rating');
        return $shortlist->groupBy('compared_id');
    }

    private function offset($value): int
    {
        abort_unless(is_string($value) && preg_match('/^(0|[1-9][0-9]{0,3})$/D', $value), 400);
        return (int)$value;
    }

    public static function link(string $group, int $start): string
    {
        return '?'.http_build_query(['comparison_group'=>$group, 'start'=>$start]);
    }

    private function features($category, array $ids, int $language, ?string $group = null, int $start = 0)
    {
        $query = DB::table('features as f')->where('f.status','active');
        if ($category && (clone $query)->where('f.category_id',$category)->exists()) {
            $query->where('f.category_id',$category);
        } else {
            $query->whereIn('f.id', DB::table('business_feature')->select('feature_id')->whereIn('business_id',$ids));
        }
        $display = DB::getDriverName() === 'sqlite' ? "'Feature #' || f.id" : "concat('Feature #', f.id)";
        $query->leftJoin('feature_translations as t', fn ($j) => $j->on('t.feature_id','f.id')->where('t.lang_id',$language))
            ->selectRaw("f.id, coalesce(t.name,$display) as name, coalesce(f.key_priority,t.key_priority,0) as priority, ".self::GROUP_SQL.' as section');
        $order = 'priority desc, '.(DB::getDriverName() === 'sqlite' ? 'name collate binary' : 'binary name').', id';
        $base = DB::query()->fromSub($query, 'source');
        if ($group !== null) {
            return $base->where('section',$group)->orderByRaw($order)->offset($start)->limit(self::BATCH+1)->get();
        }
        // Rank in SQL so PHP only receives previews, not the category's entire feature catalog.
        $ranked = $base->selectRaw("source.*, row_number() over (partition by section order by $order) as pos,
            count(*) over (partition by section) as total, min(id) over (partition by section) as first_id");
        $sort = 'case section ';
        foreach (self::ORDER as $i=>$name) {
            $sort .= "when ? then $i ";
        }
        return DB::query()->fromSub($ranked,'ranked')->where('pos','<=',10)
            ->orderByRaw($sort.'else 5 end', self::ORDER)->orderBy('first_id')->orderBy('pos')->get();
    }

    private function values(array $ids, array $features): array
    {
        if (!$features) {
            return [];
        }
        $values = [];
        foreach (DB::table('business_feature')->whereIn('business_id',$ids)->whereIn('feature_id',$features)
            ->distinct()->get(['business_id','feature_id']) as $item) {
            $values[$item->business_id][$item->feature_id] = true;
        }
        $plans = DB::table('business_offer_products as op')
            ->join('business_offer_plans as pl','pl.business_product_id','op.id')
            ->join('business_offer_plan_features as pf','pf.business_plan_id','pl.id')
            ->whereIn('op.business_id',$ids)->whereIn('pf.feature_id',$features)
            ->orderBy('op.sort_order')->orderBy('pl.sort_order')->orderBy('pf.sort_order')
            ->select(['op.business_id','pf.*'])->cursor();
        foreach ($plans as $item) {
            $value = $item->value ?? '';
            $current = $values[$item->business_id][$item->feature_id] ?? true;
            $values[$item->business_id][$item->feature_id] = $current === true && !empty($value) ? $value : $current;
        }
        return $values;
    }

    private function choices($category, array $ids, int $language, string $term, int $start): array
    {
        if (!$category || count($ids) >= 4) {
            return ['items'=>[], 'next'=>null];
        }
        $parent = DB::table('categories')->where('id',$category)->value('parent_id') ?: $category;
        $categories = DB::table('categories')->select('id')->where('id',$parent)->orWhere('parent_id',$parent);
        $query = Business::frontendVisible($language)->whereNotIn('businesses.id',$ids)
            ->where(fn ($q) => $q->whereIn('businesses.category_id',clone $categories)
                ->orWhereHas('subCategories',fn ($sub) => $sub->whereIn('categories.id',clone $categories)))
            ->join('business_translations as bt', fn ($j) => $j->on('bt.business_id','businesses.id')->where('bt.lang_id',$language))
            ->where('bt.status', 1)->where('bt.name','<>','');
        if ($term !== '') {
            $query->whereRaw("lower(bt.name) like ? escape '!'", ['%'.strtr(mb_strtolower($term), ['!'=>'!!','%'=>'!%','_'=>'!_']).'%']);
        }
        $items = $query->select(['businesses.id','businesses.icon_id','bt.name'])
            ->orderBy('bt.name')->orderBy('businesses.id')->offset($start)->limit(21)->toBase()->get();
        return ['items'=>$items->take(20)->map(fn ($b) => [
            'id'=>$b->id, 'name'=>$b->name, 'icon'=>$b->icon_id ? asset($b->icon_id) : null,
        ])->values(), 'next'=>$items->count()>20 && $start+20 < self::SEARCH_LIMIT ? $start+20 : null];
    }
}
