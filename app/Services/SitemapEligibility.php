<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SitemapEligibility
{
    public function languages()
    {
        $rows = DB::table('languages as l')->join('countries as c', 'c.id', 'l.country_id')
            ->where('l.status', 1)->where('c.status', 1)->orderBy('l.id')->limit(251)
            ->get(['l.id', 'l.lang_code', 'l.country_id', 'l.faq_slug', 'l.alternatives_slug',
                'l.reviews_slug', 'l.comparisons_slug', 'l.discussions_slug']);
        if ($rows->count() > 250 || $rows->isEmpty() || $rows->unique('lang_code')->count() !== $rows->count()) {
            throw new \RuntimeException('Check active sitemap locales and country associations');
        }
        foreach ($rows as $row) {
            if (!preg_match('/^[a-z]{2,3}-[a-z0-9]{2,3}$/D', $row->lang_code)) {
                throw new \RuntimeException('Invalid language code');
            }
        }
        return $rows->keyBy('lang_code');
    }

    /** Indexed presence probes prevent a worker launch for every untranslated locale. */
    public function available($languages): array
    {
        $query = DB::table('languages as l')->select('l.id')->whereIn('l.id', $languages->pluck('id'));
        foreach (['business'=>'business_translations', 'category'=>'category_translations',
            'feature'=>'feature_translations', 'guide'=>'expert_guide_article_translations'] as $family=>$table) {
            $query->selectSub(DB::table($table)->selectRaw('1')->whereColumn('lang_id', 'l.id')->limit(1), $family);
        }
        return $query->get()->keyBy('id')->all();
    }

    // Seek through source translations, including rejected candidates.
    public function scan(string $family, object $lang, array $cursor, callable $emit): ?array
    {
        $add = static function (string $type, string ...$segments) use ($emit, $lang) {
            $path = $lang->lang_code;
            foreach ($segments as $slug) {
                if (!preg_match('/^[\pL\pM\pN_~.-]+$/uD', $slug) || in_array($slug, ['.', '..'], true)) {
                    return;
                }
                $path .= '/'.rawurlencode($slug);
            }
            if (strlen($path) < 2028) {
                $emit($type, $path);
            }
        };
        if ($family === 'page') {
            $this->pages($lang->id, $add);
            return null;
        }
        $table = $family === 'guide' ? 'expert_guide_article_translations' : $family.'_translations';
        $source = DB::table($table)->where('lang_id', $lang->id);
        $named = in_array($family, ['feature', 'business'], true);
        if ($named) {
            // Existing (lang_id, name, id) secondary index, including the InnoDB PK.
            $source->orderBy('name');
            if ($cursor && $cursor[1] === null) {
                $source->whereRaw('(name is not null or (name is null and id > ?))', [$cursor[0]]);
            } elseif ($cursor) {
                $source->whereRaw('(name > ? or (name = ? and id > ?))', [$cursor[1], $cursor[1], $cursor[0]]);
            }
        } else {
            $source->where('id', '>', $cursor[0] ?? 0);
        }
        $ids = $source->orderBy('id')->limit(250)->get($named ? ['id','name'] : ['id']);
        if ($ids->isEmpty()) {
            return null;
        }
        $query = DB::table("$table as t")->whereIn('t.id', $ids->pluck('id'))->where('t.lang_id', $lang->id);
        $this->{$family}($query, $lang, $add);
        $last = $ids->last();
        return $ids->count() === 250 ? [$last->id, $last->name ?? null] : null;
    }

    private function reserved(string $slug): bool
    {
        static $fixed;
        if ($fixed === null) {
            $fixed = [];
            foreach (app('router')->getRoutes() as $route) {
                if (in_array('GET', $route->methods()) && preg_match('#^\{locale\??\}/([^/{]+)(?:/|$)#', $route->uri(), $m)) {
                    $fixed[$m[1]] = true;
                }
            }
        }
        return isset($fixed[$slug]);
    }

    private function business($query, $lang, $add): void
    {
        $rows = $query->join('businesses as b', 'b.id', 't.business_id')
            ->where('t.status', 1)->where('b.status', 1)->where('t.slug', '<>', '')
            ->whereRaw("(t.description <> '' or t.short_description <> '')")
            ->whereRaw('(b.active_all_countries = 1 or exists (select 1 from business_country bc where bc.business_id=b.id and bc.country_id=?))', [$lang->country_id])
            ->whereRaw('not exists (select 1 from category_translations ct where ct.slug=t.slug)')
            ->whereRaw('not exists (select 1 from business_translations d where d.slug=t.slug and d.lang_id=t.lang_id and d.id<>t.id)')
            ->selectRaw("t.slug,
                exists(select 1 from reviews r where r.business_id=b.id and r.status in ('published','active') limit 1 offset 4) as rated,
                exists(select 1 from reviews r where r.business_id=b.id and r.status in ('published','active')
                    and exists(select 1 from review_translations rt where rt.reviews_id=r.id and rt.language_id=t.lang_id)
                    limit 1 offset 4) as localized,
                exists(select 1 from business_faqs f join business_faq_translations ft on ft.business_faq_id=f.id
                    where f.business_id=b.id and f.status=1 and ft.lang_id=t.lang_id and ft.question<>'' and ft.answer<>'') as faq,
                exists(select 1 from business_discussions d where d.business_id=b.id and d.status='active') as discussion")
            ->get();
        foreach ($rows as $r) {
            if ($this->reserved($r->slug)) {
                continue;
            }
            // ProductController loads only localized reviews. allReview counts all approved reviews.
            if ($r->localized) {
                $add('businesses', $r->slug);
            }
            if ($r->rated) {
                $add('reviews', $r->slug, $lang->reviews_slug ?: 'reviews');
            }
            if ($r->faq) {
                $add('business-faqs', $r->slug, $lang->faq_slug ?: 'faqs');
            }
            if ($r->discussion) {
                $add('business-discussions', $r->slug, $lang->discussions_slug ?: 'discussions');
            }
            $add('pricing', $r->slug, 'pricing');
            $add('alternatives', $r->slug, $lang->alternatives_slug ?: 'alternatives');
            $add('comparisons', $r->slug, $lang->comparisons_slug ?: 'comparisons');
        }
    }

    private function category($query, $lang, $add): void
    {
        $length = DB::getDriverName() === 'sqlite' ? 'json_array_length' : 'json_length';
        $rows = $query->join('categories as c', 'c.id', 't.category_id')
            ->where('c.status', 1)->whereNull('c.target_category_id')->where('t.status', 1)
            ->where('t.name', '<>', '')->where('t.slug', '<>', '')
            ->selectSub($this->topRatedText($lang->id)->selectRaw('1')->limit(1), 'has_top')
            ->selectRaw("t.slug, case when json_valid(t.faqs) then case when json_type(t.faqs) in ('ARRAY','array') then {$length}(t.faqs) else 0 end else 0 end as faq,
                exists(select 1 from business_discussions d where d.category_id=c.id and d.status='active') as discussion")
            ->get();
        foreach ($rows as $r) {
            if ($this->reserved($r->slug)) {
                continue;
            }
            $add('categories', $r->slug);
            // Numeric segments are pagination. Static FAQ/discussion routes take priority.
            if ($r->has_top && !is_numeric($r->slug)
                && !in_array($r->slug, ['faq','faqs','discussion','discussions'], true)) {
                $add('top-rated-categories', 'top-rated', $r->slug);
            }
            if ($r->faq) {
                $add('faqs', $r->slug, $lang->faq_slug ?: 'faqs');
            }
            if ($r->discussion) {
                $add('category-discussions', $r->slug, $lang->discussions_slug ?: 'discussions');
            }
        }
    }

    private function feature($query, $lang, $add): void
    {
        $rows = $query->join('features as f', 'f.id', 't.feature_id')
            ->join('categories as c', 'c.id', 'f.category_id')
            ->join('category_translations as ct', fn ($j) => $j->on('ct.category_id', 'c.id')->on('ct.lang_id', 't.lang_id'))
            ->leftJoin('categories as p', 'p.id', 'c.parent_id')
            ->leftJoin('category_translations as pt', fn ($j) => $j->on('pt.category_id', 'p.id')->on('pt.lang_id', 't.lang_id'))
            ->where('f.status', 'active')->where('c.status', 1)->whereNull('c.target_category_id')
            ->where('ct.status', 1)->where('ct.name', '<>', '')->where('ct.slug', '<>', '')
            ->whereRaw('(c.parent_id is null or (p.status=1 and p.target_category_id is null and p.parent_id is null and pt.status=1 and pt.name<>?))', [''])
            ->limit(251)->get(['t.name','ct.slug','pt.slug as parent','c.parent_id','c.id']);
        if ($rows->count() > 250) {
            throw new \RuntimeException('Ambiguous feature translations');
        }
        $labels = $rows->map(fn ($r) => Str::slug((string)$r->name));
        $children = DB::table('category_translations as t')->join('categories as c', 't.category_id', 'c.id')
            ->whereIn('t.slug', $labels)->pluck('c.parent_id', 't.slug');
        foreach ($rows as $i => $r) {
            $slug = $labels[$i];
            if (ctype_digit($slug) || $this->reserved($r->parent ?: $r->slug)) {
                continue;
            }
            if ($r->parent_id) {
                if ($r->parent && $r->parent !== $r->slug) {
                    $add('features', $r->parent, $r->slug, $slug);
                }
            } elseif ($children->get($slug) != $r->id && !in_array($slug, [
                'faqs','faq','discussions','comparisons','pricing','plans-pricing',
                $lang->faq_slug, $lang->discussions_slug, $lang->comparisons_slug,
            ], true)) {
                $add('features', $r->slug, $slug);
            }
        }
    }

    private function guide($query, $lang, $add): void
    {
        // The generic three-segment feature route can shadow the article route.
        $articles = app('router')->getRoutes()->match(\Illuminate\Http\Request::create(
            "/$lang->lang_code/expert-guides/category/article"
        ))->getName() === 'expert-guide-article';
        $rows = $query->join('expert_guide_articles as a', 'a.id', 't.expert_guide_article_id')
            ->join('expert_guide_categories as c', 'c.id', 'a.category_id')
            ->join('expert_guide_category_translations as ct', fn ($j) => $j->on('ct.expert_guide_category_id', 'c.id')->on('ct.lang_id', 't.lang_id'))
            ->where('a.status', 1)->where('c.status', 1)->where('ct.status', 1)->where('t.status', 1)
            ->limit(251)->get(['t.slug', 'ct.slug as category']);
        if ($rows->count() > 250) {
            throw new \RuntimeException('Ambiguous guide translations');
        }
        foreach ($rows as $r) {
            if ($articles) {
                $add('guides', 'expert-guides', (string)$r->category, (string)$r->slug);
            }
            $add('guide-categories', 'expert-guides', (string)$r->category);
        }
    }

    private function topRatedText($id)
    {
        return DB::table('top_product_contents')->where('lang_id', $id)
            ->where('type', 'text')->where('meta_value', '<>', '');
    }

    private function pages($id, $add): void
    {
        $checks = [];
        foreach (['home_contents'=>'home', 'who_we_ares'=>'about-localio', 'help_center_contents'=>'help-center',
            'contact_contents'=>'contact', 'expert_guides'=>'expert-guides', 'get_listed'=>'vendor-get-listed',
            'how_it_works'=>'vendor-how-it-works', 'category_page_contents'=>'categories'] as $table => $path) {
            $checks[$path] = DB::table($table)->where('lang_id', $id)
                ->when($table === 'who_we_ares', fn ($q) => $q->where('status', 1))
                ->when(in_array($table, ['home_contents', 'category_page_contents'], true),
                    fn ($q) => $q->where('type', 'text')->where('meta_value', '<>', ''));
        }
        $length = DB::getDriverName() === 'sqlite' ? 'json_array_length' : 'json_length';
        $checks['top-rated'] = $this->topRatedText($id);
        // Mirror static_text's English source, but never use its translation fallback.
        $deals = DB::table('static_content_keys as k')
            ->whereIn('k.key', ['exclusive_deals_title', 'exclusive_deals_des']);
        if ((int)$id === 1) {
            $deals->whereRaw("trim(k.default_value) <> ''");
        } else {
            $deals->join('static_content_translations as d', 'd.static_content_key_id', 'k.id')
                ->where('d.lang_id', $id)->whereRaw("trim(d.value) <> ''");
        }
        $checks['faq'] = DB::table('top_product_contents')->where('lang_id', $id)->where('meta_key', 'top_rated_faqs')
            ->whereRaw("case when json_valid(meta_value) then {$length}(meta_value) else 0 end > 0");
        $checks['discussion'] = DB::table('business_discussions')->where('is_top_rated', 1)->whereIn('status', ['active','published']);
        $query = DB::query();
        foreach ($checks as $key => $check) {
            $query->selectSub($check->selectRaw('1')->limit(1), $key);
        }
        $query->selectSub($deals->selectRaw('count(distinct k.id)'), 'deals');
        $available = (array)$query->first();
        foreach (array_filter($available) as $key => $value) {
            if ($key === 'deals') {
                if ((int)$value === 2) {
                    $add('deals', 'Exclusive-Businesses-Deals');
                }
            } elseif ($key === 'home') {
                $add('pages');
            } elseif ($key === 'faq') {
                $add('top-rated-faqs', 'top-rated', 'faqs');
            } elseif ($key === 'discussion') {
                if ($available['top-rated']) {
                    $add('top-rated-discussions', 'top-rated', 'discussions');
                }
            } else {
                $add('pages', $key);
            }
        }
        $keys = DB::table('policy_translataion')->where('lang_id', $id)->where('status', 'active')
            ->where('description', '<>', '')->whereIn('key', ['terms-of-service','privacy-policy','cookie-policy',
                'community-guidelines','affiliate-disclosure','copyright-dmca-policy','legal-notice'])->distinct()->pluck('key');
        if (DB::table('terms_translations')->where('lang_id', $id)->where('status', 'active')->where('description', '<>', '')->exists()) {
            $keys->push('terms-of-service');
        }
        foreach ($keys as $key) {
            $add('pages', $key === 'terms-of-service' ? 'Terms-of-service' : $key);
        }
    }
}
