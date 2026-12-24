<?php

namespace App\Services;

use App\Models\BusinessFaq;
use App\Models\BusinessFaqFeedback;
use Illuminate\Support\Facades\DB;

final class FaqRatings
{
    public const LISTING = [
        [
            'question' => 'How are top-rated products and businesses chosen?',
            'answer' => 'Top-rated listings are determined by verified community ratings, authentic review scores, user satisfaction metrics, and overall reliability across each industry category.'
        ],
        [
            'question' => 'How often are the top-rated rankings updated?',
            'answer' => 'Our rankings are updated continuously as new community reviews, verified feedback, and rating submissions are received.'
        ],
        [
            'question' => 'Can businesses pay to be featured as top-rated?',
            'answer' => 'No. Placement in top-rated rankings cannot be bought. Rankings strictly reflect actual community ratings and verified review performance.'
        ],
        [
            'question' => 'How can I submit a review for a business?',
            'answer' => 'Simply search for the business or visit its page on Localio, click "Write a review", rate the criteria, and share your experience.'
        ]
    ];
    public const DIRECTORY = [
        [
            'category' => 'Rankings & Calculation',
            'question' => 'How are top-rated products and businesses chosen?',
            'answer' => 'Top-rated listings are determined by verified community ratings, authentic review scores, user satisfaction metrics, and overall reliability across each industry category.'
        ],
        [
            'category' => 'Rankings & Calculation',
            'question' => 'How often are the top-rated rankings updated?',
            'answer' => 'Our rankings are updated continuously as new community reviews, verified feedback, and rating submissions are received.'
        ],
        [
            'category' => 'Rankings & Calculation',
            'question' => 'Can businesses pay to be featured as top-rated?',
            'answer' => 'No. Placement in top-rated rankings cannot be bought. Rankings strictly reflect actual community ratings and verified review performance.'
        ],
        [
            'category' => 'Reviews & Community',
            'question' => 'How can I submit a review for a business?',
            'answer' => 'Simply search for the business or visit its page on Localio, click "Write a review", rate the criteria, and share your experience.'
        ],
        [
            'category' => 'Reviews & Community',
            'question' => 'What makes Localio ratings different from other review sites?',
            'answer' => 'Localio relies on genuine community feedback with strict moderation to eliminate fake reviews, ensuring honest ratings from real users.'
        ],
        [
            'category' => 'General & Availability',
            'question' => 'Are all listed products available in my region?',
            'answer' => 'Most top-rated products and businesses provide regional availability indicators and localized support information on their detail pages.'
        ]
    ];

    // JSON FAQs have no row ID. Reordering must not move votes to another answer.
    public static function jsonKey(string $source, int $id, int $language, array $item): string
    {
        return "$source:$id:$language:".hash('sha256', ($item['question'] ?? '')."\n".($item['answer'] ?? ''));
    }

    public static function validateAnswer(string $key): ?int
    {
        [$source, $id, $language] = explode(':', $key);
        if ($source === 'business') {
            abort_unless(BusinessFaq::whereKey($id)->where('status', 1)
                ->whereHas('business', fn ($q) => $q->frontendVisible((int) $language))
                ->whereHas('translations', fn ($q) => $q->where('lang_id', $language)->where('answer', '<>', ''))
                ->exists(), 404);
            return (int) $id;
        }
        if ($source === 'help') {
            abort_unless(DB::table('faq_translations as t')->join('faqs as f', 'f.id', 't.faq_id')
                ->where('f.id', $id)->where('f.status', 'active')->where('t.lang_id', $language)
                ->where('t.answer', '<>', '')->exists(), 404);
            return null;
        }

        if ($source === 'category') {
            $raw = DB::table('category_translations as t')->join('categories as c','c.id','t.category_id')
                ->where('c.id', $id)->where('c.status', 1)->where('t.lang_id', $language)
                ->where('t.status', 1)->value('t.faqs');
        } else {
            $raw = DB::table('top_product_contents')->where('meta_key','top_rated_faqs')
                ->where('lang_id', $language)->value('meta_value');
        }
        $items = json_decode($raw ?? '', true);
        if ($source === 'top' && $language === '1') {
            // The listing uses its own English defaults when a localized list is absent.
            $items = is_array($items) && $items
                ? array_merge($items, self::LISTING)
                : array_merge(self::LISTING, self::DIRECTORY);
        }
        foreach (is_array($items) ? $items : [] as $item) {
            if (is_array($item) && filled($item['answer'] ?? null)
                && self::jsonKey($source, $id, $language, $item) === $key) {
                return null;
            }
        }
        abort(404);
    }

    public static function states(int $user, array $keys): array
    {
        $businesses = [];
        foreach ($keys as $key) {
            if (str_starts_with($key, 'business:')) {
                $businesses[explode(':', $key)[1]][] = $key;
            }
        }
        $votes = BusinessFaqFeedback::where('user_id', $user)->whereNotNull('is_helpful')
            ->where(function ($q) use ($keys, $businesses) {
                $q->whereIn('answer_key', $keys);
                if ($businesses) {
                    $q->orWhere(fn ($legacy) => $legacy->whereNull('answer_key')
                        ->whereIn('business_faq_id', array_keys($businesses)));
                }
            })->get(['answer_key', 'business_faq_id', 'is_helpful']);
        $states = [];
        foreach ($votes as $vote) {
            // Existing votes predate language tracking. Keep their original FAQ-wide lock.
            foreach ($vote->answer_key ? [$vote->answer_key] : $businesses[$vote->business_faq_id] as $key) {
                $states[$key] = $vote->is_helpful;
            }
        }
        return $states;
    }
}
