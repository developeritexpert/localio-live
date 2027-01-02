<?php

use App\Models\StaticContentKey;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        $keys = [
            'based_on_public_ratings_label' => 'Based on public user ratings',
            'based_on_public_ratings_tooltip' => 'Based on publicly available user ratings. Click to learn more.',
            'public_ratings_modal_title' => 'How ratings work',
            'public_ratings_modal_desc' => "Localio displays ratings based on publicly available user ratings until sufficient ratings have been submitted directly on Localio.\n\nOnce sufficient Localio user ratings are available, the displayed score is based exclusively on ratings submitted directly on our platform.\n\nRatings are based exclusively on user feedback. Editorial opinions and commercial partnerships do not influence ratings.",
            'share_and_discuss_write_review_btn' => 'Write a review',
            'share_and_discuss_start_discussion_btn' => 'Start a discussion',
            'view_more_discussions' => 'View more discussions',
        ];

        foreach ($keys as $key => $default) {
            StaticContentKey::updateOrCreate(
                ['key' => $key],
                [
                    'default_value' => $default,
                    'name' => ucwords(str_replace('_', ' ', $key)),
                    'field_type' => str_ends_with($key, '_desc') ? 'textarea' : 'text',
                ]
            );
        }

        Cache::forget('static_content_all');
    }

    public function down(): void
    {
        StaticContentKey::whereIn('key', [
            'based_on_public_ratings_label',
            'based_on_public_ratings_tooltip',
            'public_ratings_modal_title',
            'public_ratings_modal_desc',
            'share_and_discuss_write_review_btn',
            'share_and_discuss_start_discussion_btn',
            'view_more_discussions',
        ])->delete();

        Cache::forget('static_content_all');
    }
};
