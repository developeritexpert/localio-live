<?php

namespace App\Services;

use App\Models\Business;
use App\Models\ReviewRating;
use Illuminate\Support\Collection;

class BusinessRatingStats
{
    private Collection $totals;

    public function __construct(private Business $business, Collection $alternatives)
    {
        // Group before combining equivalent criteria so averages are weighted by rating count.
        $this->totals = ReviewRating::query()
            ->join('reviews as r', 'r.id', '=', 'review_ratings.review_id')
            ->join('category_rating_criteria as c', 'c.id', '=', 'review_ratings.criteria_id')
            ->whereIn('r.business_id', $alternatives->pluck('id')->push($business->id))
            ->whereIn('r.status', ['published', 'active'])
            ->selectRaw('r.business_id, c.id, c.default_key, LOWER(c.name) AS label,
                SUM(review_ratings.rating) AS score, COUNT(*) AS entries,
                COUNT(review_ratings.rating) AS scored')
            ->groupBy('r.business_id', 'c.id', 'c.default_key', 'c.name')
            ->toBase()->get()->groupBy('business_id');
    }

    public function applyCriteria(iterable $criteria, Collection $reviews): void
    {
        $legacy = [
            'ease of use' => 'ease_of_use_rating',
            'customer service' => 'customer_service_rating',
            'features' => 'exclusive_service_rating',
            'value for money' => 'value_for_money_rating',
        ];

        $rows = $this->totals->get($this->business->id, collect());
        foreach ($criteria as $criterion) {
            $name = strtolower($criterion->name);
            $matches = $rows->filter(fn($row) => $row->id == $criterion->id
                || ($criterion->default_key && $row->default_key === $criterion->default_key)
                || $row->label === $name);
            $average = 0;
            if ($matches->isNotEmpty()) {
                $average = $matches->sum('score') / $matches->sum('entries');
            } elseif (isset($legacy[$name])) {
                $column = $legacy[$name];
                $average = $reviews->where($column, '>', 0)->avg($column) ?? 0;
            }
            $criterion->average_rating = round($average, 1);
        }
    }

    public function alternative(Business $business): array
    {
        $reviews = $business->reviews;
        $count = $reviews->count();
        $overall = $count < 10 && $business->admin_rating > 0
            ? (float) $business->admin_rating
            : round($reviews->avg('rating') ?? 0, 1);

        $rows = $this->totals->get($business->id, collect());
        $scores = ['count' => $count, 'overall' => $overall];
        foreach ([
            'ease_of_use' => [['ease_of_use'], ['ease of use'], 'ease_of_use_rating'],
            'customer_service' => [['customer_service', 'support'], ['customer service', 'support', 'customer support'], 'customer_service_rating'],
            'features' => [['features', 'exclusive_features'], ['features', 'exclusive features'], 'exclusive_service_rating'],
            'value_for_money' => [['value_for_money'], ['value for money'], 'value_for_money_rating'],
        ] as $key => [$keys, $names, $column]) {
            $matches = $rows->filter(fn($row) => in_array($row->default_key, $keys, true)
                || in_array($row->label, $names, true));
            $n = $matches->sum('scored');
            $average = $n ? $matches->sum('score') / $n : 0;
            if ($average <= 0) {
                $average = $reviews->where($column, '>', 1)->avg($column);
            }
            $scores[$key] = $count ? round($average ?: $overall, 1) : 0;
        }

        return $scores;
    }
}
