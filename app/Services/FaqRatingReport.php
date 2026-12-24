<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class FaqRatingReport
{
    public const SOURCES = ['business'=>'Businesses','help'=>'User & vendor FAQs',
        'category'=>'Categories & subcategories','top'=>'Top rated','legacy'=>'Legacy business votes (language unknown)'];
    public const FILTERS = ['rated'=>'Rated answers','all'=>'All answers','positive'=>'Positive','negative'=>'Negative',
        'tied'=>'Tied','unrated'=>'Unrated'];
    public const SORTS = ['lowest'=>'Lowest helpfulness','negative'=>'Most No votes','total'=>'Most votes'];

    public function listing(string $source, string $filter, string $sort)
    {
        $votes = DB::table('business_faq_feedbacks')->whereNotNull('is_helpful')
            ->selectRaw('SUM(is_helpful) as yes_count, COUNT(*) - SUM(is_helpful) as no_count, COUNT(*) as total');
        if ($source === 'legacy') {
            $votes->whereNull('answer_key')->whereNotNull('business_faq_id')
                ->addSelect('business_faq_id as answer_key')->groupBy('business_faq_id');
        } else {
            $votes->where('answer_key','like',$source.':%')->addSelect('answer_key')->groupBy('answer_key');
        }
        $ratedOnly = !in_array($filter, ['all', 'unrated'], true);
        $query = DB::query()->fromSub($this->answers($source, $ratedOnly), 'a')
            ->leftJoinSub($votes, 'v', 'v.answer_key', '=', 'a.answer_key')
            ->selectRaw('a.*, COALESCE(v.yes_count,0) AS yes_count, COALESCE(v.no_count,0) AS no_count,
                COALESCE(v.total,0) AS total, 100.0*v.yes_count/NULLIF(v.total,0) AS percentage');
        if ($source === 'legacy' || $ratedOnly) $query->whereNotNull('v.total');
        match ($filter) {
            'positive' => $query->whereColumn('v.yes_count','>','v.no_count'),
            'negative' => $query->whereColumn('v.yes_count','<','v.no_count'),
            'tied' => $query->whereColumn('v.yes_count','v.no_count'),
            'unrated' => $query->whereNull('v.total'),
            default => null,
        };
        if ($filter === 'unrated' && $source === 'business') {
            return $query->orderBy('a.translation_id')->simplePaginate(25)->withQueryString();
        }
        match ($sort) {
            'negative' => $query->orderByDesc('no_count'),
            'total' => $query->orderByDesc('total'),
            default => $query->orderByRaw('v.total IS NULL')->orderBy('percentage'),
        };
        return $query->orderBy('a.answer_key')->simplePaginate(25)->withQueryString();
    }

    private function answers(string $source, bool $ratedOnly): Builder
    {
        // Limit the default report to voted entities before expanding JSON or reading answer text.
        $ids = DB::table('business_faq_feedbacks')->where('answer_key', 'like', $source.':%')
            ->selectRaw("CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(answer_key, ':', 2), ':', -1) AS UNSIGNED)");
        if ($source === 'legacy') {
            return DB::table('business_faqs')->selectRaw("id AS answer_key, business_id AS entity_id,
                NULL AS lang_id, CONCAT('Business FAQ #',id) AS question");
        }
        if ($source === 'business') {
            return DB::table('business_faq_translations as t')->join('business_faqs as b','b.id','t.business_faq_id')
                ->when($ratedOnly, fn ($q) => $q->whereIn('t.business_faq_id', $ids))
                ->where('b.status',1)->where('t.answer','<>','')
                ->selectRaw("CONCAT('business:',b.id,':',t.lang_id) AS answer_key,
                    b.business_id AS entity_id,t.lang_id,t.question,t.id AS translation_id");
        }
        if ($source === 'help') {
            return DB::table('faq_translations as t')->join('faqs as f','f.id','t.faq_id')
                ->where('f.status','active')->where('t.answer','<>','')
                ->selectRaw("CONCAT('help:',f.id,':',t.lang_id) AS answer_key,
                    f.id AS entity_id,t.lang_id,t.question");
        }

        // Expand only the selected JSON source. Keep SQL identity identical to jsonKey().
        if ($source === 'category') {
            $rows = DB::table('category_translations as t')->join('categories as c','c.id','t.category_id')
                ->when($ratedOnly, fn ($q) => $q->whereIn('t.category_id', $ids))
                ->where('c.status',1)->where('t.status',1)->whereNotNull('t.faqs')
                ->selectRaw('t.category_id AS entity_id,t.lang_id,t.faqs AS items');
        } else {
            $rows = DB::table('top_product_contents')->where('meta_key','top_rated_faqs')
                ->selectRaw('1 AS entity_id, lang_id, meta_value AS items');
        }
        if ($source === 'top') {
            $rows->unionAll(DB::query()->selectRaw('1, 1, ?', [json_encode(FaqRatings::LISTING)]));
            $defaults = json_encode(FaqRatings::DIRECTORY);
            $rows->unionAll(DB::query()->selectRaw('1, 1, ?', [$defaults])->whereNotExists(
                DB::table('top_product_contents')->where('meta_key','top_rated_faqs')->where('lang_id',1)
                    ->whereRaw('JSON_LENGTH(IF(JSON_VALID(meta_value),meta_value, "[]")) > 0')
            ));
        }
        $answers = DB::query()->fromSub($rows,'src')
            ->crossJoin(DB::raw("JSON_TABLE(IF(JSON_VALID(src.items),src.items,'[]'), '$[*]'
                COLUMNS(q TEXT PATH '$.question', a LONGTEXT PATH '$.answer')) AS item"))
            ->where('item.a','<>','')->whereNotNull('item.q')
            ->selectRaw("CONCAT(?,':',src.entity_id,':',src.lang_id,':',SHA2(CONCAT(item.q,CHAR(10),item.a),256))
                AS answer_key, src.entity_id, src.lang_id, item.q AS question", [$source]);
        return $source === 'top' ? $answers->distinct() : $answers;
    }
}
