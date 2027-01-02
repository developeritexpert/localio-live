<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\ContentTemplate;
use App\Models\EntitySectionTranslation;
use App\Models\ContentTemplateAssignment;
use App\Models\Feature;
use Illuminate\Support\Facades\DB;

class ContentTemplateService
{
    /**
     * Request-level in-memory cache for entity assignments to prevent N+1 queries during page renders.
     */
    public static array $entityAssignmentsCache = [];
    public const CATEGORY_SECTION_KEYS = [
            'compare_top_rated',
            'top_10',
            'pros_cons',
            'popular_comparisons',
            'compare_tool',
            'explore_subcategories',
            'category_page_faqs',
            'category_faq_search',
            'explore_link',
            'faq_h1',
            'faq_header_intro',
            'category_discussions_empty_headline',
        ];

    private static ?array $categoryDefaults = null;
    private static ?array $categoryContext = null;

    // Resolve a bounded set with the same assignments and fallback rules as the frontend.
    public static function prepareCategorySources(array $ids): int
    {
        $existing = EntitySectionTranslation::where('entity_type', 'category')->where('lang_id', 1)
            ->whereIn('entity_id', $ids)->whereIn('field_key', self::CATEGORY_SECTION_KEYS)
            ->get(['entity_id', 'field_key'])->groupBy('entity_id');
        $ids = array_filter($ids, fn ($id) => count($existing[$id] ?? []) < count(self::CATEGORY_SECTION_KEYS));
        if (!$ids) return 0;

        $categories = Category::whereKey($ids)->where('status', 1)
            ->with(['categoryTranslations' => fn ($q) => $q->where('lang_id', 1)])->get();
        $assignments = ContentTemplateAssignment::where('entity_type', 'category')->where('lang_id', 1)
            ->whereIn('entity_id', $ids)->whereIn('field_key', self::CATEGORY_SECTION_KEYS)
            ->with('template')->get()->groupBy('entity_id');
        $previous = self::$entityAssignmentsCache;
        $rows = [];
        try {
            self::$categoryContext = MetaTagService::getGlobalContext(1);
            self::$categoryDefaults = [];
            foreach ($categories as $category) {
                if (!$category->categoryTranslations->first()) continue;
                $id = $category->id;
                self::$entityAssignmentsCache["category:$id:1"] = ($assignments[$id] ?? collect())->keyBy('field_key');
                foreach (array_diff(self::CATEGORY_SECTION_KEYS, ($existing[$id] ?? collect())->pluck('field_key')->all()) as $key) {
                    $source = self::resolveCategorySection($category, $key);
                    $head = $source['headline'] ?? '';
                    $body = $source['subtext'] ?? '';
                    if (blank($head) && blank($body)) continue;
                    $rows[] = [
                        'entity_type' => 'category', 'entity_id' => $id, 'lang_id' => 1,
                        'field_key' => $key, 'section_group' => 'category',
                        'source_headline' => $head, 'source_subtext' => $body,
                        'translated_headline' => $head, 'translated_subtext' => $body,
                        'source_hash' => EntitySectionTranslation::computeHash($head, $body),
                        'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
        } finally {
            self::$entityAssignmentsCache = $previous;
            self::$categoryDefaults = self::$categoryContext = null;
        }
        $count = 0;
        foreach (array_chunk($rows, 50) as $chunk) $count += EntitySectionTranslation::insertOrIgnore($chunk);
        return $count;
    }
    /**
     * Field definitions categorized by subsection.
     */
    public const CATEGORY_FIELDS = [
        'header_intro' => [
            'label' => 'HEADER',
            'type' => 'combined',
            'field1_label' => 'Header Question (starts paragraph 2)',
            'field2_label' => 'Second Header Text (paragraph 2)',
            'description' => 'Combines individual category intro with question and second overview paragraph.',
        ],
        'compare_top_rated' => [
            'label' => 'LISTING',
            'type' => 'combined',
            'field1_label' => 'Compare Top-Rated Headline (H2)',
            'field2_label' => 'Compare Top-Rated Subtext',
            'description' => 'Headline and subtext for the top-rated providers section.',
        ],
        'top_10' => [
            'label' => 'TOP 10',
            'type' => 'combined',
            'field1_label' => 'Top 10 Headline (H2)',
            'field2_label' => 'Top 10 Subtext',
            'description' => 'Headline and subtext for the Top 10 comparison table section.',
        ],
        'top_10_under_10' => [
            'label' => 'TOP 10 (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Top 10 Headline (H2)',
            'field2_label' => 'Top 10 Subtext',
            'description' => 'Headline and subtext for the Top 10 comparison table section on category page when 1 or more businesses in the table have less than 10 Localio reviews.',
        ],
        'pros_cons' => [
            'label' => 'PROS & CONS',
            'type' => 'combined',
            'field1_label' => 'Pros and Cons Headline (H2)',
            'field2_label' => 'Pros and Cons Subtext',
            'description' => 'Headline and subtext for the community feedback section.',
        ],
        'pros_cons_under_10' => [
            'label' => 'PROS & CONS (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Pros & Cons Subtext',
            'description' => 'Headline and subtext for the community feedback section on category page when 1 or more businesses in the table have less than 10 Localio reviews.',
        ],
        'popular_comparisons' => [
            'label' => 'POPULAR COMP.',
            'type' => 'combined',
            'field1_label' => 'Popular Comparisons Headline (H2)',
            'field2_label' => 'Popular Comparisons Subtext',
            'description' => 'Headline and subtext for the popular side-by-side comparisons section.',
        ],
        'compare_tool' => [
            'label' => 'COMP. TOOL',
            'type' => 'combined',
            'field1_label' => 'Comparison Tool Headline (H2)',
            'field2_label' => 'Comparison Tool Subtext',
            'description' => 'Headline and subtext for interactive comparison tool box.',
        ],
        'explore_subcategories' => [
            'label' => 'CATEGORIES',
            'type' => 'combined',
            'field1_label' => 'Explore Subcategories Headline (H2)',
            'field2_label' => 'Explore Subcategories Subtext',
            'description' => 'Headline and subtext for explore subcategories/categories section.',
        ],
        'explore_link' => [
            'label' => 'EXPLORE LINK',
            'type' => 'single',
            'field1_label' => 'Link Text',
            'description' => 'Used on top-rated block link (e.g. See all [entities1_cap]).',
        ],
        'category_page_faqs' => [
            'label' => 'FAQS',
            'type' => 'combined',
            'field1_label' => 'Category FAQs Headline (H2)',
            'field2_label' => 'Category FAQs Subtext',
            'description' => 'Headline and subtext for the FAQs section on category and subcategory pages.',
        ],
        'category_faq_search' => [
            'label' => 'FAQ SEARCH',
            'type' => 'single',
            'field1_label' => 'Search Input Placeholder',
            'description' => 'Placeholder text for the category/subcategory FAQ search input.',
        ],
        'category_page_discussions' => [
            'label' => 'DISCUSSIONS',
            'type' => 'combined',
            'field1_label' => 'Discussions Headline (H2)',
            'field2_label' => 'Discussions Subtext',
            'description' => 'Headline and subtext for the community discussions section on category/subcategory pages.',
        ],
    ];

    public const CATEGORY_FAQ_FIELDS = [
        'faq_h1' => [
            'label' => 'H1 HEADLINE',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Category FAQs page.',
        ],
        'faq_header_intro' => [
            'label' => 'HEADER INTRO',
            'type' => 'combined',
            'field1_label' => 'Header1',
            'field2_label' => 'Header2',
            'description' => 'Main introductory paragraphs directly below the H1 headline.',
        ],
        'faq_search_headline' => [
            'label' => 'SEARCH HEADLINE',
            'type' => 'single',
            'field1_label' => 'Search Headline',
            'description' => 'Headline above the FAQ search box on the Category FAQs page.',
        ],
        'faq_search_placeholder' => [
            'label' => 'SEARCH PLACEHOLDER',
            'type' => 'single',
            'field1_label' => 'Search Input Placeholder',
            'description' => 'Placeholder text inside the FAQ search box on the Category FAQs page.',
        ],
        'faq_accordion_headline' => [
            'label' => 'FAQ LIST HEADLINE',
            'type' => 'single',
            'field1_label' => 'FAQ List Headline (H2)',
            'description' => 'Headline (H2) directly above the FAQ accordion list on the Category FAQs page.',
        ],
        'faq_explore' => [
            'label' => 'EXPLORE CATEGORIES',
            'type' => 'combined',
            'field1_label' => 'FAQ Explore Categories Headline (H2)',
            'field2_label' => 'FAQ Explore Categories Subtext',
            'description' => 'Headline and subtext above the explore subcategories on FAQ page.',
        ],
        'faq_page_discussions' => [
            'label' => 'DISCUSSIONS',
            'type' => 'combined',
            'field1_label' => 'Discussions Headline (H2)',
            'field2_label' => 'Discussions Subtext',
            'description' => 'Discussion section headline and subtext at the bottom of the Category FAQs page.',
        ],
    ];


    public const CATEGORY_DISCUSSIONS_FIELDS = [
        'discussions_h1' => [
            'label' => 'H1 headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Category Discussions page.',
        ],
        'discussions_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'single',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1.',
        ],
        'category_discussions_prompt_placeholder' => [
            'label' => 'Prompt Placeholder',
            'type' => 'single',
            'field1_label' => 'Prompt Placeholder',
            'description' => 'Placeholder text for the ask question / prompt input box.',
        ],
        'category_discussions_empty_headline' => [
            'label' => 'Empty Headline',
            'type' => 'single',
            'field1_label' => 'Empty State Headline',
            'description' => 'Headline displayed when no discussions have been started yet.',
        ],
    ];

    public const BUSINESS_PROFILE_FIELDS = [
        'profile_h1' => [
            'label' => 'H1 Headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Business Profile page.',
        ],
        'profile_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'single',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1.',
        ],
        'profile_what_is' => [
            'label' => 'WHAT IS HEADLINE',
            'type' => 'single',
            'field1_label' => 'Headline',
            'description' => 'Headline for the What is [business] section.',
        ],
        'profile_what_offers' => [
            'label' => 'WHAT OFFERS HEADLINE',
            'type' => 'single',
            'field1_label' => 'Headline',
            'description' => 'Headline for the What [business] offers section.',
        ],
        'profile_at_a_glance' => [
            'label' => 'AT A GLANCE',
            'type' => 'single',
            'field1_label' => 'Headline',
            'description' => 'Headline for the basic business information / at a glance section (e.g. [business] at a glance).',
        ],
        'profile_service_guide' => [
            'label' => 'SERVICE GUIDE',
            'type' => 'combined',
            'field1_label' => 'Service Guide Headline (H2)',
            'field2_label' => 'Service Guide Subtext',
            'description' => 'Headline and subtext for the service guide / which service fits your needs section (placed directly below the headline, before the h3 headlines).',
        ],
        'profile_detailed_services' => [
            'label' => 'DETAILED SERVICES',
            'type' => 'combined',
            'field1_label' => 'Detailed Services Headline (H2)',
            'field2_label' => 'Detailed Services Subtext',
            'description' => 'Headline and subtext on the top of the second part of the services text (placed directly below the headline, before the h3 headlines).',
        ],
        'profile_pros_cons' => [
            'label' => 'PROS & CONS',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Upper text of Pros & Cons section',
            'description' => 'Headline and upper text for the Pros & Cons section.',
        ],
        'profile_pros_cons_under_10' => [
            'label' => 'PROS & CONS (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Upper text of Pros & Cons section',
            'description' => 'Headline and upper text for the Pros & Cons section when a business has less than 10 published reviews (pros & cons from public available sources).',
        ],
        'profile_pros_only' => [
            'label' => 'PROS ONLY',
            'type' => 'combined',
            'field1_label' => 'Pros Only Headline (H2)',
            'field2_label' => 'Upper text of Pros Only section',
            'description' => 'Headline and upper text for the Pros & Cons section on the Business Detail page when only pros are available (cons box is hidden).',
        ],
        'profile_review_prompt' => [
            'label' => 'RECOMMEND BANNER',
            'type' => 'combined',
            'field1_label' => 'Headline',
            'field2_label' => 'Subtext',
            'description' => 'Headline and subtext for the review prompt / recommend banner.',
        ],
        'profile_alternatives' => [
            'label' => 'ALTERNATIVES SECTION',
            'type' => 'combined',
            'field1_label' => 'Alternatives Headline (H2)',
            'field2_label' => 'Alternatives Subtext',
            'description' => 'Headline and subtext for the Alternatives & Competitors section on the Business Profile page.',
        ],
        'profile_faqs' => [
            'label' => 'FAQS SECTION',
            'type' => 'combined',
            'field1_label' => 'FAQs Headline (H2)',
            'field2_label' => 'FAQs Subtext',
            'description' => 'Headline and subtext for the Frequently Asked Questions section on the Business Profile page.',
        ],
        'profile_compare' => [
            'label' => 'COMPARE SECTION',
            'type' => 'combined',
            'field1_label' => 'Compare Headline',
            'field2_label' => 'Compare Subtext',
            'description' => 'Headline and subtext for the comparison section.',
        ],
        'profile_reviews' => [
            'label' => 'REVIEWS SECTION',
            'type' => 'combined',
            'field1_label' => 'Reviews Headline (H2)',
            'field2_label' => 'Reviews Subtext',
            'description' => 'Headline and subtext for the User Reviews section on the Business Profile page.',
        ],
        'profile_discussions' => [
            'label' => 'DISCUSSIONS SECTION',
            'type' => 'combined',
            'field1_label' => 'Discussions Headline (H2)',
            'field2_label' => 'Discussions Subtext',
            'description' => 'Headline and subtext for the Discussions section on the Business Profile page.',
        ],
        'profile_discussions_prompt_placeholder' => [
            'label' => 'Prompt Placeholder',
            'type' => 'single',
            'field1_label' => 'Prompt Placeholder',
            'description' => 'Placeholder text for the ask question / prompt input box on the Business Profile page.',
        ],
        'profile_discussions_empty_headline' => [
            'label' => 'Empty Headline',
            'type' => 'single',
            'field1_label' => 'Empty State Headline',
            'description' => 'Headline displayed when no discussions have been started yet on the Business Profile page.',
        ],
        'profile_share_and_discuss' => [
            'label' => 'SHARE AND DISCUSS BOX',
            'type' => 'combined',
            'field1_label' => 'Headline',
            'field2_label' => 'Subtext',
            'description' => 'Headline and subtext for the fixed Share and discuss box below the in-page navigation on Business Profile pages (e.g. "Share and discuss" / "Write a review or start a discussion about [business].").',
        ],
        'profile_other_discussions' => [
            'label' => 'RECENT DISCUSSIONS (OTHER SECTIONS)',
            'type' => 'combined',
            'field1_label' => 'Headline',
            'field2_label' => 'Subtext',
            'description' => 'Headline and subtext for the recent discussions from other sections block below the business discussions section.',
        ],
        'profile_recommended_providers' => [
            'label' => 'RECOMMENDED PROVIDERS BOX',
            'type' => 'single',
            'field1_label' => 'Headline',
            'description' => 'Headline for the fixed recommended affiliated providers box in the right column of non-affiliated Business Profile pages (e.g. "Recommended [category] providers"). Can be configured per parent category.',
        ],
    ];

    public const BUSINESS_ALTERNATIVES_FIELDS = [
        'alternatives_h1' => [
            'label' => 'H1 Headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Business Alternatives page.',
        ],
        'alternatives_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'rich',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1 with formatting options.',
        ],
        'compare_alternatives' => [
            'label' => 'TOP 10',
            'type' => 'combined',
            'field1_label' => 'Top 10 Headline (H2)',
            'field2_label' => 'Top 10 Subtext',
            'description' => 'Headline and subtext for the Top 10 section.',
        ],
        'compare_alternatives_under_10' => [
            'label' => 'TOP 10 (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Top 10 Headline (H2)',
            'field2_label' => 'Top 10 Subtext',
            'description' => 'Headline and subtext for the Top 10 section when 1 or more businesses in the table have less than 10 Localio reviews.',
        ],
        'community_says' => [
            'label' => 'PROS & CONS',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Pros & Cons Subtext',
            'description' => 'Headline and subtext for the Pros & Cons section.',
        ],
        'community_says_under_10' => [
            'label' => 'PROS & CONS (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Pros & Cons Subtext',
            'description' => 'Headline and subtext for the Pros & Cons section when 1 or more businesses in the table have less than 10 Localio reviews.',
        ],
        'all_alternatives' => [
            'label' => 'ALL ALTERNATIVES',
            'type' => 'combined',
            'field1_label' => 'All Alternatives Headline (H2)',
            'field2_label' => 'All Alternatives Subtext',
            'description' => 'Headline and subtext for the All Alternatives section.',
        ],
    ];

    public const BUSINESS_FAQS_FIELDS = [
        'faqs_h1' => [
            'label' => 'H1 Headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Business FAQs page.',
        ],
        'faqs_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'single',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1.',
        ],
        'faq_search_placeholder' => [
            'label' => 'SEARCH PLACEHOLDER',
            'type' => 'single',
            'field1_label' => 'Search Input Placeholder',
            'description' => 'Placeholder text inside the FAQ search box on the Business FAQs page.',
        ],
        'faq_accordion_headline' => [
            'label' => 'FAQ LIST HEADLINE',
            'type' => 'single',
            'field1_label' => 'FAQ List Headline (H2)',
            'description' => 'Headline (H2) directly above the FAQ accordion list on the Business FAQs page.',
        ],
        'faq_ask_community' => [
            'label' => 'ASK COMMUNITY BANNER',
            'type' => 'combined',
            'field1_label' => 'Banner Headline (H2)',
            'field2_label' => 'Banner Subtext',
            'description' => 'Headline and subtext for the ask community question banner on the Business FAQs page.',
        ],
        'faq_explore' => [
            'label' => 'EXPLORE CATEGORIES',
            'type' => 'combined',
            'field1_label' => 'Explore Categories Headline (H2)',
            'field2_label' => 'Explore Categories Subtext',
            'description' => 'Headline and subtext above the explore related categories on the Business FAQs page.',
        ],
        'faq_page_discussions' => [
            'label' => 'DISCUSSIONS SECTION',
            'type' => 'combined',
            'field1_label' => 'Discussions Headline (H2)',
            'field2_label' => 'Discussions Subtext',
            'description' => 'Discussions section headline and subtext on the Business FAQs page.',
        ],
        'faq_discussions_prompt_placeholder' => [
            'label' => 'PROMPT PLACEHOLDER',
            'type' => 'single',
            'field1_label' => 'Prompt Placeholder',
            'description' => 'Placeholder text for the ask question / prompt input box on the Business FAQs page.',
        ],
    ];

    public const BUSINESS_COMPARE_FIELDS = [
        'compare_h1' => [
            'label' => 'H1 Headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Business Compare page.',
        ],
        'compare_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'rich',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1 with formatting options.',
        ],
        'compare_interactive_tool' => [
            'label' => 'COMPARE WITH ANY PROVIDER',
            'type' => 'combined',
            'field1_label' => 'Compare Tool Headline (H3)',
            'field2_label' => 'Compare Tool Subtext',
            'description' => 'Headline and subtext for the interactive compare tool box.',
        ],
        'compare_search_placeholder' => [
            'label' => 'COMPARE SEARCH PLACEHOLDER',
            'type' => 'single',
            'field1_label' => 'Search Input Placeholder',
            'description' => 'Placeholder text inside the interactive compare search box.',
        ],
        'compare_popular' => [
            'label' => 'POPULAR COMPARISONS',
            'type' => 'combined',
            'field1_label' => 'Popular Comparisons Headline (H2)',
            'field2_label' => 'Popular Comparisons Subtext',
            'description' => 'Headline and subtext for the Popular comparisons section.',
        ],
        'compare_recent' => [
            'label' => 'RECENTLY VIEWED COMPARISONS',
            'type' => 'combined',
            'field1_label' => 'Recently Viewed Headline (H2)',
            'field2_label' => 'Recently Viewed Subtext',
            'description' => 'Headline and subtext for the Recently viewed comparisons section.',
        ],
        'compare_explore' => [
            'label' => 'EXPLORE CATEGORIES',
            'type' => 'combined',
            'field1_label' => 'Explore Categories Headline (H2)',
            'field2_label' => 'Explore Categories Subtext',
            'description' => 'Headline and subtext for the Explore subcategories section.',
        ],
        'compare_page_discussions' => [
            'label' => 'DISCUSSIONS SECTION',
            'type' => 'combined',
            'field1_label' => 'Discussions Headline (H2)',
            'field2_label' => 'Discussions Subtext',
            'description' => 'Discussions section headline and subtext on the Business Comparisons page.',
        ],
        'compare_discussions_prompt_placeholder' => [
            'label' => 'DISCUSSIONS PROMPT PLACEHOLDER',
            'type' => 'single',
            'field1_label' => 'Prompt Placeholder',
            'description' => 'Placeholder text for the ask question / prompt input box on the Business Comparisons page.',
        ],
    ];

    public const COMPARISON_FIELDS = [
        'comparison_h1' => [
            'label' => 'H1 HEADLINE & SUBTEXT',
            'type' => 'combined',
            'field1_label' => 'Comparison Headline (H1)',
            'field2_label' => 'Sub-headline / Description',
            'description' => 'Main headline and subtext displayed at the top of the A vs B comparison page.',
        ],
        'comparison_what_is' => [
            'label' => 'WHAT IS [BUSINESS] SECTION',
            'type' => 'single',
            'field1_label' => 'What is Headline (H6)',
            'description' => 'Headline displayed above the business description in comparison overview cards (supports [business]).',
        ],
        'comparison_usps' => [
            'label' => 'USPS / CHECKS SECTION',
            'type' => 'single',
            'field1_label' => 'USPs / Checks Headline (H6)',
            'description' => 'Headline displayed above the key features / USPs checklist in comparison overview cards (supports [business]).',
        ],
        'comparison_pros_cons' => [
            'label' => 'PROS & CONS SECTION',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Subtext / Description',
            'description' => 'Headline and subtext displayed directly above the pros and cons comparison grid.',
        ],
        'comparison_reviews' => [
            'label' => 'REVIEWS SECTION',
            'type' => 'combined',
            'field1_label' => 'Reviews Headline (H2)',
            'field2_label' => 'Subtext / Description',
            'description' => 'Headline and subtext displayed above the customer reviews section on the comparison page.',
        ],
        'comparison_alternatives' => [
            'label' => 'ALTERNATIVES SECTION',
            'type' => 'combined',
            'field1_label' => 'Alternatives Headline (H2)',
            'field2_label' => 'Subtext / Description',
            'description' => 'Headline and subtext displayed above the alternatives section on the comparison page.',
        ],
        'comparison_fit' => [
            'label' => 'FIT / WHICH OPTION FITS SECTION',
            'type' => 'combined',
            'field1_label' => 'Main Headline (H2)',
            'field2_label' => 'Option Subheadline (supports [business])',
            'description' => 'Headline and per-business subheadline for "Which option fits your needs?" comparison section.',
        ],
        'comparison_features' => [
            'label' => 'COMPARE FEATURES SECTION',
            'type' => 'combined',
            'field1_label' => 'Features Headline (H2)',
            'field2_label' => 'Features Subtext',
            'description' => 'Headline and subtext for the feature comparison section.',
        ],
    ];

    public const BUSINESS_REVIEWS_FIELDS = [
        'reviews_h1' => [
            'label' => 'H1 Headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Business Reviews page.',
        ],
        'reviews_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'single',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1.',
        ],
        'reviews_what_is' => [
            'label' => 'What is Headline (H2)',
            'type' => 'single',
            'field1_label' => 'What is Headline (H2)',
            'description' => 'H2 headline for the "What is [business]" overview section.',
        ],
        'reviews_pros_cons' => [
            'label' => 'Pros & Cons',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Pros & Cons Subtext',
            'description' => 'Headline and intro subtext for community pros & cons section (10+ reviews).',
        ],
        'reviews_pros_cons_under_10' => [
            'label' => 'Pros & Cons (< 10 Reviews)',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Pros & Cons Subtext',
            'description' => 'Headline and intro subtext for public-source pros & cons section (< 10 reviews).',
        ],
        'reviews_pros_only' => [
            'label' => 'Pros Only',
            'type' => 'combined',
            'field1_label' => 'Pros Only Headline (H2)',
            'field2_label' => 'Pros Only Subtext',
            'description' => 'Headline and intro subtext for the Pros & Cons section on the Business Reviews page when only pros are available (cons box is hidden).',
        ],
        'reviews_user_reviews' => [
            'label' => 'User Reviews',
            'type' => 'combined',
            'field1_label' => 'Reviews Headline (H2)',
            'field2_label' => 'Reviews Subtext',
            'description' => 'H2 headline (including review count in brackets) and subtext for user reviews list.',
        ],
        'reviews_page_discussions' => [
            'label' => 'Discussions Section',
            'type' => 'combined',
            'field1_label' => 'Discussions Headline (H2)',
            'field2_label' => 'Discussions Subtext',
            'description' => 'Discussions section headline and subtext on the Business Reviews page.',
        ],
        'reviews_discussions_prompt_placeholder' => [
            'label' => 'Prompt Placeholder',
            'type' => 'single',
            'field1_label' => 'Prompt Placeholder',
            'description' => 'Placeholder text for the ask question / prompt input box on the Business Reviews page.',
        ],
    ];

    public const BUSINESS_DISCUSSIONS_FIELDS = [
        'discussions_h1' => [
            'label' => 'H1 Headline',
            'type' => 'single',
            'field1_label' => 'H1 Headline',
            'description' => 'Main H1 headline for the Business Discussions page.',
        ],
        'discussions_subtext' => [
            'label' => 'Sub-headline',
            'type' => 'single',
            'field1_label' => 'Sub-headline',
            'description' => 'Sub-headline text below the H1.',
        ],
        'discussions_prompt_placeholder' => [
            'label' => 'Prompt Placeholder',
            'type' => 'single',
            'field1_label' => 'Prompt Placeholder',
            'description' => 'Placeholder text for the ask question / prompt input box.',
        ],
        'discussions_empty_headline' => [
            'label' => 'Empty Headline',
            'type' => 'single',
            'field1_label' => 'Empty State Headline',
            'description' => 'Headline displayed when no discussions have been started yet.',
        ],
    ];

    public const BUSINESS_PRICING_FIELDS = [
        'pricing_h1' => [
            'label' => 'H1 Headline & Sub-headline',
            'type' => 'combined',
            'field1_label' => 'H1 Headline',
            'field2_label' => 'Sub-headline',
            'description' => 'Main H1 headline and descriptive subtext for the Business Plans & Pricing page.',
        ],
    ];

    public const CLAIM_BUSINESS_FIELDS = [
        'claim_hero' => [
            'label' => 'HERO BANNER',
            'type' => 'combined',
            'field1_label' => 'H1 Headline',
            'field2_label' => 'Subtitle',
            'description' => 'Top hero title and subtitle on the Claim your Business Profile page.',
        ],
        'claim_search' => [
            'label' => 'SEARCH CARD',
            'type' => 'combined',
            'field1_label' => 'Card Heading',
            'field2_label' => 'Card Subtitle',
            'description' => 'Heading and helper description above the business search box.',
        ],
        'claim_search_placeholder' => [
            'label' => 'SEARCH PLACEHOLDER',
            'type' => 'single',
            'field1_label' => 'Input Placeholder',
            'description' => 'Placeholder text inside the business search input.',
        ],
        'claim_auth_notice' => [
            'label' => 'SIGN-IN NOTICE',
            'type' => 'single',
            'field1_label' => 'Notice Text',
            'description' => 'Informational note displayed below the business search input.',
        ],
        'claim_benefit_1' => [
            'label' => 'BENEFIT 1',
            'type' => 'combined',
            'field1_label' => 'Title',
            'field2_label' => 'Description',
            'description' => 'First item in the 4-column benefits strip.',
        ],
        'claim_benefit_2' => [
            'label' => 'BENEFIT 2',
            'type' => 'combined',
            'field1_label' => 'Title',
            'field2_label' => 'Description',
            'description' => 'Second item in the 4-column benefits strip.',
        ],
        'claim_benefit_3' => [
            'label' => 'BENEFIT 3',
            'type' => 'combined',
            'field1_label' => 'Title',
            'field2_label' => 'Description',
            'description' => 'Third item in the 4-column benefits strip.',
        ],
        'claim_benefit_4' => [
            'label' => 'BENEFIT 4',
            'type' => 'combined',
            'field1_label' => 'Title',
            'field2_label' => 'Description',
            'description' => 'Fourth item in the 4-column benefits strip.',
        ],
        'claim_why' => [
            'label' => 'WHY CLAIM',
            'type' => 'combined',
            'field1_label' => 'Heading',
            'field2_label' => 'Subtitle',
            'description' => 'Left card heading and intro text.',
        ],
        'claim_why_bullets' => [
            'label' => 'WHY CLAIM BULLETS',
            'type' => 'single',
            'field1_label' => 'Bullet Items (one per line)',
            'description' => 'Checkmark bullet list shown in the Why Claim card (enter one bullet per line).',
        ],
        'claim_how' => [
            'label' => 'HOW IT WORKS',
            'type' => 'combined',
            'field1_label' => 'Heading',
            'field2_label' => 'Subtitle',
            'description' => 'Right card heading and intro text.',
        ],
        'claim_how_step_1' => [
            'label' => 'HOW STEP 1',
            'type' => 'combined',
            'field1_label' => 'Step Title',
            'field2_label' => 'Step Description',
            'description' => 'First step in the How It Works card.',
        ],
        'claim_how_step_2' => [
            'label' => 'HOW STEP 2',
            'type' => 'combined',
            'field1_label' => 'Step Title',
            'field2_label' => 'Step Description',
            'description' => 'Second step in the How It Works card.',
        ],
        'claim_how_step_3' => [
            'label' => 'HOW STEP 3',
            'type' => 'combined',
            'field1_label' => 'Step Title',
            'field2_label' => 'Step Description',
            'description' => 'Third step in the How It Works card.',
        ],
        'claim_after' => [
            'label' => 'AFTER CLAIMING',
            'type' => 'combined',
            'field1_label' => 'Section Heading',
            'field2_label' => 'Section Subtitle',
            'description' => 'Bottom banner section heading and subtitle.',
        ],
        'claim_after_1' => [
            'label' => 'AFTER CARD 1',
            'type' => 'combined',
            'field1_label' => 'Card Title',
            'field2_label' => 'Card Description',
            'description' => 'First card in the What You Can Do After Claiming section.',
        ],
        'claim_after_2' => [
            'label' => 'AFTER CARD 2',
            'type' => 'combined',
            'field1_label' => 'Card Title',
            'field2_label' => 'Card Description',
            'description' => 'Second card in the What You Can Do After Claiming section.',
        ],
        'claim_after_3' => [
            'label' => 'AFTER CARD 3',
            'type' => 'combined',
            'field1_label' => 'Card Title',
            'field2_label' => 'Card Description',
            'description' => 'Third card in the What You Can Do After Claiming section.',
        ],
        'claim_after_4' => [
            'label' => 'AFTER CARD 4',
            'type' => 'combined',
            'field1_label' => 'Card Title',
            'field2_label' => 'Card Description',
            'description' => 'Fourth card in the What You Can Do After Claiming section.',
        ],
    ];

    public const CLAIM_BUSINESS_DEFAULTS = [
        'claim_hero' => [
            'headline' => 'Claim your Business Profile',
            'subtext' => 'Respond to customer reviews, get more ratings, and manage your team on Localio.',
        ],
        'claim_search' => [
            'headline' => 'Search for your business',
            'subtext' => 'Type the name of your company or product to find its Localio profile.',
        ],
        'claim_search_placeholder' => [
            'headline' => 'Search by business name (e.g. Bluehost, HostGator)...',
            'subtext' => '',
        ],
        'claim_auth_notice' => [
            'headline' => 'Sign in with your Localio account to claim a business profile. No separate vendor account is needed.',
            'subtext' => '',
        ],
        'claim_benefit_1' => [
            'headline' => 'Respond to reviews',
            'subtext' => 'Build trust by engaging with your customers.',
        ],
        'claim_benefit_2' => [
            'headline' => 'Showcase your business',
            'subtext' => 'Keep your information, features and offerings up to date.',
        ],
        'claim_benefit_3' => [
            'headline' => 'Manage your team',
            'subtext' => 'Give the right people access to your profile.',
        ],
        'claim_benefit_4' => [
            'headline' => 'Build credibility',
            'subtext' => 'A claimed profile shows customers your business is active and trusted.',
        ],
        'claim_why' => [
            'headline' => 'Why claim your profile?',
            'subtext' => 'Take control of how your business appears on Localio and get more value from your presence.',
        ],
        'claim_why_bullets' => [
            'headline' => "Keep your business information accurate and up to date\nReply to reviews and build stronger customer relationships\nHighlight key features and what makes your offering unique\nManage team access with role-based permissions",
            'subtext' => '',
        ],
        'claim_how' => [
            'headline' => 'How it works',
            'subtext' => 'Claiming your business profile is quick and straightforward.',
        ],
        'claim_how_step_1' => [
            'headline' => '1. Find your business',
            'subtext' => 'Search for your company or product on Localio.',
        ],
        'claim_how_step_2' => [
            'headline' => '2. Claim your profile',
            'subtext' => 'Verify and confirm your business information.',
        ],
        'claim_how_step_3' => [
            'headline' => '3. Get access',
            'subtext' => 'Manage your profile, respond to reviews, and engage with customers.',
        ],
        'claim_after' => [
            'headline' => 'What you can do after claiming',
            'subtext' => 'Get more from your Localio profile with powerful tools to grow and manage your business.',
        ],
        'claim_after_1' => [
            'headline' => 'Respond to reviews',
            'subtext' => 'Engage with customers, answer questions, and show you care.',
        ],
        'claim_after_2' => [
            'headline' => 'Update business info',
            'subtext' => 'Keep your details, features, and offerings current and accurate.',
        ],
        'claim_after_3' => [
            'headline' => 'Manage team access',
            'subtext' => 'Invite teammates and control permissions with role-based access.',
        ],
        'claim_after_4' => [
            'headline' => 'Build trust & credibility',
            'subtext' => 'Show customers your business is active, responsive, and reliable.',
        ],
    ];

    public const FEATURE_FIELDS = [
        'feature_h1' => [
            'label' => 'H1',
            'type' => 'single',
            'field1_label' => 'Feature H1 Headline',
            'description' => 'Main page title for Feature pages (e.g. Best [category_tc] with [feature_tc] [country2] [year]).',
        ],
        'header_intro' => [
            'label' => 'HEADER',
            'type' => 'combined',
            'field1_label' => 'Header Question (starts paragraph 2)',
            'field2_label' => 'Second Header Text (paragraph 2)',
            'description' => 'Combines individual feature intro with question and second overview paragraph.',
        ],
        'compare_top_rated' => [
            'label' => 'LISTING',
            'type' => 'combined',
            'field1_label' => 'Compare Top-Rated Headline (H2)',
            'field2_label' => 'Compare Top-Rated Subtext',
            'description' => 'Headline and subtext for the top-rated providers section on feature page.',
        ],
        'top_10' => [
            'label' => 'TOP 10',
            'type' => 'combined',
            'field1_label' => 'Top 10 Headline (H2)',
            'field2_label' => 'Top 10 Subtext',
            'description' => 'Headline and subtext for the Top 10 comparison table section on feature page.',
        ],
        'top_10_under_10' => [
            'label' => 'TOP 10 (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Top 10 Headline (H2)',
            'field2_label' => 'Top 10 Subtext',
            'description' => 'Headline and subtext for the Top 10 comparison table section on feature page when 1 or more businesses in the table have less than 10 Localio reviews.',
        ],
        'pros_cons' => [
            'label' => 'PROS & CONS',
            'type' => 'combined',
            'field1_label' => 'Pros and Cons Headline (H2)',
            'field2_label' => 'Pros and Cons Subtext',
            'description' => 'Headline and subtext for the community feedback section on feature page.',
        ],
        'pros_cons_under_10' => [
            'label' => 'PROS & CONS (< 10 REVIEWS)',
            'type' => 'combined',
            'field1_label' => 'Pros & Cons Headline (H2)',
            'field2_label' => 'Pros & Cons Subtext',
            'description' => 'Headline and subtext for the community feedback section on feature page when 1 or more businesses in the table have less than 10 Localio reviews.',
        ],
        'popular_comparisons' => [
            'label' => 'POPULAR COMP.',
            'type' => 'combined',
            'field1_label' => 'Popular Comparisons Headline (H2)',
            'field2_label' => 'Popular Comparisons Subtext',
            'description' => 'Headline and subtext for the popular side-by-side comparisons section on feature page.',
        ],
        'compare_tool' => [
            'label' => 'COMP. TOOL',
            'type' => 'combined',
            'field1_label' => 'Comparison Tool Headline (H2)',
            'field2_label' => 'Comparison Tool Subtext',
            'description' => 'Headline and subtext for interactive comparison tool box on feature page.',
        ],
        'explore_subcategories' => [
            'label' => 'CATEGORIES',
            'type' => 'combined',
            'field1_label' => 'Explore Subcategories Headline (H2)',
            'field2_label' => 'Explore Subcategories Subtext',
            'description' => 'Headline and subtext for explore subcategories/categories section on feature page.',
        ],
        'view_all_link' => [
            'label' => 'VIEW ALL LINK',
            'type' => 'single',
            'field1_label' => 'Link Text',
            'description' => 'Link text to view all category entities on feature pages (e.g. View all [entities1_lc]).',
        ],
    ];

    /**
     * Get or randomly assign & permanently lock a template for an entity.
     */
    /**
     * Determine the section_group based on entityType and fieldKey.
     */

    /**
     * Checks if a string contains any bracketed placeholder variables (e.g. [business], [entity1_lc]).
     */
    public static function templateHasVariables(?string $text): bool
    {
        if (empty($text)) {
            return false;
        }
        return (bool) preg_match('/\[[a-zA-Z0-9_]+\]/', $text);
    }

    /**
     * Returns the fully resolved English (US-EN) frontend text for any entity and field_key,
     * with all placeholder variables already replaced with real words.
     */
    public static function getResolvedEnglishSection(string $entityType, int $entityId, string $fieldKey, ?string $sectionGroup = null): array
    {
        $headline = '';
        $subtext = '';
        $rawHeadline = '';
        $rawSubtext = '';
        $template = null;
        $optionNumber = null;

        if ($entityType === 'category') {
            $cat = Category::find($entityId);
            if ($cat) {
                $resolved = self::resolveCategorySection($cat, $fieldKey, 1);
                $headline = $resolved['headline'] ?? '';
                $subtext = $resolved['subtext'] ?? '';
                $template = $resolved['template'] ?? null;
                $optionNumber = $resolved['option_number'] ?? null;
                $rawHeadline = $template?->headline ?? '';
                $rawSubtext = $template?->subtext ?? '';
            }
        } elseif ($entityType === 'feature') {
            $feat = Feature::with('category')->find($entityId);
            if ($feat) {
                $resolved = self::resolveFeatureSection($feat, $feat->category, $fieldKey, 1);
                $headline = $resolved['headline'] ?? '';
                $subtext = $resolved['subtext'] ?? '';
                $template = $resolved['template'] ?? null;
                $optionNumber = $resolved['option_number'] ?? null;
                $rawHeadline = $template?->headline ?? '';
                $rawSubtext = $template?->subtext ?? '';
            }
        } elseif ($entityType === 'business') {
            $biz = Business::with(['category', 'subCategories'])->find($entityId);
            if ($biz) {
                $resolved = self::resolveBusinessSection($biz, $fieldKey, 1);
                $headline = $resolved['headline'] ?? '';
                $subtext = $resolved['subtext'] ?? '';
                $template = $resolved['template'] ?? null;
                $optionNumber = $resolved['option_number'] ?? null;
                $rawHeadline = $template?->headline ?? '';
                $rawSubtext = $template?->subtext ?? '';
            }
        } elseif ($entityType === 'template') {
            $tmpl = ContentTemplate::where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->where('is_active', true)
                ->first();
            if ($tmpl) {
                $headline = self::cleanHeading($tmpl->headline);
                $subtext = $tmpl->subtext ?? '';
                $template = $tmpl;
                $optionNumber = $tmpl->option_number;
                $rawHeadline = $tmpl->headline ?? '';
                $rawSubtext = $tmpl->subtext ?? '';
            }
        }

        $hasVariables = self::templateHasVariables($rawHeadline) || self::templateHasVariables($rawSubtext);
        $sectionGroup = $sectionGroup ?: ($template?->section_group ?: self::determineSectionGroup($entityType, $fieldKey));
        $hash = EntitySectionTranslation::computeHash($headline, $subtext);

        return [
            'headline'      => $headline,
            'subtext'       => $subtext,
            'raw_headline'  => $rawHeadline,
            'raw_subtext'   => $rawSubtext,
            'has_variables' => $hasVariables,
            'hash'          => $hash,
            'template'      => $template,
            'option_number' => $optionNumber,
            'section_group' => $sectionGroup,
        ];
    }

    /**
     * Automatically syncs and detects changes in English frontend text for an entity and section.
     * If the English text changed (e.g. new template assigned or text edited), updates source_hash
     * and flags all existing translations as OUTDATED so they get re-queued.
     */
    public static function syncEntitySectionSource(string $entityType, int $entityId, string $fieldKey, ?string $sectionGroup = null): ?EntitySectionTranslation
    {
        $resolved = self::getResolvedEnglishSection($entityType, $entityId, $fieldKey, $sectionGroup);
        if (empty($resolved['headline']) && empty($resolved['subtext'])) {
            return null;
        }

        $newHash = $resolved['hash'];
        $secGroup = $resolved['section_group'] ?: 'general';

        // 1. Fetch or create the English reference row (lang_id = 1)
        $enRow = EntitySectionTranslation::firstOrNew([
            'entity_type' => $entityType,
            'entity_id'   => $entityId,
            'field_key'   => $fieldKey,
            'lang_id'     => 1,
        ]);

        $textChanged = ($enRow->exists && $enRow->source_hash !== $newHash);

        $enRow->section_group        = $secGroup;
        $enRow->source_headline      = $resolved['headline'];
        $enRow->source_subtext       = $resolved['subtext'];
        $enRow->source_hash          = $newHash;
        $enRow->translated_headline  = $resolved['headline'];
        $enRow->translated_subtext   = $resolved['subtext'];
        $enRow->status               = EntitySectionTranslation::STATUS_COMPLETED;
        $enRow->save();

        // 2. Flag any non-English row whose source_hash !== newHash as OUTDATED
        EntitySectionTranslation::where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('field_key', $fieldKey)
            ->where('lang_id', '>', 1)
            ->where(function ($q) use ($newHash) {
                $q->where('source_hash', '!=', $newHash)
                  ->orWhereNull('source_hash');
            })
            ->update([
                'source_headline' => $resolved['headline'],
                'source_subtext'  => $resolved['subtext'],
                'source_hash'     => $newHash,
                'status'          => EntitySectionTranslation::STATUS_OUTDATED,
            ]);

        return $enRow;
    }
    public static function determineSectionGroup(string $entityType, string $fieldKey, ?string $explicitSectionGroup = null): ?string
    {
        if ($explicitSectionGroup) {
            return $explicitSectionGroup;
        }

        if ($entityType === 'feature') {
            return 'features';
        }

        if ($entityType === 'business') {
            if (array_key_exists($fieldKey, self::BUSINESS_DISCUSSIONS_FIELDS)) {
                return 'business_discussions';
            }
            if (array_key_exists($fieldKey, self::BUSINESS_PROFILE_FIELDS)) {
                return 'business_profile';
            }
            if (array_key_exists($fieldKey, self::BUSINESS_ALTERNATIVES_FIELDS)) {
                return 'business_alternatives';
            }
            if (array_key_exists($fieldKey, self::BUSINESS_FAQS_FIELDS)) {
                return 'business_faqs';
            }
            if (array_key_exists($fieldKey, self::BUSINESS_COMPARE_FIELDS)) {
                return 'business_compare';
            }
            if (array_key_exists($fieldKey, self::BUSINESS_REVIEWS_FIELDS)) {
                return 'business_reviews';
            }
            if (array_key_exists($fieldKey, self::BUSINESS_PRICING_FIELDS)) {
                return 'business_pricing';
            }
        }

        if ($entityType === 'category') {
            if (array_key_exists($fieldKey, self::COMPARISON_FIELDS)) {
                return 'comparison';
            }
            if (array_key_exists($fieldKey, self::CATEGORY_DISCUSSIONS_FIELDS)) {
                return 'category_discussions';
            }
            if (array_key_exists($fieldKey, self::CATEGORY_FAQ_FIELDS)) {
                return 'category_faqs';
            }
            if (array_key_exists($fieldKey, self::CATEGORY_FIELDS)) {
                return 'category';
            }
        }

        return null;
    }

    /**
     * Retrieves the locked template assignment for frontend display.
     * If no assignment exists (never assigned, or previously assigned option was deleted):
     * Defaults to Option #1 for that section_group and field_key WITHOUT creating an assignment in DB.
     * This ensures backend continues to show "-" while frontend safely displays Option 1.
     */
    public static function getTemplateForResolution(string $entityType, int $entityId, string $fieldKey, int $langId = 1, ?string $sectionGroup = null): ?ContentTemplate
    {
        $sectionGroup = self::determineSectionGroup($entityType, $fieldKey, $sectionGroup);

        // 1. Check if a valid, active assignment exists in the database (with request-level preload)
        $cacheKey = "{$entityType}:{$entityId}:{$langId}";
        if (!isset(self::$entityAssignmentsCache[$cacheKey])) {
            self::$entityAssignmentsCache[$cacheKey] = ContentTemplateAssignment::where('entity_type', $entityType)
                ->where('entity_id', $entityId)
                ->where('lang_id', $langId)
                ->with('template')
                ->get()
                ->keyBy('field_key');
        }
        $assignment = self::$entityAssignmentsCache[$cacheKey]->get($fieldKey);

        // Fallback for business entity: if no assignment under 'business', check category assignment for business's primary category / subcategories
        if (!$assignment && $entityType === 'business') {
            // Resolve category precedence once per public request, across all section fields.
            $candidates = pageLookup("business-templates.$entityId.$langId", static function () use ($entityId, $langId) {
                $biz = Business::with('subCategories:id,parent_id')->find($entityId, ['id', 'category_id']);
                if (!$biz) {
                    return collect();
                }
                $ids = $biz->subCategories->where('parent_id', $biz->category_id)->pluck('id')
                    ->push($biz->category_id)->merge($biz->subCategories->pluck('id'))->filter()->unique();

                $byCategory = ContentTemplateAssignment::where('entity_type', 'category')
                    ->whereIn('entity_id', $ids)
                    ->where('lang_id', $langId)
                    ->with('template')
                    ->get()->groupBy('entity_id');

                return $ids->map(fn ($id) => $byCategory->get($id))->filter();
            });

            foreach ($candidates as $fields) {
                $candidate = $fields->firstWhere('field_key', $fieldKey);
                if ($candidate?->template?->is_active
                    && (!$sectionGroup || $candidate->template->section_group === $sectionGroup)) {
                    $assignment = $candidate;
                    break;
                }
            }
        }

        if ($assignment && $assignment->template && $assignment->template->is_active) {
            // Verify that the assigned template actually belongs to the required section_group
            if (!$sectionGroup || $assignment->template->section_group === $sectionGroup) {
                return $assignment->template;
            }
        }

        if (self::$categoryDefaults !== null && $entityType === 'category' && $langId === 1) {
            if (!array_key_exists($fieldKey, self::$categoryDefaults)) {
                self::$categoryDefaults[$fieldKey] = self::defaultTemplate($fieldKey, 1, $sectionGroup);
            }
            return self::$categoryDefaults[$fieldKey];
        }

        // Only the unassigned default is independent of the entity and visitor.
        if (!app()->bound('cache') || !app()->bound('request') || !request()->isMethod('GET')
            || request()->is('admin-dashboard/*')) {
            return self::defaultTemplate($fieldKey, $langId, $sectionGroup);
        }

        return PublicDataCache::editorial(
            'template:'.serialize([$fieldKey, $langId, $sectionGroup]), 120,
            fn () => self::defaultTemplate($fieldKey, $langId, $sectionGroup)
        );
    }

    private static function defaultTemplate(string $fieldKey, int $langId, ?string $sectionGroup): ?ContentTemplate
    {
        // 2. Default to Option #1 on frontend if not assigned or deleted
        // Note: We DO NOT persist this to ContentTemplateAssignment so backend continues to show "-"
        $query = ContentTemplate::where('field_key', $fieldKey)
            ->where('option_number', 1)
            ->where('lang_id', $langId)
            ->where('is_active', true);
        if ($sectionGroup) {
            $query->where('section_group', $sectionGroup);
        }
        $template = $query->first();

        // Fallback to lang_id = 1 if current language has no Option #1
        if (!$template && $langId !== 1) {
            $fallbackQuery = ContentTemplate::where('field_key', $fieldKey)
                ->where('option_number', 1)
                ->where('lang_id', 1)
                ->where('is_active', true);
            if ($sectionGroup) {
                $fallbackQuery->where('section_group', $sectionGroup);
            }
            $template = $fallbackQuery->first();
        }

        // If specifically option_number 1 doesn't exist, pick the lowest available option
        if (!$template) {
            $lowestQuery = ContentTemplate::where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('is_active', true)
                ->orderBy('option_number', 'asc');
            if ($sectionGroup) {
                $lowestQuery->where('section_group', $sectionGroup);
            }
            $template = $lowestQuery->first();

            if (!$template && $langId !== 1) {
                $lowestFallback = ContentTemplate::where('field_key', $fieldKey)
                    ->where('lang_id', 1)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc');
                if ($sectionGroup) {
                    $lowestFallback->where('section_group', $sectionGroup);
                }
                $template = $lowestFallback->first();
            }
        }

        return $template;
    }

    public static function getOrAssignTemplate(string $entityType, int $entityId, string $fieldKey, int $langId = 1, ?string $sectionGroup = null): ?ContentTemplate
    {
        $sectionGroup = self::determineSectionGroup($entityType, $fieldKey, $sectionGroup);

        // 1. Check if an assignment is already locked in DB
        $assignment = ContentTemplateAssignment::where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->where('lang_id', $langId)
            ->where('field_key', $fieldKey)
            ->with('template')
            ->first();

        if ($assignment && $assignment->template && $assignment->template->is_active) {
            if (!$sectionGroup || $assignment->template->section_group === $sectionGroup) {
                return $assignment->template;
            }
        }

        // 2. Fetch active templates for this field_key & lang_id (and section_group if known)
        $query = ContentTemplate::where('field_key', $fieldKey)
            ->where('lang_id', $langId)
            ->where('is_active', true);
        if ($sectionGroup) {
            $query->where('section_group', $sectionGroup);
        }
        $templates = $query->get();

        // Fallback to lang_id = 1 if current language has no templates yet
        if ($templates->isEmpty() && $langId !== 1) {
            $fallbackQuery = ContentTemplate::where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->where('is_active', true);
            if ($sectionGroup) {
                $fallbackQuery->where('section_group', $sectionGroup);
            }
            $templates = $fallbackQuery->get();
        }

        if ($templates->isEmpty()) {
            return null;
        }

        // 3. Select randomly and lock PERMANENTLY into database
        $chosen = $templates->random();

        ContentTemplateAssignment::updateOrCreate(
            [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'lang_id' => $langId,
                'field_key' => $fieldKey,
            ],
            [
                'template_id' => $chosen->id,
            ]
        );

        return $chosen;
    }

    /**
     * Assign missing templates for all categories and subcategories.
     */
    public static function assignMissingForCategories(int $langId = 1, ?string $sectionGroup = null): int
    {
        $allCategoryIds = Category::pluck('id');

        if ($sectionGroup === 'category_discussions') {
            $allFieldKeys = array_keys(self::CATEGORY_DISCUSSIONS_FIELDS);
        } elseif ($sectionGroup === 'category_faqs') {
            $allFieldKeys = array_keys(self::CATEGORY_FAQ_FIELDS);
        } elseif ($sectionGroup === 'category') {
            $allFieldKeys = array_keys(self::CATEGORY_FIELDS);
        } elseif ($sectionGroup === 'comparison') {
            $allFieldKeys = array_keys(self::COMPARISON_FIELDS);
        } else {
            $allFieldKeys = array_merge(
                array_keys(self::CATEGORY_FIELDS),
                array_keys(self::CATEGORY_FAQ_FIELDS),
                array_keys(self::CATEGORY_DISCUSSIONS_FIELDS),
                array_keys(self::COMPARISON_FIELDS)
            );
        }

        $assignedCount = 0;
        foreach ($allCategoryIds as $catId) {
            foreach ($allFieldKeys as $fieldKey) {
                $exists = ContentTemplateAssignment::where('entity_type', 'category')
                    ->where('entity_id', $catId)
                    ->where('lang_id', $langId)
                    ->where('field_key', $fieldKey)
                    ->exists();

                if (!$exists) {
                    $template = self::getOrAssignTemplate('category', $catId, $fieldKey, $langId, $sectionGroup);
                    if ($template) {
                        $assignedCount++;
                    }
                }
            }
        }

        return $assignedCount;
    }

    /**
     * Assign missing templates for all businesses.
     */
    public static function assignMissingForBusinesses(int $langId = 1, ?string $sectionGroup = null): int
    {
        $allBusinessIds = \App\Models\Business::pluck('id');

        if ($sectionGroup === 'business_profile') {
            $allFieldKeys = array_keys(self::BUSINESS_PROFILE_FIELDS);
        } elseif ($sectionGroup === 'business_alternatives') {
            $allFieldKeys = array_keys(self::BUSINESS_ALTERNATIVES_FIELDS);
        } elseif ($sectionGroup === 'business_faqs') {
            $allFieldKeys = array_keys(self::BUSINESS_FAQS_FIELDS);
        } elseif ($sectionGroup === 'business_compare') {
            $allFieldKeys = array_keys(self::BUSINESS_COMPARE_FIELDS);
        } elseif ($sectionGroup === 'business_reviews') {
            $allFieldKeys = array_keys(self::BUSINESS_REVIEWS_FIELDS);
        } elseif ($sectionGroup === 'business_discussions') {
            $allFieldKeys = array_keys(self::BUSINESS_DISCUSSIONS_FIELDS);
        } elseif ($sectionGroup === 'business_pricing') {
            $allFieldKeys = array_keys(self::BUSINESS_PRICING_FIELDS);
        } else {
            $allFieldKeys = array_merge(
                array_keys(self::BUSINESS_PROFILE_FIELDS),
                array_keys(self::BUSINESS_ALTERNATIVES_FIELDS),
                array_keys(self::BUSINESS_FAQS_FIELDS),
                array_keys(self::BUSINESS_COMPARE_FIELDS),
                array_keys(self::BUSINESS_REVIEWS_FIELDS),
                array_keys(self::BUSINESS_DISCUSSIONS_FIELDS),
                array_keys(self::BUSINESS_PRICING_FIELDS)
            );
        }

        $assignedCount = 0;
        foreach ($allBusinessIds as $bizId) {
            foreach ($allFieldKeys as $fieldKey) {
                $exists = ContentTemplateAssignment::where('entity_type', 'business')
                    ->where('entity_id', $bizId)
                    ->where('lang_id', $langId)
                    ->where('field_key', $fieldKey)
                    ->exists();

                if (!$exists) {
                    $template = self::getOrAssignTemplate('business', $bizId, $fieldKey, $langId, $sectionGroup);
                    if ($template) {
                        $assignedCount++;
                    }
                }
            }
        }

        return $assignedCount;
    }

    /**
     * Assign missing templates for all features.
     */
    public static function assignMissingForFeatures(int $langId = 1): int
    {
        $allFieldKeys = array_keys(self::FEATURE_FIELDS);
        $totalAssigned = 0;
        $now = now();

        foreach ($allFieldKeys as $fieldKey) {
            $templates = ContentTemplate::where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('is_active', true)
                ->where('section_group', 'features')
                ->pluck('id')
                ->toArray();

            if (empty($templates) && $langId !== 1) {
                $templates = ContentTemplate::where('field_key', $fieldKey)
                    ->where('lang_id', 1)
                    ->where('is_active', true)
                    ->where('section_group', 'features')
                    ->pluck('id')
                    ->toArray();
            }

            if (empty($templates)) {
                continue;
            }

            $missingIds = DB::table('features as f')
                ->leftJoin('content_template_assignments as a', function ($join) use ($fieldKey, $langId) {
                    $join->on('a.entity_id', '=', 'f.id')
                         ->where('a.entity_type', '=', 'feature')
                         ->where('a.lang_id', '=', $langId)
                         ->where('a.field_key', '=', $fieldKey);
                })
                ->whereNull('a.id')
                ->pluck('f.id')
                ->toArray();

            if (empty($missingIds)) {
                continue;
            }

            $chunks = array_chunk($missingIds, 1000);
            foreach ($chunks as $chunk) {
                $batch = [];
                foreach ($chunk as $featId) {
                    $chosenTemplateId = $templates[array_rand($templates)];
                    $batch[] = [
                        'entity_type' => 'feature',
                        'entity_id'   => $featId,
                        'lang_id'     => $langId,
                        'field_key'   => $fieldKey,
                        'template_id' => $chosenTemplateId,
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ];
                }
                DB::table('content_template_assignments')->insert($batch);
                $totalAssigned += count($batch);
            }
        }

        return $totalAssigned;
    }

    /**
     * Manually assign/lock a specific template to an entity.
     */
    public static function manuallyAssignTemplate(string $entityType, int $entityId, string $fieldKey, int $templateId, int $langId = 1): ContentTemplateAssignment
    {
        unset(self::$entityAssignmentsCache["{$entityType}:{$entityId}:{$langId}"]);

        $assignment = ContentTemplateAssignment::updateOrCreate(
            [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'lang_id' => $langId,
                'field_key' => $fieldKey,
            ],
            [
                'template_id' => $templateId,
            ]
        );

        // Detect text change and flag outdated translations if source hash changed
        try {
            self::syncEntitySectionSource($entityType, $entityId, $fieldKey);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Failed to sync entity section source on assignment: " . $e->getMessage());
        }

        return $assignment;
    }

    /**
     * Replace all dynamic placeholders using category entity values.
     */
    /**
     * Safely resolve CategoryTranslation for a category and language.
     */
    /**
     * Ensure templates exist for a given section group and language.
     * If the language has 0 templates for this section, clones the base templates from lang_id = 1.
     */

    public static function getCriteriaRanges(): array
    {
        $tExcellent = floatval(static_text('rating_threshold_excellent') ?: 4.5);
        $tGreat = floatval(static_text('rating_threshold_great') ?: 4.0);
        $tGood = floatval(static_text('rating_threshold_good') ?: 3.0);
        $tSatisfactory = floatval(static_text('rating_threshold_satisfactory') ?: 2.0);
        $tPoor = floatval(static_text('rating_threshold_poor') ?: 1.0);

        return [
            '1' => [
                'min' => $tPoor,
                'max' => round($tSatisfactory - 0.1, 1),
                'label' => sprintf('Rating %.1f - %.1f', $tPoor, $tSatisfactory - 0.1),
            ],
            '2' => [
                'min' => $tSatisfactory,
                'max' => round($tGood - 0.1, 1),
                'label' => sprintf('Rating %.1f - %.1f', $tSatisfactory, $tGood - 0.1),
            ],
            '3' => [
                'min' => $tGood,
                'max' => round($tGreat - 0.1, 1),
                'label' => sprintf('Rating %.1f - %.1f', $tGood, $tGreat - 0.1),
            ],
            '4' => [
                'min' => $tGreat,
                'max' => round($tExcellent - 0.1, 1),
                'label' => sprintf('Rating %.1f - %.1f', $tGreat, $tExcellent - 0.1),
            ],
            '5' => [
                'min' => $tExcellent,
                'max' => 5.0,
                'label' => sprintf('Rating %.1f - 5.0', $tExcellent),
            ],
        ];
    }

    public static function getCriteriaRangeKeyForRating(float $score): string
    {
        $ranges = self::getCriteriaRanges();
        if ($score >= $ranges['5']['min']) {
            return '5';
        }
        if ($score >= $ranges['4']['min']) {
            return '4';
        }
        if ($score >= $ranges['3']['min']) {
            return '3';
        }
        if ($score >= $ranges['2']['min']) {
            return '2';
        }
        return '1';
    }

    public static function getCriteriaFields(int $criteriaId = null): array
    {
        $fields = [];
        $ranges = self::getCriteriaRanges();

        if ($criteriaId) {
            $criteria = \App\Models\DefaultRatingCriteria::find($criteriaId);
            $isFeatures = ($criteria && $criteria->key === 'features') || $criteriaId == 1;

            if ($isFeatures) {
                $fields["criteria_{$criteriaId}_under_10"] = [
                    'label' => 'Less than 10 reviews',
                    'type' => 'rich',
                    'field1_label' => 'Template text',
                    'description' => 'Template text shown for features when a business has less than 10 approved reviews',
                ];
            }

            foreach ($ranges as $rKey => $rData) {
                $rLabel = $rData['label'];
                $fields["criteria_{$criteriaId}_range_{$rKey}"] = [
                    'label' => $rLabel,
                    'type' => 'combined',
                    'field1_label' => 'Upper text',
                    'field2_label' => 'Lower text',
                    'description' => "Template for {$rLabel}",
                ];
            }
        }
        return $fields;
    }

    public static function copyCriteriaTemplates(string $fromSectionGroup, string $toSectionGroup, int $langId): int
    {
        $sourceTemplates = ContentTemplate::where('section_group', $fromSectionGroup)
            ->where('lang_id', $langId)
            ->get();

        if ($sourceTemplates->isEmpty() && $langId !== 1) {
            $sourceTemplates = ContentTemplate::where('section_group', $fromSectionGroup)
                ->where('lang_id', 1)
                ->get();
        }

        $copiedCount = 0;
        foreach ($sourceTemplates as $src) {
            ContentTemplate::create([
                'section_group' => $toSectionGroup,
                'field_key'     => $src->field_key,
                'option_number' => $src->option_number,
                'headline'      => $src->headline,
                'subtext'       => $src->subtext,
                'is_active'     => $src->is_active,
                'lang_id'       => $langId,
            ]);
            $copiedCount++;
        }

        return $copiedCount;
    }

    /**
     * Seeds default category template options for FAQ and Discussions if missing.
     */
    public static function seedDefaultCategoryOptionsIfMissing(): void
    {
        $defaults = [
            'top_10_under_10' => [
                1 => [
                    'headline' => 'Top 10 [entities2_lc] compared',
                    'subtext' => '<p>Use the Top 10 table to compare early ratings, core features, and starting pricing across top [entities1_lc].</p>',
                ],
                2 => [
                    'headline' => 'Compare Top 10 [category_tc] Alternatives',
                    'subtext' => '<p>Evaluate the top 10 [entities1_lc] side by side across user ratings, standout features, and verified pricing to find the best match for your requirements.</p>',
                ],
                3 => [
                    'headline' => '10 Leading [entities1_cap] Side by Side',
                    'subtext' => '<p>Browse our ranked comparison of top 10 [entities1_lc], assessing key capabilities, customer recommendations, and cost-effectiveness.</p>',
                ],
            ],
            'pros_cons_under_10' => [
                1 => [
                    'headline' => 'Pros & cons from public sources',
                    'subtext' => '<p>These strengths and drawbacks are gathered from publicly available sources across the web, as one or more businesses currently have fewer than 10 published Localio reviews.</p>',
                ],
                2 => [
                    'headline' => 'Key pros & cons from public feedback',
                    'subtext' => '<p>Based on public feedback and web sources, here are the most frequently highlighted advantages and potential drawbacks for [category_lc] providers.</p>',
                ],
                3 => [
                    'headline' => 'Summary of pros & cons from public sources',
                    'subtext' => '<p>Compiled from publicly available online feedback and reviews to highlight recurring strengths and limitations across [entities1_lc].</p>',
                ],
                4 => [
                    'headline' => 'Pros & cons from web sources',
                    'subtext' => '<p>A curated overview of recurring pros and cons gathered from public web sources while community reviews grow.</p>',
                ],
            ],
            'category_page_faqs' => [
                1 => [
                    'headline' => 'Frequently asked questions',
                    'subtext' => 'Common questions and answers about [category_lc] solutions and comparison criteria.',
                ],
                2 => [
                    'headline' => 'Frequently Asked Questions About [category_cap]',
                    'subtext' => 'Find answers to common questions about choosing and comparing [entities1_lc].',
                ],
                3 => [
                    'headline' => '[category_cap] FAQs',
                    'subtext' => 'Everything you need to know about [category_lc] features, pricing, and provider comparisons.',
                ],
                4 => [
                    'headline' => 'Questions & Answers on [category_cap]',
                    'subtext' => 'Key insights and answers to frequent questions regarding [entities1_lc] on Localio.',
                ],
            ],
            'category_faq_search' => [
                1 => [
                    'headline' => 'Search [category_lc] FAQs...',
                    'subtext' => null,
                ],
                2 => [
                    'headline' => 'Search [category_cap] FAQs...',
                    'subtext' => null,
                ],
                3 => [
                    'headline' => 'Search FAQs for [category_lc]...',
                    'subtext' => null,
                ],
                4 => [
                    'headline' => 'Search [entities1_lc] FAQs...',
                    'subtext' => null,
                ],
            ],
            'category_page_discussions' => [
                1 => [
                    'headline' => '[category_cap] discussions ([count])',
                    'subtext' => 'Explore questions, experiences, and opinions shared by Localio users.',
                ],
                2 => [
                    'headline' => 'Join the [category_lc] discussion ([count])',
                    'subtext' => 'Ask questions, share advice, and connect with other users exploring [entities1_lc].',
                ],
                3 => [
                    'headline' => 'Community discussions on [category_cap] ([count])',
                    'subtext' => 'Discover real experiences, troubleshooting tips, and user opinions about [entities1_lc].',
                ],
                4 => [
                    'headline' => '[category_tc] Community Discussions ([count])',
                    'subtext' => 'Explore community feedback, questions, and insights from verified Localio members.',
                ],
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'category')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $optData) {
                    ContentTemplate::create([
                        'section_group' => 'category',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $optData['headline'],
                        'subtext'       => $optData['subtext'],
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    /**
     * Seeds default category FAQ template options if missing.
     */
    public static function seedDefaultCategoryFaqOptionsIfMissing(): void
    {
        $defaults = [
            'faq_search_headline' => [
                1 => 'Search [category_cap] FAQs',
                2 => 'Search [category_tc] Questions & Answers',
                3 => 'Find Answers in [category_cap] FAQs',
                4 => 'Quick Search: [category_cap] FAQs',
            ],
            'faq_search_placeholder' => [
                1 => 'Search questions...',
                2 => 'Search FAQs for [category_lc]...',
                3 => 'Search questions about [category_lc]...',
                4 => 'Type a question or topic...',
            ],
            'faq_accordion_headline' => [
                1 => 'Frequently asked questions',
                2 => 'Frequently Asked Questions About [category_cap]',
                3 => '[category_cap] FAQs & Answers',
                4 => 'Common Questions About [category_tc]',
            ],
            'faq_page_discussions' => [
                1 => [
                    'headline' => '[category_cap] discussions ([count])',
                    'subtext' => 'Explore questions, experiences, and opinions shared by Localio users.',
                ],
                2 => [
                    'headline' => 'Join the [category_lc] discussion ([count])',
                    'subtext' => 'Ask questions, share advice, and connect with other users exploring [entities1_lc].',
                ],
                3 => [
                    'headline' => 'Community discussions on [category_cap] ([count])',
                    'subtext' => 'Discover real experiences, troubleshooting tips, and user opinions about [entities1_lc].',
                ],
                4 => [
                    'headline' => '[category_tc] Community Discussions ([count])',
                    'subtext' => 'Explore community feedback, questions, and insights from verified Localio members.',
                ],
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'category_faqs')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;
                    ContentTemplate::create([
                        'section_group' => 'category_faqs',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    /**
     * Seeds default Business Profile template options for reviews and discussions if missing.
     */
    /**
     * Seeds default Category Discussions template options if missing.
     */
    public static function seedDefaultCategoryDiscussionsOptionsIfMissing(): void
    {
        $defaults = [
            'category_discussions_prompt_placeholder' => [
                1 => 'Ask a question or share something about [category_cap]',
                2 => 'Have a question about [category_cap]? Ask the community',
                3 => 'Share your thoughts or ask a question about [category_cap]',
                4 => 'Start a conversation or ask about [category_cap]...',
            ],
            'category_discussions_empty_headline' => [
                1 => 'No discussions about [category_cap].',
                2 => 'There are no discussions about [category_cap] yet.',
                3 => 'No questions or discussions for [category_cap] yet.',
                4 => 'Be the first to discuss [category_cap].',
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'category_discussions')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $headlineText) {
                    ContentTemplate::create([
                        'section_group' => 'category_discussions',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => null,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    /**
     * Seeds default Business Discussions template options if missing.
     */
    public static function seedDefaultBusinessDiscussionsOptionsIfMissing(): void
    {
        $defaults = [
            'discussions_prompt_placeholder' => [
                1 => 'Ask a question or share something about [business]',
                2 => 'Have a question about [business]? Ask the community',
                3 => 'Share your thoughts or ask a question about [business]',
                4 => 'Start a conversation or ask about [business]...',
            ],
            'discussions_empty_headline' => [
                1 => 'No discussions about [business].',
                2 => 'There are no discussions about [business] yet.',
                3 => 'No questions or discussions for [business] yet.',
                4 => 'Be the first to discuss [business].',
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'business_discussions')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $headlineText) {
                    ContentTemplate::create([
                        'section_group' => 'business_discussions',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => null,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    
    public static function seedDefaultBusinessAlternativesOptionsIfMissing(): void
    {
        $defaults = [
            'alternatives_h1' => [
                1 => 'Best [business] Alternatives & Competitors for the [country2] ([year])',
                2 => 'Top alternatives for [category_lc]',
                3 => 'Best [business] alternatives & competitors',
                4 => 'Top 10 [business] alternatives for [year]',
            ],
            'alternatives_subtext' => [
                1 => [
                    'headline' => 'Looking for alternatives to [business]? Compare top-rated competitors and alternatives to find the [entity1_lc] that best matches your needs.',
                    'subtext' => '<p>Looking for alternatives to [business]? Compare top-rated competitors and alternatives to find the [entity1_lc] that best matches your needs.</p>',
                ],
                2 => [
                    'headline' => 'Compare the top competitors and alternatives to [business] side-by-side.',
                    'subtext' => '<p>Compare the top competitors and alternatives to [business] side-by-side.</p>',
                ],
            ],
            'compare_alternatives' => [
                1 => [
                    'headline' => 'Compare [business] alternatives',
                    'subtext' => '<p>Compare top alternatives side-by-side to find the right fit for your business.</p>',
                ],
                2 => [
                    'headline' => 'Compare top-rated [business] competitors',
                    'subtext' => '<p>Detailed side-by-side comparison of features, pricing, and ratings.</p>',
                ],
            ],
            'compare_alternatives_under_10' => [
                1 => [
                    'headline' => 'Compare [business] alternatives',
                    'subtext' => '<p>Compare top alternatives side-by-side to find the right fit for your business.</p>',
                ],
                2 => [
                    'headline' => 'Top 10 [business] alternatives & competitors',
                    'subtext' => '<p>Detailed side-by-side comparison of features, pricing, and ratings.</p>',
                ],
                3 => [
                    'headline' => 'Best [business] alternatives compared',
                    'subtext' => '<p>Compare key features, pricing, and early ratings across top alternatives.</p>',
                ],
                4 => [
                    'headline' => 'Top alternatives to [business]',
                    'subtext' => '<p>Side-by-side comparison of leading options and competitors.</p>',
                ],
            ],
            'community_says' => [
                1 => [
                    'headline' => 'What the Localio community says',
                    'subtext' => '<p>Most mentioned pros and cons shared by real users.</p>',
                ],
                2 => [
                    'headline' => 'What users say about [business] alternatives',
                    'subtext' => '<p>Real feedback, top pros, and common cons from verified community reviewers.</p>',
                ],
            ],
            'community_says_under_10' => [
                1 => [
                    'headline' => 'Pros & cons from public sources',
                    'subtext' => '<p>These strengths and drawbacks are gathered from publicly available sources across the web, as one or more businesses currently have fewer than 10 published Localio reviews.</p>',
                ],
                2 => [
                    'headline' => 'Key pros & cons from public feedback',
                    'subtext' => '<p>Based on public feedback and web sources, here are the most frequently highlighted advantages and potential drawbacks.</p>',
                ],
                3 => [
                    'headline' => 'Summary of pros & cons from public sources',
                    'subtext' => '<p>Compiled from publicly available online feedback and reviews to highlight recurring strengths and limitations.</p>',
                ],
                4 => [
                    'headline' => 'Pros & cons from web sources',
                    'subtext' => '<p>A curated overview of recurring pros and cons gathered from public web sources while community reviews grow.</p>',
                ],
            ],
            'all_alternatives' => [
                1 => [
                    'headline' => 'All [business] alternatives',
                    'subtext' => '<p>Explore all available alternatives and filter by rating, price, and features.</p>',
                ],
                2 => [
                    'headline' => 'Browse all [business] competitors & alternatives',
                    'subtext' => '<p>Complete list of competitors to help you make an informed choice.</p>',
                ],
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'business_alternatives')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;
                    ContentTemplate::create([
                        'section_group' => 'business_alternatives',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    public static function seedDefaultBusinessProfileOptionsIfMissing(): void
    {
        $defaults = [
            'profile_pros_cons' => [
                1 => [
                    'headline' => 'Pros & cons users mention most',
                    'subtext' => '<p>See the strengths and drawbacks Localio users mention most often in their reviews. We group the recurring pros and cons in one place to show what users love and what could be improved.</p>',
                ],
                2 => [
                    'headline' => 'Pros & cons users mention most',
                    'subtext' => '<p>These are the strengths and drawbacks mentioned most often in Localio user reviews. We bring the recurring pros and cons together to show what stands out.</p>',
                ],
                3 => [
                    'headline' => 'Pros & cons users mention most',
                    'subtext' => '<p>The strengths and drawbacks that appear most often in Localio user reviews. We group the recurring pros and cons so you can quickly see what users mention most.</p>',
                ],
                4 => [
                    'headline' => 'Pros & cons users mention most',
                    'subtext' => '<p>The strengths and drawbacks mentioned most often about [business], based on Localio user reviews. We bring the recurring pros and cons together in one place.</p>',
                ],
            ],
            'profile_pros_cons_under_10' => [
                1 => [
                    'headline' => 'Pros & cons from public sources',
                    'subtext' => '<p>These strengths and drawbacks are gathered from publicly available sources across the web, as this business currently has fewer than 10 published community reviews.</p>',
                ],
                2 => [
                    'headline' => 'Key pros & cons from public feedback',
                    'subtext' => '<p>Based on public feedback and web sources, here are the most frequently highlighted advantages and potential drawbacks of [business].</p>',
                ],
                3 => [
                    'headline' => 'Summary of pros & cons from public sources',
                    'subtext' => '<p>Compiled from publicly available online feedback and reviews to highlight the recurring strengths and limitations of [business].</p>',
                ],
                4 => [
                    'headline' => 'Pros & cons from web sources',
                    'subtext' => '<p>A curated overview of recurring pros and cons gathered from public web sources to help you evaluate [business] while community reviews grow.</p>',
                ],
            ],
            'profile_pros_only' => [
                1 => [
                    'headline' => 'Pros users mention most',
                    'subtext' => '<p>See the strengths Localio users mention most often about [business]. We bring the recurring pros together in one place to show what stands out most.</p>',
                ],
                2 => [
                    'headline' => 'Top strengths of [business]',
                    'subtext' => '<p>These are the strengths mentioned most often about [business]. We group the recurring pros together so you can quickly see what users appreciate most.</p>',
                ],
                3 => [
                    'headline' => 'What users like most about [business]',
                    'subtext' => '<p>The recurring pros highlighted most often for [business], brought together in one place to show its key strengths.</p>',
                ],
                4 => [
                    'headline' => 'Key pros mentioned for [business]',
                    'subtext' => '<p>A summary of the recurring strengths mentioned most often about [business] to help you see what stands out.</p>',
                ],
            ],
            'profile_review_prompt' => [
                1 => [
                    'headline' => 'Would you recommend [business] to others?',
                    'subtext' => '<p>Share your experience with others.</p>',
                ],
                2 => [
                    'headline' => 'Have you used [business]?',
                    'subtext' => '<p>Share your experience with others.</p>',
                ],
                3 => [
                    'headline' => 'How was your experience with [business]?',
                    'subtext' => '<p>Share your experience with others.</p>',
                ],
                4 => [
                    'headline' => 'Would you suggest [business] to a friend or colleague?',
                    'subtext' => '<p>Share your experience with others.</p>',
                ],
            ],
            'profile_alternatives' => [
                1 => [
                    'headline' => '[business] Alternatives & Competitors',
                    'subtext' => '<p>Based on other buyer\'s searches, these are the products that could be a good fit for you.</p>',
                ],
                2 => [
                    'headline' => 'Best Alternatives to [business]',
                    'subtext' => '<p>Explore top-rated competitors and alternative solutions that match your business needs.</p>',
                ],
                3 => [
                    'headline' => '[business] Competitors & Similar Software',
                    'subtext' => '<p>Compare popular alternatives to [business] based on verified reviews and features.</p>',
                ],
            ],
            'profile_faqs' => [
                1 => [
                    'headline' => 'Frequently asked questions',
                    'subtext' => '<p>Everything you need to know about [business] and its services.</p>',
                ],
                2 => [
                    'headline' => 'Frequently Asked Questions About [business]',
                    'subtext' => '<p>Find quick answers to common questions about [business] features, pricing, and support.</p>',
                ],
                3 => [
                    'headline' => '[business] FAQs & Common Questions',
                    'subtext' => '<p>Got questions about [business]? Explore answers to the most frequently asked questions.</p>',
                ],
            ],
            'profile_what_offers' => [
                1 => 'What [business] offers',
                2 => 'What does [business] offer?',
            ],
            'profile_service_guide' => [
                1 => [
                    'headline' => 'Which [business] service fits your needs?',
                    'subtext' => '<p>Compare the core services and solutions offered by [business] to find the option that best matches your goals.</p>',
                ],
                2 => [
                    'headline' => 'Find the right [business] service for your needs',
                    'subtext' => '<p>Explore available [business] service plans and features designed for different project requirements and skill levels.</p>',
                ],
                3 => [
                    'headline' => 'Which [business] solution is right for you?',
                    'subtext' => '<p>Review key services from [business] to select the ideal tier and infrastructure for your setup.</p>',
                ],
            ],
            'profile_detailed_services' => [
                1 => [
                    'headline' => 'Detailed services',
                    'subtext' => '<p>In-depth breakdown of features, specifications, and tools included with [business] services.</p>',
                ],
                2 => [
                    'headline' => '[business] detailed services',
                    'subtext' => '<p>Comprehensive overview of key capabilities and architecture supported by [business].</p>',
                ],
                3 => [
                    'headline' => 'Detailed services & features',
                    'subtext' => '<p>A closer look at the advanced functionality, performance features, and options available from [business].</p>',
                ],
            ],
            'profile_reviews' => [
                1 => [
                    'headline' => '[business] user reviews ([count])',
                    'subtext' => '<p>Explore verified ratings, pros & cons, and detailed customer experiences for [business].</p>',
                ],
                2 => [
                    'headline' => 'Customer reviews for [business] ([count])',
                    'subtext' => '<p>Read honest feedback and performance ratings submitted by verified [business] users.</p>',
                ],
                3 => [
                    'headline' => '[business] reviews & ratings ([count])',
                    'subtext' => '<p>See what real users have to say about [business] features, pricing, and reliability.</p>',
                ],
                4 => [
                    'headline' => 'Verified [business] user reviews ([count])',
                    'subtext' => '<p>Comprehensive evaluations and feedback shared by community members using [business].</p>',
                ],
            ],
            'profile_discussions' => [
                1 => [
                    'headline' => '[business] Discussions ([count])',
                    'subtext' => '<p>Join the conversation, ask questions, and share experiences about [business].</p>',
                ],
                2 => [
                    'headline' => 'Community discussions on [business] ([count])',
                    'subtext' => '<p>Connect with other users to discuss troubleshooting, features, and tips for [business].</p>',
                ],
                3 => [
                    'headline' => '[business] Community questions & opinions ([count])',
                    'subtext' => '<p>Explore questions, experiences, and opinions shared by Localio members.</p>',
                ],
                4 => [
                    'headline' => 'Ask & discuss: [business] ([count])',
                    'subtext' => '<p>Have a question about [business]? Ask the community or share your advice.</p>',
                ],
            ],
            'profile_discussions_prompt_placeholder' => [
                1 => 'Ask a question or share something about [business]...',
                2 => 'Have a question about [business]? Ask the community...',
                3 => 'Share your thoughts or ask a question about [business]...',
                4 => 'Start a conversation or ask about [business]...',
            ],
            'profile_discussions_empty_headline' => [
                1 => 'No discussions about [business] yet.',
                2 => 'No discussions about [business].',
                3 => 'There are no discussions about [business] yet.',
                4 => 'Be the first to discuss [business].',
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'business_profile')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;
                    ContentTemplate::create([
                        'section_group' => 'business_profile',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    public static function seedDefaultBusinessFaqOptionsIfMissing(): void
    {
        $defaults = [
            'faq_search_placeholder' => [
                1 => 'Search questions...',
                2 => 'Search FAQs for [business]...',
                3 => 'Search questions about [business]...',
                4 => 'Type your question here...',
            ],
            'faq_accordion_headline' => [
                1 => 'Frequently asked questions about [business]',
                2 => 'Frequently asked questions',
                3 => '[business] FAQs & answers',
                4 => 'Common questions about [business]',
            ],
            'faq_ask_community' => [
                1 => [
                    'headline' => "Didn't find your answer?",
                    'subtext'  => '<p>Ask other Localio users about [business].</p>',
                ],
                2 => [
                    'headline' => 'Still have questions about [business]?',
                    'subtext'  => '<p>Ask other Localio members and get answers from the community.</p>',
                ],
                3 => [
                    'headline' => 'Have a question not answered here?',
                    'subtext'  => '<p>Connect with other Localio users and ask about [business].</p>',
                ],
                4 => [
                    'headline' => 'Need more information about [business]?',
                    'subtext'  => '<p>Ask other users in the community to share their experience.</p>',
                ],
            ],
            'faq_explore' => [
                1 => [
                    'headline' => 'Explore more [category_lc] FAQs',
                    'subtext'  => '<p>Looking into a more specific [category_lc] type? Open the FAQ pages for related [category_lc] categories and continue directly with questions and answers for that category.</p>',
                ],
                2 => [
                    'headline' => 'Browse related [category_cap] FAQs',
                    'subtext'  => '<p>Browse specialized categories to find the exact tools and solutions for your requirements.</p>',
                ],
                3 => [
                    'headline' => 'More [category_cap] categories & FAQs',
                    'subtext'  => '<p>Discover FAQ guides across related [category_lc] niches and topics.</p>',
                ],
                4 => [
                    'headline' => 'Explore other [category_cap] categories',
                    'subtext'  => '<p>Find questions and answers for specialized [category_lc] tools and services.</p>',
                ],
            ],
            'faq_page_discussions' => [
                1 => [
                    'headline' => '[business] Community questions & opinions ([count])',
                    'subtext'  => '<p>Explore questions, experiences, and opinions shared by Localio members.</p>',
                ],
                2 => [
                    'headline' => '[business] Discussions ([count])',
                    'subtext'  => '<p>Join the conversation, ask questions, and share experiences about [business].</p>',
                ],
                3 => [
                    'headline' => 'Community discussions on [business] ([count])',
                    'subtext'  => '<p>Connect with other users to discuss troubleshooting, features, and tips for [business].</p>',
                ],
                4 => [
                    'headline' => 'Ask & discuss: [business] ([count])',
                    'subtext'  => '<p>Have a question about [business]? Ask the community or share your advice.</p>',
                ],
            ],
            'faq_discussions_prompt_placeholder' => [
                1 => 'Ask a question or share something about [business]...',
                2 => 'Have a question about [business]? Ask the community...',
                3 => 'Share your thoughts or ask a question about [business]...',
                4 => 'Start a conversation or ask about [business]...',
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'business_faqs')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;
                    ContentTemplate::create([
                        'section_group' => 'business_faqs',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    public static function seedDefaultBusinessCompareOptionsIfMissing(): void
    {
        $defaults = [
            'compare_h1' => [
                1 => 'Compare [business]',
                2 => '[business] Comparisons & Alternatives',
                3 => 'Compare [business] with competitors',
                4 => 'How [business] compares to other providers',
            ],
            'compare_subtext' => [
                1 => [
                    'headline' => 'Comparing [business] with other options? Explore popular comparisons across ratings, features, pros & cons, user reviews, and other important details. See where the leading [entities1_lc] differ and what stands out about each option. Create your own comparison to explore the differences that matter most to you.',
                    'subtext'  => '<p>Comparing [business] with other options? Explore popular comparisons across ratings, features, pros & cons, user reviews, and other important details. See where the leading [entities1_lc] differ and what stands out about each option. Create your own comparison to explore the differences that matter most to you.</p>',
                ],
                2 => [
                    'headline' => 'Want to see how [business] compares with other [entities1_lc]? Explore ratings, features, pros & cons, user reviews, and key details across popular comparisons. Discover where the options differ and which strengths stand out. Build your own comparison and take a closer look at the options you are considering.',
                    'subtext'  => '<p>Want to see how [business] compares with other [entities1_lc]? Explore ratings, features, pros & cons, user reviews, and key details across popular comparisons. Discover where the options differ and which strengths stand out. Build your own comparison and take a closer look at the options you are considering.</p>',
                ],
                3 => [
                    'headline' => 'Looking to compare [business] with another [entity1_lc]? Browse popular comparisons and explore differences across ratings, features, pros & cons, and user reviews. See what sets each option apart before exploring the details further. Create a comparison and focus on what matters most for your search.',
                    'subtext'  => '<p>Looking to compare [business] with another [entity1_lc]? Browse popular comparisons and explore differences across ratings, features, pros & cons, and user reviews. See what sets each option apart before exploring the details further. Create a comparison and focus on what matters most for your search.</p>',
                ],
                4 => [
                    'headline' => 'Explore how [business] compares with other leading [entities1_lc]. Popular comparisons bring together ratings, features, pros & cons, user reviews, and other useful details. See the differences between the options and discover what stands out about each one. Create your own comparison to explore the choices that interest you most.',
                    'subtext'  => '<p>Explore how [business] compares with other leading [entities1_lc]. Popular comparisons bring together ratings, features, pros & cons, user reviews, and other useful details. See the differences between the options and discover what stands out about each one. Create your own comparison to explore the choices that interest you most.</p>',
                ],
                5 => [
                    'headline' => 'Considering [business] alongside other options? Compare leading [entities1_lc] across ratings, features, pros & cons, user reviews, and key details. Explore where they differ and which strengths stand out most. Build your own comparison and discover how the options match your priorities.',
                    'subtext'  => '<p>Considering [business] alongside other options? Compare leading [entities1_lc] across ratings, features, pros & cons, user reviews, and key details. Explore where they differ and which strengths stand out most. Build your own comparison and discover how the options match your priorities.</p>',
                ],
                6 => [
                    'headline' => 'See how [business] compares with other options in [category_lc]. Explore popular comparisons covering ratings, features, pros & cons, user reviews, and other important details. Discover the differences that set each option apart. Create your own comparison for a more detailed look at the choices that matter to you.',
                    'subtext'  => '<p>See how [business] compares with other options in [category_lc]. Explore popular comparisons covering ratings, features, pros & cons, user reviews, and other important details. Discover the differences that set each option apart. Create your own comparison for a more detailed look at the choices that matter to you.</p>',
                ],
                7 => [
                    'headline' => 'Want a closer look at [business] and its alternatives? Explore popular comparisons across ratings, features, pros & cons, user reviews, and more. See where the leading options differ and what each one has to offer. Create your own comparison and explore the differences most relevant to your needs.',
                    'subtext'  => '<p>Want a closer look at [business] and its alternatives? Explore popular comparisons across ratings, features, pros & cons, user reviews, and more. See where the leading options differ and what each one has to offer. Create your own comparison and explore the differences most relevant to your needs.</p>',
                ],
                8 => [
                    'headline' => 'Compare [business] with other [entities1_lc] and see what separates the leading options. Explore ratings, features, pros & cons, user reviews, and other key details in popular comparisons. Discover where each option stands out. Create your own comparison to examine the options you want to know more about.',
                    'subtext'  => '<p>Compare [business] with other [entities1_lc] and see what separates the leading options. Explore ratings, features, pros & cons, user reviews, and other key details in popular comparisons. Discover where each option stands out. Create your own comparison to examine the options you want to know more about.</p>',
                ],
                9 => [
                    'headline' => 'Thinking about [business] and other options? Explore popular comparisons and see how the options differ across ratings, features, pros & cons, user reviews, and more. Take a closer look at the strengths that stand out across the leading choices. Create your own comparison and explore the details most important to you.',
                    'subtext'  => '<p>Thinking about [business] and other options? Explore popular comparisons and see how the options differ across ratings, features, pros & cons, user reviews, and more. Take a closer look at the strengths that stand out across the leading choices. Create your own comparison and explore the details most important to you.</p>',
                ],
                10 => [
                    'headline' => 'Discover how [business] compares with other leading options. Browse popular comparisons featuring ratings, features, pros & cons, user reviews, and other useful information. See what distinguishes one option from another. Create your own comparison to explore the differences you want to examine further.',
                    'subtext'  => '<p>Discover how [business] compares with other leading options. Browse popular comparisons featuring ratings, features, pros & cons, user reviews, and other useful information. See what distinguishes one option from another. Create your own comparison to explore the differences you want to examine further.</p>',
                ],
                11 => [
                    'headline' => 'Looking at [business] alongside other [entities1_lc]? Explore popular comparisons and see how the options differ across ratings, features, pros & cons, and user reviews. Compare the details that stand out and explore each option more closely. Create your own comparison around the choices you are most interested in.',
                    'subtext'  => '<p>Looking at [business] alongside other [entities1_lc]? Explore popular comparisons and see how the options differ across ratings, features, pros & cons, and user reviews. Compare the details that stand out and explore each option more closely. Create your own comparison around the choices you are most interested in.</p>',
                ],
                12 => [
                    'headline' => 'Explore [business] comparisons and discover how it differs from other leading [entities1_lc]. Ratings, features, pros & cons, user reviews, and key details make the differences easier to explore. Browse popular comparisons or create your own to examine the options that best match what you are looking for.',
                    'subtext'  => '<p>Explore [business] comparisons and discover how it differs from other leading [entities1_lc]. Ratings, features, pros & cons, user reviews, and key details make the differences easier to explore. Browse popular comparisons or create your own to examine the options that best match what you are looking for.</p>',
                ],
                13 => [
                    'headline' => 'See how [business] stacks up against other options in [category_lc]. Explore popular comparisons across ratings, features, pros & cons, user reviews, and important details. Discover the strengths and differences that stand out. Create your own comparison for a closer look at the options that interest you most.',
                    'subtext'  => '<p>See how [business] stacks up against other options in [category_lc]. Explore popular comparisons across ratings, features, pros & cons, user reviews, and important details. Discover the strengths and differences that stand out. Create your own comparison for a closer look at the options that interest you most.</p>',
                ],
                14 => [
                    'headline' => 'Interested in comparing [business] with other [entities1_lc]? Explore popular comparisons and discover differences across ratings, features, pros & cons, user reviews, and more. See what stands out about the leading choices. Create your own comparison to explore the options that matter most to your decision.',
                    'subtext'  => '<p>Interested in comparing [business] with other [entities1_lc]? Explore popular comparisons and discover differences across ratings, features, pros & cons, user reviews, and more. See what stands out about the leading choices. Create your own comparison to explore the options that matter most to your decision.</p>',
                ],
                15 => [
                    'headline' => 'Compare [business] with leading alternatives and explore what makes each option different. Popular comparisons bring together ratings, features, pros & cons, user reviews, and other useful details. See where the options differ most. Create your own comparison and discover which details matter most to you.',
                    'subtext'  => '<p>Compare [business] with leading alternatives and explore what makes each option different. Popular comparisons bring together ratings, features, pros & cons, user reviews, and other useful details. See where the options differ most. Create your own comparison and discover which details matter most to you.</p>',
                ],
                16 => [
                    'headline' => 'Want to compare [business] with other options? Browse popular comparisons across ratings, features, pros & cons, user reviews, and more. Discover where the leading [entities1_lc] differ and what stands out about each one. Create your own comparison for a detailed view of the choices that interest you.',
                    'subtext'  => '<p>Want to compare [business] with other options? Browse popular comparisons across ratings, features, pros & cons, user reviews, and more. Discover where the leading [entities1_lc] differ and what stands out about each one. Create your own comparison for a detailed view of the choices that interest you.</p>',
                ],
                17 => [
                    'headline' => 'Explore how [business] compares across the details that matter. Popular comparisons include ratings, features, pros & cons, user reviews, and other useful details about the leading options. See where the differences become clear. Create your own comparison and focus on the choices most relevant to you.',
                    'subtext'  => '<p>Explore how [business] compares across the details that matter. Popular comparisons include ratings, features, pros & cons, user reviews, and other useful details about the leading options. See where the differences become clear. Create your own comparison and focus on the choices most relevant to you.</p>',
                ],
                18 => [
                    'headline' => 'Considering several options alongside [business]? Explore popular comparisons and see how leading [entities1_lc] differ across ratings, features, pros & cons, user reviews, and key details. Discover what makes each option stand out. Create your own comparison to examine the alternatives you want to explore further.',
                    'subtext'  => '<p>Considering several options alongside [business]? Explore popular comparisons and see how leading [entities1_lc] differ across ratings, features, pros & cons, user reviews, and key details. Discover what makes each option stand out. Create your own comparison to examine the alternatives you want to explore further.</p>',
                ],
                19 => [
                    'headline' => 'Discover the differences between [business] and other leading [entities1_lc]. Browse popular comparisons covering ratings, features, pros & cons, user reviews, and more. Explore what stands out about each option and where they differ most. Create your own comparison around the options that catch your interest.',
                    'subtext'  => '<p>Discover the differences between [business] and other leading [entities1_lc]. Browse popular comparisons covering ratings, features, pros & cons, user reviews, and more. Explore what stands out about each option and where they differ most. Create your own comparison around the options that catch your interest.</p>',
                ],
                20 => [
                    'headline' => 'Compare [business] with other options and explore the details behind the differences. Popular comparisons bring together ratings, features, pros & cons, user reviews, and other important information. See what makes each option stand out. Create your own comparison to take a closer look at the choices that interest you.',
                    'subtext'  => '<p>Compare [business] with other options and explore the details behind the differences. Popular comparisons bring together ratings, features, pros & cons, user reviews, and other important information. See what makes each option stand out. Create your own comparison to take a closer look at the choices that interest you.</p>',
                ],
            ],
            'compare_interactive_tool' => [
                1 => [
                    'headline' => 'Compare [business] with any provider',
                    'subtext'  => 'Select another provider from the search box below to generate an instant side-by-side comparison.',
                ],
                2 => [
                    'headline' => 'Compare [business] with competitors',
                    'subtext'  => 'Choose any alternative provider from the search box to view a detailed side-by-side comparison.',
                ],
                3 => [
                    'headline' => 'Side-by-side comparison with [business]',
                    'subtext'  => 'Search and select any provider below to see how they measure up against [business].',
                ],
                4 => [
                    'headline' => 'Find the best alternative to [business]',
                    'subtext'  => 'Select another provider using the search box to compare features, pricing, and ratings directly.',
                ],
            ],
            'compare_search_placeholder' => [
                1 => 'Search business to compare...',
                2 => 'Search provider to compare...',
                3 => 'Type a business name...',
                4 => 'Find a competitor to compare...',
            ],
            'compare_popular' => [
                1 => [
                    'headline' => 'Popular [business] comparisons',
                    'subtext'  => 'See how [business] compares to top competitors.',
                ],
                2 => [
                    'headline' => 'Top comparisons for [business]',
                    'subtext'  => 'Explore the most viewed side-by-side comparisons involving [business].',
                ],
                3 => [
                    'headline' => 'Most compared against [business]',
                    'subtext'  => 'Check out how [business] compares to the most popular alternatives.',
                ],
                4 => [
                    'headline' => 'Frequently compared with [business]',
                    'subtext'  => 'Discover the top competitors users compare against [business].',
                ],
            ],
            'compare_recent' => [
                1 => [
                    'headline' => 'Recently viewed comparisons',
                    'subtext'  => 'Comparisons of [business] recently viewed by users.',
                ],
                2 => [
                    'headline' => 'Recent [business] comparisons',
                    'subtext'  => 'See comparisons involving [business] that were recently checked by visitors.',
                ],
                3 => [
                    'headline' => 'Latest comparisons with [business]',
                    'subtext'  => 'Browse recently generated comparisons featuring [business].',
                ],
                4 => [
                    'headline' => 'Recently compared providers',
                    'subtext'  => 'Recent head-to-head comparisons with [business] explored by users.',
                ],
            ],
            'compare_explore' => [
                1 => [
                    'headline' => 'Explore [category_cap] categories',
                    'subtext'  => 'Browse specialized categories to find the exact tools and solutions for your requirements.',
                ],
                2 => [
                    'headline' => 'Explore more [category_lc] categories',
                    'subtext'  => 'Browse related categories to discover more specialized providers and alternatives.',
                ],
                3 => [
                    'headline' => 'Browse related [category_cap] categories',
                    'subtext'  => 'Discover specialized niches and tools related to [category_lc].',
                ],
                4 => [
                    'headline' => 'More [category_cap] categories',
                    'subtext'  => 'Find specific providers and tools tailored to your exact industry needs.',
                ],
            ],
            'compare_page_discussions' => [
                1 => [
                    'headline' => '[business] Community questions & opinions ([count])',
                    'subtext'  => '<p>Explore questions, experiences, and opinions shared by Localio members.</p>',
                ],
                2 => [
                    'headline' => '[business] Discussions ([count])',
                    'subtext'  => '<p>Join the conversation, ask questions, and share experiences about [business].</p>',
                ],
                3 => [
                    'headline' => 'Community discussions on [business] ([count])',
                    'subtext'  => '<p>Connect with other users to discuss troubleshooting, features, and tips for [business].</p>',
                ],
                4 => [
                    'headline' => 'Ask & discuss: [business] ([count])',
                    'subtext'  => '<p>Have a question about [business]? Ask the community or share your advice.</p>',
                ],
            ],
            'compare_discussions_prompt_placeholder' => [
                1 => 'Ask a question or share something about [business]...',
                2 => 'Have a question about [business]? Ask the community...',
                3 => 'Share your thoughts or ask a question about [business]...',
                4 => 'Ask questions or share insights about [business]...',
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'business_compare')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;
                    ContentTemplate::create([
                        'section_group' => 'business_compare',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    public static function seedDefaultBusinessPricingOptionsIfMissing(): void
    {
        $hasAny = ContentTemplate::where('section_group', 'business_pricing')
            ->where('field_key', 'pricing_h1')
            ->where('lang_id', 1)
            ->exists();

        if (!$hasAny) {
            ContentTemplate::create([
                'section_group' => 'business_pricing',
                'field_key'     => 'pricing_h1',
                'option_number' => 1,
                'headline'      => '[business] plans & pricing',
                'subtext'       => 'Explore available plans, compare their features, and find the best option for your needs.',
                'is_active'     => true,
                'lang_id'       => 1,
            ]);
        }
    }

    public static function seedDefaultClaimBusinessOptionsIfMissing(): void
    {
        foreach (self::CLAIM_BUSINESS_DEFAULTS as $fieldKey => $values) {
            $exists = ContentTemplate::where('section_group', 'claim_business')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$exists) {
                ContentTemplate::create([
                    'section_group' => 'claim_business',
                    'field_key'     => $fieldKey,
                    'option_number' => 1,
                    'headline'      => $values['headline'],
                    'subtext'       => $values['subtext'],
                    'is_active'     => true,
                    'lang_id'       => 1,
                ]);
            }
        }
    }

    public static function seedDefaultBusinessReviewsOptionsIfMissing(): void
    {
        $defaults = [
            'reviews_h1' => [
                1 => 'Verified User Reviews',
                2 => 'What real users are saying',
                3 => '[business] Reviews & Ratings',
                4 => 'Real Customer Reviews for [business]',
            ],
            'reviews_subtext' => [
                1 => 'Read honest feedback from the community.',
                2 => 'Unbiased reviews to help you make the right choice.',
                3 => 'Real reviews, user discussions & alternatives.',
                4 => 'Verified ratings and customer experiences.',
            ],
            'reviews_what_is' => [
                1 => 'What is [business]',
                2 => 'What is [business]?',
                3 => 'About [business]',
                4 => 'Overview of [business]',
            ],
            'reviews_pros_cons' => [
                1 => [
                    'headline' => 'What the community says',
                    'subtext' => '<p>See what verified users and community members highlight most about [business].</p>',
                ],
                2 => [
                    'headline' => 'Community sentiment & feedback',
                    'subtext' => '<p>Explore recurring strengths and limitations shared by verified users of [business].</p>',
                ],
                3 => [
                    'headline' => 'Pros & cons from the community',
                    'subtext' => '<p>A summary of the key advantages and drawbacks reported by [business] customers.</p>',
                ],
                4 => [
                    'headline' => 'What users love & what could improve',
                    'subtext' => '<p>Verified user impressions highlighting the main benefits and challenges of using [business].</p>',
                ],
            ],
            'reviews_pros_cons_under_10' => [
                1 => [
                    'headline' => 'Pros & cons from public sources',
                    'subtext' => '<p>These strengths and drawbacks are gathered from publicly available sources across the web, as this business currently has fewer than 10 published community reviews.</p>',
                ],
                2 => [
                    'headline' => 'Key pros & cons from public feedback',
                    'subtext' => '<p>Based on public feedback and web sources, here are the most frequently highlighted advantages and potential drawbacks of [business].</p>',
                ],
                3 => [
                    'headline' => 'Summary of pros & cons from public sources',
                    'subtext' => '<p>Compiled from publicly available online feedback and reviews to highlight the recurring strengths and limitations of [business].</p>',
                ],
                4 => [
                    'headline' => 'Pros & cons from web sources',
                    'subtext' => '<p>A curated overview of recurring pros and cons gathered from public web sources to help you evaluate [business] while community reviews grow.</p>',
                ],
            ],
            'reviews_pros_only' => [
                1 => [
                    'headline' => 'Pros users mention most',
                    'subtext' => '<p>See the strengths Localio users mention most often about [business]. We bring the recurring pros together in one place to show what stands out most.</p>',
                ],
                2 => [
                    'headline' => 'Top strengths of [business]',
                    'subtext' => '<p>These are the strengths mentioned most often about [business]. We group the recurring pros together so you can quickly see what users appreciate most.</p>',
                ],
                3 => [
                    'headline' => 'What users like most about [business]',
                    'subtext' => '<p>The recurring pros highlighted most often for [business], brought together in one place to show its key strengths.</p>',
                ],
                4 => [
                    'headline' => 'Key pros mentioned for [business]',
                    'subtext' => '<p>A summary of the recurring strengths mentioned most often about [business] to help you see what stands out.</p>',
                ],
            ],
            'reviews_user_reviews' => [
                1 => [
                    'headline' => '[business] user reviews ([count])',
                    'subtext' => '<p>Explore verified ratings, pros & cons, and detailed customer experiences for [business].</p>',
                ],
                2 => [
                    'headline' => 'Customer reviews for [business] ([count])',
                    'subtext' => '<p>Read honest feedback and performance ratings submitted by verified [business] users.</p>',
                ],
                3 => [
                    'headline' => '[business] reviews & ratings ([count])',
                    'subtext' => '<p>See what real users have to say about [business] features, pricing, and reliability.</p>',
                ],
                4 => [
                    'headline' => 'Verified [business] user reviews ([count])',
                    'subtext' => '<p>Comprehensive evaluations and feedback shared by community members using [business].</p>',
                ],
            ],
            'reviews_page_discussions' => [
                1 => [
                    'headline' => '[business] Discussions ([count])',
                    'subtext' => '<p>Join the conversation, ask questions, and share experiences about [business].</p>',
                ],
                2 => [
                    'headline' => 'Community discussions on [business] ([count])',
                    'subtext' => '<p>Connect with other users to discuss troubleshooting, features, and tips for [business].</p>',
                ],
                3 => [
                    'headline' => '[business] Community questions & opinions ([count])',
                    'subtext' => '<p>Explore questions, experiences, and opinions shared by Localio members.</p>',
                ],
                4 => [
                    'headline' => 'Ask & discuss: [business] ([count])',
                    'subtext' => '<p>Have a question about [business]? Ask the community or share your advice.</p>',
                ],
            ],
            'reviews_discussions_prompt_placeholder' => [
                1 => 'What would you like to know or share about [business]?',
                2 => 'Ask a question or share advice about [business]...',
                3 => 'Start a discussion about [business]...',
                4 => 'Share your thoughts or ask anything about [business]...',
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'business_reviews')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;

                    ContentTemplate::create([
                        'section_group' => 'business_reviews',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    public static function seedDefaultComparisonOptionsIfMissing(): void
    {
        $defaults = [
            'comparison_h1' => [
                1 => [
                    'headline' => '[business_vs]: Comparison',
                    'subtext'  => 'Learn more from our team about [category] pricing, features, and user ratings in our side-by-side comparison guide.',
                ],
                2 => [
                    'headline' => '[business1] vs [business2] Comparison: Which is Better?',
                    'subtext'  => 'Compare [business_vs] side by side on pricing, features, user ratings, and pros & cons.',
                ],
                3 => [
                    'headline' => '[business_vs]: Side-by-Side Comparison',
                    'subtext'  => 'Find out which [category] solution is right for you in our detailed [business_vs] comparison.',
                ],
                4 => [
                    'headline' => 'Comparing [business1] and [business2] ([category_cap])',
                    'subtext'  => 'Detailed side-by-side analysis of [business_vs] covering features, pricing, and authentic customer feedback.',
                ],
            ],
            'comparison_what_is' => [
                1 => 'What is [business]?',
                2 => 'About [business]',
                3 => '[business] Overview',
                4 => 'Introducing [business]',
            ],
            'comparison_usps' => [
                1 => 'Why choose [business]?',
                2 => 'Key highlights of [business]',
                3 => '[business] Features & Benefits',
                4 => 'Key reasons to choose [business]',
            ],
            'comparison_pros_cons' => [
                1 => [
                    'headline' => 'Pros and cons',
                    'subtext'  => 'Compare the key advantages and disadvantages of [business_vs].',
                ],
                2 => [
                    'headline' => '[business_vs] pros and cons',
                    'subtext'  => 'Side-by-side strengths and limitations based on verified customer feedback.',
                ],
                3 => [
                    'headline' => 'Advantages and disadvantages',
                    'subtext'  => 'Explore what real users like and dislike about [business_vs].',
                ],
                4 => [
                    'headline' => 'Pros and cons comparison',
                    'subtext'  => 'Detailed breakdown of benefits and drawbacks for each [category_lc] provider.',
                ],
            ],
            'comparison_reviews' => [
                1 => [
                    'headline' => 'Reviews',
                    'subtext'  => 'Authentic customer reviews and ratings for [business_vs].',
                ],
                2 => [
                    'headline' => '[business_vs] reviews',
                    'subtext'  => 'Discover what verified users have experienced with each [category_lc] solution.',
                ],
                3 => [
                    'headline' => 'Customer reviews & ratings',
                    'subtext'  => 'Unbiased ratings and feedback from real customers.',
                ],
                4 => [
                    'headline' => 'User feedback & ratings',
                    'subtext'  => 'Compare overall satisfaction scores and in-depth user impressions.',
                ],
            ],
            'comparison_alternatives' => [
                1 => [
                    'headline' => 'Alternatives',
                    'subtext'  => 'Explore top-rated alternatives to [business_vs] in [category_lc].',
                ],
                2 => [
                    'headline' => 'Top alternatives to consider',
                    'subtext'  => 'Looking for other options? Check out leading [category_lc] alternatives.',
                ],
                3 => [
                    'headline' => 'Similar [category] alternatives',
                    'subtext'  => 'Browse comparable tools and services that fit your requirements and budget.',
                ],
                4 => [
                    'headline' => 'Explore more alternatives',
                    'subtext'  => 'Discover other top providers worth evaluating alongside [business_vs].',
                ],
            ],
            'comparison_fit' => [
                1 => [
                    'headline' => 'Which option fits your needs?',
                    'subtext'  => 'Consider [business] if…',
                ],
                2 => [
                    'headline' => 'Which provider is right for you?',
                    'subtext'  => 'Choose [business] if…',
                ],
                3 => [
                    'headline' => 'Finding the right fit',
                    'subtext'  => 'Go with [business] if…',
                ],
                4 => [
                    'headline' => 'Which option fits your requirements?',
                    'subtext'  => 'Pick [business] if…',
                ],
            ],
            'comparison_features' => [
                1 => [
                    'headline' => 'Compare features',
                    'subtext'  => 'Explore the features and capabilities offered by each provider. Switch between feature groups to compare the areas most relevant to you.',
                ],
                2 => [
                    'headline' => 'Feature comparison',
                    'subtext'  => 'Side-by-side breakdown of features and capabilities. Select different feature groups to compare key areas.',
                ],
                3 => [
                    'headline' => 'Explore & compare features',
                    'subtext'  => 'Review and compare technical specifications and features supported across each provider.',
                ],
                4 => [
                    'headline' => 'Detailed feature breakdown',
                    'subtext'  => 'Compare tools and capabilities offered by each provider to find the best match for your needs.',
                ],
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            $hasAny = ContentTemplate::where('section_group', 'comparison')
                ->where('field_key', $fieldKey)
                ->where('lang_id', 1)
                ->exists();

            if (!$hasAny) {
                foreach ($options as $optNum => $data) {
                    $headlineText = is_array($data) ? ($data['headline'] ?? '') : $data;
                    $subtextText = is_array($data) ? ($data['subtext'] ?? null) : null;
                    ContentTemplate::create([
                        'section_group' => 'comparison',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'headline'      => $headlineText,
                        'subtext'       => $subtextText,
                        'is_active'     => true,
                        'lang_id'       => 1,
                    ]);
                }
            }
        }
    }

    public static function seedDefaultFeaturesOptionsIfMissing(): void
    {
        $defaults = [
            'view_all_link' => [
                1 => [
                    'headline' => 'View all [entities1_lc]',
                    'subtext'  => null,
                ],
            ],
            'top_10_under_10' => [
                1 => [
                    'headline' => 'Top 10 [category_cap] with [feature_cap] Comparison',
                    'subtext' => '<p>Side-by-side comparison of the 10 best [entities1_lc] offering [feature_lc].</p>',
                ],
                2 => [
                    'headline' => 'Top 10 [entities1_cap] with [feature_tc]',
                    'subtext' => '<p>Compare pricing, capabilities, and early ratings across top providers with [feature_lc].</p>',
                ],
                3 => [
                    'headline' => '10 Best [category_tc] Solutions for [feature_cap]',
                    'subtext' => '<p>Compare top choices to find the right [entity1_lc] offering [feature_lc].</p>',
                ],
            ],
            'pros_cons_under_10' => [
                1 => [
                    'headline' => 'Pros & cons from public sources',
                    'subtext' => '<p>These strengths and drawbacks are gathered from publicly available sources across the web, as one or more businesses currently have fewer than 10 published Localio reviews.</p>',
                ],
                2 => [
                    'headline' => 'Key pros & cons from public feedback',
                    'subtext' => '<p>Based on public feedback and web sources, here are the most frequently highlighted advantages and potential drawbacks for providers with [feature_lc].</p>',
                ],
                3 => [
                    'headline' => 'Summary of pros & cons from public sources',
                    'subtext' => '<p>Compiled from publicly available online feedback and reviews to highlight recurring strengths and limitations of [feature_lc] options.</p>',
                ],
                4 => [
                    'headline' => 'Pros & cons from web sources',
                    'subtext' => '<p>A curated overview of recurring pros and cons gathered from public web sources while community reviews grow.</p>',
                ],
            ],
        ];

        foreach ($defaults as $fieldKey => $options) {
            foreach ($options as $optNum => $data) {
                ContentTemplate::firstOrCreate(
                    [
                        'section_group' => 'features',
                        'field_key'     => $fieldKey,
                        'option_number' => $optNum,
                        'lang_id'       => 1,
                    ],
                    [
                        'headline'  => $data['headline'],
                        'subtext'   => $data['subtext'],
                        'is_active' => true,
                    ]
                );
            }
        }
    }

    public static function ensureTemplatesExistForLanguage(string $sectionGroup, int $langId): void
    {
        if ($langId <= 0) {
            return;
        }

        if ($sectionGroup === 'category') {
            self::seedDefaultCategoryOptionsIfMissing();
        } elseif ($sectionGroup === 'category_faqs') {
            self::seedDefaultCategoryFaqOptionsIfMissing();
        } elseif ($sectionGroup === 'category_discussions') {
            self::seedDefaultCategoryDiscussionsOptionsIfMissing();
        } elseif ($sectionGroup === 'business_profile') {
            self::seedDefaultBusinessProfileOptionsIfMissing();
        } elseif ($sectionGroup === 'business_discussions') {
            self::seedDefaultBusinessDiscussionsOptionsIfMissing();
        } elseif ($sectionGroup === 'business_faqs') {
            self::seedDefaultBusinessFaqOptionsIfMissing();
        } elseif ($sectionGroup === 'business_compare') {
            self::seedDefaultBusinessCompareOptionsIfMissing();
        } elseif ($sectionGroup === 'business_alternatives') {
            self::seedDefaultBusinessAlternativesOptionsIfMissing();
        } elseif ($sectionGroup === 'business_reviews') {
            self::seedDefaultBusinessReviewsOptionsIfMissing();
        } elseif ($sectionGroup === 'business_pricing') {
            self::seedDefaultBusinessPricingOptionsIfMissing();
        } elseif ($sectionGroup === 'claim_business') {
            self::seedDefaultClaimBusinessOptionsIfMissing();
        } elseif ($sectionGroup === 'comparison') {
            self::seedDefaultComparisonOptionsIfMissing();
        } elseif ($sectionGroup === 'features') {
            self::seedDefaultFeaturesOptionsIfMissing();
        }

        $fieldDefs = [];
        if ($sectionGroup === 'category') {
            $fieldDefs = self::CATEGORY_FIELDS;
        } elseif ($sectionGroup === 'category_faqs') {
            $fieldDefs = self::CATEGORY_FAQ_FIELDS;
        } elseif ($sectionGroup === 'category_discussions') {
            $fieldDefs = self::CATEGORY_DISCUSSIONS_FIELDS;
        } elseif ($sectionGroup === 'business_profile') {
            $fieldDefs = self::BUSINESS_PROFILE_FIELDS;
        } elseif ($sectionGroup === 'business_alternatives') {
            $fieldDefs = self::BUSINESS_ALTERNATIVES_FIELDS;
        } elseif ($sectionGroup === 'business_faqs') {
            $fieldDefs = self::BUSINESS_FAQS_FIELDS;
        } elseif ($sectionGroup === 'business_compare') {
            $fieldDefs = self::BUSINESS_COMPARE_FIELDS;
        } elseif ($sectionGroup === 'comparison') {
            $fieldDefs = self::COMPARISON_FIELDS;
        } elseif ($sectionGroup === 'business_reviews') {
            $fieldDefs = self::BUSINESS_REVIEWS_FIELDS;
        } elseif ($sectionGroup === 'business_discussions') {
            $fieldDefs = self::BUSINESS_DISCUSSIONS_FIELDS;
        } elseif ($sectionGroup === 'business_pricing') {
            $fieldDefs = self::BUSINESS_PRICING_FIELDS;
        } elseif ($sectionGroup === 'claim_business') {
            $fieldDefs = self::CLAIM_BUSINESS_FIELDS;
        } elseif ($sectionGroup === 'features') {
            $fieldDefs = self::FEATURE_FIELDS;
        } elseif (str_starts_with($sectionGroup, 'criteria_ratings_')) {
            preg_match('/^criteria_ratings_(\d+)/', $sectionGroup, $m);
            $critId = (int) ($m[1] ?? 0);
            $fieldDefs = self::getCriteriaFields($critId);
        }

        if ($langId > 1) {
            foreach (array_keys($fieldDefs) as $fKey) {
                $defaultTemplates = ContentTemplate::where('section_group', $sectionGroup)
                    ->where('field_key', $fKey)
                    ->where('lang_id', 1)
                    ->get();

                foreach ($defaultTemplates as $defTpl) {
                    $existsForLang = ContentTemplate::where('section_group', $sectionGroup)
                        ->where('field_key', $fKey)
                        ->where('lang_id', $langId)
                        ->where('option_number', $defTpl->option_number)
                        ->exists();

                    if (!$existsForLang) {
                        ContentTemplate::create([
                            'section_group' => $defTpl->section_group,
                            'field_key'     => $defTpl->field_key,
                            'option_number' => $defTpl->option_number,
                            'headline'      => $defTpl->headline,
                            'subtext'       => $defTpl->subtext,
                            'is_active'     => $defTpl->is_active,
                            'lang_id'       => $langId,
                        ]);
                    }
                }
            }
        }
    }

    public static function getCategoryTranslation(?Category $category, int $langId = 1): ?CategoryTranslation
    {
        if (!$category) {
            return null;
        }

        if ($category->relationLoaded('categoryTranslations')) {
            return $category->categoryTranslations->where('lang_id', $langId)->first()
                ?? $category->categoryTranslations->first();
        }

        if ($category->relationLoaded('translations')) {
            $trans = $category->translations;
            if ($trans instanceof \Illuminate\Database\Eloquent\Collection) {
                return $trans->where('lang_id', $langId)->first() ?? $trans->first();
            } elseif ($trans instanceof CategoryTranslation) {
                if ($trans->lang_id == $langId) {
                    return $trans;
                }
            }
        }

        return pageLookup("template-category.{$category->id}.$langId", fn () =>
            $category->categoryTranslations()->where('lang_id', $langId)->first()
            ?? ($langId !== 1 ? $category->categoryTranslations()->where('lang_id', 1)->first() : null)
            ?? $category->categoryTranslations()->first()
        );
    }

        /**
     * Cleans heading text from CKEditor by decoding entities, stripping block tags (<p>, <div>, etc.)
     * and preserving inline styling (<b>, <strong>, <i>, <em>, <span>, <mark>, <small>).
     */
    /**
     * Formats service description text by converting general [headline]...[/headline] markers
     * or ### headings into semantic <h3> headlines, removing redundant <br> tags around them,
     * and ensuring proper vertical spacing.
     */
    public static function formatServiceText(?string $text): string
    {
        if (empty($text)) {
            return '';
        }

        // 1. Convert [headline]...[/headline], <headline>...</headline>, [h3]...[/h3], [headline: ...] to <h3>...</h3>
        $text = preg_replace('/<headline>(.*?)<\/headline>/is', '<h3 class="service-subheading">$1</h3>', $text);
        $text = preg_replace('/\[headline\](.*?)\[\/headline\]/is', '<h3 class="service-subheading">$1</h3>', $text);
        $text = preg_replace('/\[h3\](.*?)\[\/h3\]/is', '<h3 class="service-subheading">$1</h3>', $text);
        $text = preg_replace('/\[headline:\s*(.*?)\]/is', '<h3 class="service-subheading">$1</h3>', $text);

        // 2. Convert markdown ### Heading to <h3>Heading</h3>
        $text = preg_replace('/(?:^|<br\s*\/?>|\n)\s*###\s*(.*?)(?=<br\s*\/?>|\n|$)/im', '<h3 class="service-subheading">$1</h3>', $text);

        // 3. Ensure line breaks around <h3> tags so they split paragraphs cleanly
        $text = preg_replace('/(<\/h[1-6]>)\s*(?:<br\s*\/?>)*/i', "$1\n\n", $text);
        $text = preg_replace('/(?:<br\s*\/?>)*\s*(<h[1-6][^>]*>)/i', "\n\n$1", $text);

        // 4. Format into semantic <p>...</p> paragraphs and convert <br> tags to paragraph boundaries
        return self::formatDescriptionText($text);
    }

    public static function formatServiceGuide(?string $text): string
    {
        if (empty($text)) {
            return '';
        }

        // 1. Convert tags to <h3>
        $text = preg_replace('/<headline>(.*?)<\/headline>/is', '<h3>$1</h3>', $text);
        $text = preg_replace('/\[headline\](.*?)\[\/headline\]/is', '<h3>$1</h3>', $text);
        $text = preg_replace('/\[h3\](.*?)\[\/h3\]/is', '<h3>$1</h3>', $text);
        $text = preg_replace('/\[headline:\s*(.*?)\]/is', '<h3>$1</h3>', $text);

        // 2. Convert markdown ### Heading to <h3>Heading</h3>
        $text = preg_replace('/(?:^|<br\s*\/?>|
)\s*###\s*(.*?)(?=<br\s*\/?>|
|$)/im', '<h3>$1</h3>', $text);

        // 3. Remove redundant <br> tags immediately before or after <h3|h2> tags
        $text = preg_replace('/(?:<br\s*\/?>\s*)+(<h[23][^>]*>)/i', '$1', $text);
        $text = preg_replace('/(<\/h[23]>)\s*(?:<br\s*\/?>\s*)+/i', '$1', $text);

        // 4. Remove empty paragraphs
        $text = preg_replace('/<p>\s*(?:<br\s*\/?>|&nbsp;|\s)*<\/p>/i', '', $text);

        return trim($text);
    }

    /**
     * Split formatted service guide HTML into discrete [heading, body] card items at <h2>/<h3> boundaries.
     *
     * @return array<int, array{heading: string, body: string}>
     */
    public static function parseServiceGuideItems(?string $text): array
    {
        $formatted = self::formatServiceGuide($text);
        if ($formatted === '') {
            return [];
        }

        $parts = preg_split('/(<h[23]\b[^>]*>.*?<\/h[23]>)/is', $formatted, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return [['heading' => '', 'body' => $formatted]];
        }

        $items = [];
        $current = null;

        foreach ($parts as $part) {
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^<h[23]\b[^>]*>(.*?)<\/h[23]>$/is', $trimmed, $m)) {
                if ($current !== null && ($current['heading'] !== '' || $current['body'] !== '')) {
                    $items[] = $current;
                }
                $current = [
                    'heading' => trim($m[1]),
                    'body'    => '',
                ];
            } else {
                if ($current === null) {
                    $current = [
                        'heading' => '',
                        'body'    => $trimmed,
                    ];
                } else {
                    $current['body'] = trim($current['body'] . ($current['body'] !== '' ? "\n" : '') . $trimmed);
                }
            }
        }

        if ($current !== null && ($current['heading'] !== '' || $current['body'] !== '')) {
            $items[] = $current;
        }

        return $items;
    }

    /**
     * Formats business overview / description text.
     * Converts single or multiple <br> tags and newlines into semantic <p>...</p> paragraphs,
     * ensuring proper visual paragraph spacing across all devices and browsers.
     */
    public static function formatDescriptionText(?string $text): string
    {
        if (empty($text)) {
            return '';
        }

        $text = trim($text);

        // If input has no HTML tags at all:
        if (!preg_match('/<[a-z][\s\S]*>/i', $text)) {
            $hasDoubleNewline = (bool) preg_match('/(
|
|
){2,}/', $text);
            $paragraphs = $hasDoubleNewline
                ? preg_split('/(
|
|
){2,}/', $text)
                : preg_split('/(
|
|
)/', $text);

            $html = '';
            foreach ($paragraphs as $p) {
                $p = trim($p);
                if ($p !== '') {
                    $html .= '<p>' . $p . '</p>';
                }
            }
            return $html ?: '<p>' . $text . '</p>';
        }

        // 1. Replace 1 or more <br> tags (with optional whitespace) with paragraph boundary </p><p>
        $text = preg_replace('/(?:<br\s*\/?>\s*)+/i', '</p><p>', $text);

        // 2. If there were double newlines inside or around HTML
        $text = preg_replace('/(?:
|
|
){2,}/', '</p><p>', $text);

        // 3. Clean up empty paragraphs
        $text = preg_replace('/<p>\s*<\/p>/i', '', $text);

        // 4. Ensure balanced wrapping
        $text = preg_replace('/^\s*<\/p>/i', '', trim($text));
        $text = preg_replace('/<p>\s*$/i', '', trim($text));

        if (!preg_match('/^\s*<(?:p|div|h[1-6]|ul|ol|blockquote|table)/i', $text)) {
            $text = '<p>' . $text;
        }
        if (!preg_match('/<\/(?:p|div|h[1-6]|ul|ol|blockquote|table)>\s*$/i', $text)) {
            $text = $text . '</p>';
        }

        // 5. Clean up accidental nested or duplicate adjacent paragraph tags
        $text = preg_replace('/<p>\s*<p>/i', '<p>', $text);
        $text = preg_replace('/<\/p>\s*<\/p>/i', '</p>', $text);

        // 6. Fix block-level elements wrapped inside or adjacent to invalid <p>
        $text = preg_replace('/<p>\s*(<(?:ul|ol|h[1-6]|div|table|blockquote)[^>]*>)/i', '$1', $text);
        $text = preg_replace('/(<\/(?:ul|ol|h[1-6]|div|table|blockquote)>)\s*<\/p>/i', '$1', $text);
        $text = preg_replace('/(<\/(?:ul|ol|h[1-6]|div|table|blockquote)>)\s*([^<\s][^<]*)(?=<\/p>)/i', '$1<p>$2', $text);

        // 7. Clean up empty paragraphs once more
        $text = preg_replace('/<p>\s*<\/p>/i', '', $text);

        return trim($text);
    }

    public static function cleanHeading(?string $text): string
    {
        if (empty($text)) {
            return '';
        }
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        $unwrapped = preg_replace('/^<p>(.*?)<\/p>$/is', '$1', trim($decoded));
        $cleaned = strip_tags($unwrapped, '<strong><b><em><i><a><span><br>');
        return trim($cleaned);
    }

    /**
     * Cleans input placeholder text by stripping all HTML tags and decoding entities.
     */
    public static function cleanPlaceholder(?string $text): string
    {
        if (empty($text)) {
            return '';
        }
        $decoded = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
        return trim(strip_tags($decoded));
    }

    public static function replacePlaceholders(?string $text, ?Category $category, ?Feature $feature = null, int $langId = 1, ?\App\Models\Business $business = null, array $extraTags = []): string
    {
        if (empty($text)) {
            return '';
        }

        foreach ($extraTags as $tag => $val) {
            $text = str_replace($tag, (string) $val, $text);
        }

        // Global tags
        $currentYear = date('Y');
        $context = self::$categoryContext ?? MetaTagService::getGlobalContext($langId);
        $c1 = $context['country1'];
        $c2 = $context['country2'];

        $text = str_replace('[year]', $currentYear, $text);
        $text = str_replace('[Year]', $currentYear, $text);
        $text = str_replace('[country1]', $c1, $text);
        $text = str_replace('[country2]', $c2, $text);
        $site = config('app.name', 'Localio');
        $text = str_replace(['[website]', '[Site Name]', '[site_name]', '{site_name}'], $site, $text);

        if ($business) {
            $bizName = $business->translations?->where('lang_id', $langId)->first()?->name 
                ?? $business->translations?->first()?->name 
                ?? $business->name ?? '';
            $text = str_replace(['[business]', '[business_name]', '[business_tc]', '[entity_name]'], $bizName, $text);
            $text = str_replace(['[business_cap]', '[entity_name_cap]'], ucfirst($bizName), $text);
            $text = str_replace(['[business_lc]', '[entity_name_lc]'], mb_strtolower($bizName), $text);
        } else {
            $text = str_replace(['[business]', '[business_name]', '[business_tc]', '[business_cap]', '[business_lc]', '[entity_name]', '[entity_name_cap]', '[entity_name_lc]'], '', $text);
        }

        // Category tags
        if ($category) {
            $catTrans = self::getCategoryTranslation($category, $langId);

            $rawName = $catTrans?->name ?? $category->name ?? '';
            $catCap = !empty($catTrans?->category_cap) ? $catTrans->category_cap : ucfirst(mb_strtolower($rawName));
            $catTc  = !empty($catTrans?->category_tc)  ? $catTrans->category_tc  : mb_convert_case($rawName, MB_CASE_TITLE, 'UTF-8');
            $catLc  = !empty($catTrans?->category_lc)  ? $catTrans->category_lc  : mb_strtolower($rawName);

            // Entity 1 defaults if not explicitly set
            $e1Cap        = !empty($catTrans?->entity1_cap)        ? $catTrans->entity1_cap        : ($catCap . ' provider');
            $e1Lc         = !empty($catTrans?->entity1_lc)         ? $catTrans->entity1_lc         : mb_strtolower($e1Cap);
            $es1Cap       = !empty($catTrans?->entities1_cap)      ? $catTrans->entities1_cap      : ($catCap . ' providers');
            $es1Lc        = !empty($catTrans?->entities1_lc)       ? $catTrans->entities1_lc       : mb_strtolower($es1Cap);
            $e1ShortCap   = !empty($catTrans?->entity1_short_cap)  ? $catTrans->entity1_short_cap  : 'Provider';
            $e1ShortLc    = !empty($catTrans?->entity1_short_lc)   ? $catTrans->entity1_short_lc   : 'provider';
            $es1ShortCap  = !empty($catTrans?->entities1_short_cap) ? $catTrans->entities1_short_cap : 'Providers';
            $es1ShortLc   = !empty($catTrans?->entities1_short_lc)  ? $catTrans->entities1_short_lc  : 'providers';

            // Entity 2 defaults if not explicitly set
            $e2Cap        = !empty($catTrans?->entity2_cap)        ? $catTrans->entity2_cap        : $e1Cap;
            $e2Lc         = !empty($catTrans?->entity2_lc)         ? $catTrans->entity2_lc         : $e1Lc;
            $es2Cap       = !empty($catTrans?->entities2_cap)      ? $catTrans->entities2_cap      : $es1Cap;
            $es2Lc        = !empty($catTrans?->entities2_lc)       ? $catTrans->entities2_lc       : $es1Lc;
            $e2ShortCap   = !empty($catTrans?->entity2_short_cap)  ? $catTrans->entity2_short_cap  : $e1ShortCap;
            $e2ShortLc    = !empty($catTrans?->entity2_short_lc)   ? $catTrans->entity2_short_lc   : $e1ShortLc;
            $es2ShortCap  = !empty($catTrans?->entities2_short_cap) ? $catTrans->entities2_short_cap : $es1ShortCap;
            $es2ShortLc   = !empty($catTrans?->entities2_short_lc)  ? $catTrans->entities2_short_lc  : $es1ShortLc;

            $replacements = [
                '[category_cap]'         => $catCap,
                '[category_tc]'          => $catTc,
                '[category_lc]'          => $catLc,
                '[entity1_cap]'          => $e1Cap,
                '[entity1_lc]'           => $e1Lc,
                '[entities1_cap]'        => $es1Cap,
                '[entities1_lc]'         => $es1Lc,
                '[entity1_short_cap]'    => $e1ShortCap,
                '[entity1_short_lc]'     => $e1ShortLc,
                '[entities1_short_cap]'  => $es1ShortCap,
                '[entities1_short_lc]'   => $es1ShortLc,
                '[entity2_cap]'          => $e2Cap,
                '[entity2_lc]'           => $e2Lc,
                '[entities2_cap]'        => $es2Cap,
                '[entities2_lc]'         => $es2Lc,
                '[entity2_short_cap]'    => $e2ShortCap,
                '[entity2_short_lc]'     => $e2ShortLc,
                '[entities2_short_cap]'  => $es2ShortCap,
                '[entities2_short_lc]'   => $es2ShortLc,

                // Entity aliases (e1 is default/primary entity)
                '[entity_cap]'           => $e1Cap,
                '[entity_lc]'            => $e1Lc,
                '[entity_tc]'            => $e1Cap,
                '[entity]'               => $e1Lc,
                '[entities_cap]'         => $es1Cap,
                '[entities_lc]'          => $es1Lc,
                '[entities_tc]'          => $es1Cap,
                '[entities]'             => $es1Lc,
                '[entity_short_cap]'     => $e1ShortCap,
                '[entity_short_lc]'      => $e1ShortLc,
                '[entities_short_cap]'   => $es1ShortCap,
                '[entities_short_lc]'    => $es1ShortLc,

                // Legacy & convenience aliases
                '[category]'             => $catLc,
                '[Category]'             => $catCap,
                '[category name]'        => $catLc,
                '[Category Name]'        => $catCap,
                '{category}'             => $catLc,
                '{Category}'             => $catCap,
            ];

            foreach ($replacements as $search => $replace) {
                $text = str_replace($search, $replace, $text);
            }
        } else {
            $catFallback = '';
            if ($business) {
                $catFallback = $business->translations?->where('lang_id', $langId)->first()?->name 
                    ?? $business->translations?->first()?->name 
                    ?? $business->name ?? '';
            }
            $catFallbackCap = ucfirst(mb_strtolower($catFallback));
            $catFallbackTc  = mb_convert_case($catFallback, MB_CASE_TITLE, 'UTF-8');
            $catFallbackLc  = mb_strtolower($catFallback);

            $text = str_replace([
                '[category_cap]', '[Category]', '[Category Name]', '{Category}',
                '[category_tc]',
                '[category_lc]', '[category]', '[category name]', '{category}',
                '[entity1_cap]', '[entity1_lc]', '[entities1_cap]', '[entities1_lc]',
                '[entity1_short_cap]', '[entity1_short_lc]', '[entities1_short_cap]', '[entities1_short_lc]',
                '[entity2_cap]', '[entity2_lc]', '[entities2_cap]', '[entities2_lc]',
                '[entity2_short_cap]', '[entity2_short_lc]', '[entities2_short_cap]', '[entities2_short_lc]',
                '[entity_cap]', '[entity_lc]', '[entities_cap]', '[entities_lc]',
                '[entity_short_cap]', '[entity_short_lc]', '[entities_short_cap]', '[entities_short_lc]',
                '[entity]', '[entities]', '[entity_tc]', '[entities_tc]',
            ], [
                $catFallbackCap, $catFallbackCap, $catFallbackCap, $catFallbackCap,
                $catFallbackTc,
                $catFallbackLc, $catFallbackLc, $catFallbackLc, $catFallbackLc,
                $catFallbackCap, $catFallbackLc, $catFallbackCap, $catFallbackLc,
                $catFallbackCap, $catFallbackLc, $catFallbackCap, $catFallbackLc,
                $catFallbackCap, $catFallbackLc, $catFallbackCap, $catFallbackLc,
                $catFallbackCap, $catFallbackLc, $catFallbackCap, $catFallbackLc,
            ], $text);
        }

        // Feature tags
        if ($feature) {
            $featTrans = $feature->translations;
            if ($featTrans instanceof \Illuminate\Database\Eloquent\Collection) {
                $featTrans = $featTrans->where('lang_id', $langId)->first() ?? $featTrans->first();
            }
            $rawFeatName = $featTrans?->name ?? $feature->name ?? '';
            $featCap = !empty($featTrans?->category_cap) ? $featTrans->category_cap : (!empty($featTrans?->feature_cap) ? $featTrans->feature_cap : ucfirst(mb_strtolower($rawFeatName)));
            $featTc  = !empty($featTrans?->features_tc) ? $featTrans->features_tc : (!empty($featTrans?->feature_tc) ? $featTrans->feature_tc : (!empty($featTrans?->category_tc) ? $featTrans->category_tc : mb_convert_case($rawFeatName, MB_CASE_TITLE, 'UTF-8')));
            $featLc     = !empty($featTrans?->category_lc)  ? $featTrans->category_lc  : (!empty($featTrans?->feature_lc)  ? $featTrans->feature_lc  : mb_strtolower($rawFeatName));
            $featWithLc = !empty($featTrans?->feature_with_lc) 
                ? $featTrans->feature_with_lc 
                : (!empty($featLc) ? ('with ' . $featLc) : '');

            $featReplacements = [
                '[feature_cap]'     => $featCap,
                '[feature_tc]'      => $featTc,
                '[features_tc]'     => $featTc,
                '[feature_lc]'      => $featLc,
                '[feature_with_lc]' => $featWithLc,
                '[feature]'         => $featLc,
                '[Feature]'         => $featCap,
                '[feature name]'    => $featLc,
                '[Feature Name]'    => $featCap,
                '{feature}'         => $featLc,
                '{Feature}'         => $featCap,
            ];

            // If no category was passed, also replace [category_cap], etc. with feature values
            if (!$category) {
                $featReplacements['[category_cap]'] = $featCap;
                $featReplacements['[category_tc]']  = $featTc;
                $featReplacements['[category_lc]']  = $featLc;
            }

            foreach ($featReplacements as $search => $replace) {
                $text = str_replace($search, $replace, $text);
            }
        }

        // Clean up remaining unreplaced comparison placeholders
        $text = str_replace([
            '[business1]', '[business2]', '[business3]', '[business4]',
            '[business1_cap]', '[business2_cap]',
            '[business_vs]', '[businesses]', '[business_list]',
        ], '', $text);
        $text = preg_replace('/\s+vs\s*(?::|$)/i', ': ', $text);

        // Clean up redundant spaces
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    /**
     * Resolves the Category introduction paragraphs merging individual text with template.
     */
    public static function resolveCategoryIntro(Category $category, int $langId = 1): string
    {
        $catTrans = self::getCategoryTranslation($category, $langId);

        $individualIntro = trim($catTrans?->description ?? '');
        $template = self::getTemplateForResolution('category', $category->id, 'header_intro', $langId, 'category');

        if (!$template) {
            return $individualIntro ?: '<p>Browse and compare the best options</p>';
        }

        $question = self::replacePlaceholders($template->headline, $category, null, $langId);
        $secondText = self::replacePlaceholders($template->subtext, $category, null, $langId);

        return self::formatHeaderIntro($individualIntro, $question, $secondText);
    }

    private static function formatHeaderIntro(string $individualIntro, string $question, string $secondText): string
    {
        // Format paragraph 1: individual intro text
        // Format paragraph 2: question + space + second header text
        // Strip outer <p>...</p> tags if present to merge smoothly
        $cleanedIntro = preg_replace('/^<p>(.*?)<\/p>$/is', '$1', trim($individualIntro));
        $cleanedQuestion = preg_replace('/^<p>(.*?)<\/p>$/is', '$1', trim($question));
        $trimmedSecondText = trim($secondText);
        $cleanedSecondText = (substr_count(strtolower($trimmedSecondText), '<p') === 1)
            ? preg_replace('/^<p>(.*?)<\/p>$/is', '$1', $trimmedSecondText)
            : $trimmedSecondText;

        $p1 = trim($cleanedIntro);
        $p2 = '';
        if ($cleanedQuestion !== '') {
            $unboldedQuestion = trim(preg_replace('/<\/?(?:strong|b)\b[^>]*>/i', '', $cleanedQuestion));
            if ($unboldedQuestion !== '') {
                $p2 = '<strong>' . $unboldedQuestion . '</strong>';
            }
        }
        if ($cleanedSecondText !== '') {
            if ($p2 !== '') {
                $p2 .= ' ' . $cleanedSecondText;
            } else {
                $p2 = $cleanedSecondText;
            }
        }

        $output = '';
        if ($p1 !== '') {
            $output .= '<p>' . $p1 . '</p>';
        }

        if ($p2 !== '') {
            $output .= '<p>' . $p2 . '</p>';
        }

        return $output ?: '<p>Browse and compare the best options</p>';
    }

    /**
     * Resolves a category section headline and subtext using assigned template with fallback.
     */
    public static function resolveCategorySection(Category $category, string $fieldKey, int $langId = 1, array $extraTags = []): array
    {
        if ($fieldKey === 'discussions_prompt_placeholder') {
            $fieldKey = 'category_discussions_prompt_placeholder';
        }
        if ($fieldKey === 'discussions_empty_headline') {
            $fieldKey = 'category_discussions_empty_headline';
        }

        // When langId > 1, check if a dedicated translation exists for this category page section
        if ($langId > 1) {
            $secTrans = EntitySectionTranslation::where('entity_type', 'category')
                ->where('entity_id', $category->id)
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('status', EntitySectionTranslation::STATUS_COMPLETED)
                ->first();
            if ($secTrans && (!empty($secTrans->translated_headline) || !empty($secTrans->translated_subtext))) {
                return [
                    'headline'      => in_array($fieldKey, ['category_faq_search', 'discussions_prompt_placeholder', 'category_discussions_prompt_placeholder'], true)
                        ? self::cleanPlaceholder($secTrans->translated_headline)
                        : self::cleanHeading($secTrans->translated_headline),
                    'subtext'       => $secTrans->translated_subtext ?? '',
                    'template'      => null,
                    'option_number' => null,
                ];
            }
        }

        $catTrans = self::getCategoryTranslation($category, $langId);

        $template = self::getTemplateForResolution('category', $category->id, $fieldKey, $langId);

        if (!$template && $fieldKey === 'top_10_under_10') {
            $template = self::getTemplateForResolution('category', $category->id, 'top_10', $langId);
        } elseif (!$template && $fieldKey === 'pros_cons_under_10') {
            $template = self::getTemplateForResolution('category', $category->id, 'pros_cons', $langId);
        }

        $headline = '';
        $subtext = '';
        $optionNumber = null;

        if ($template) {
            $headline = self::replacePlaceholders($template->headline, $category, null, $langId, null, $extraTags);
            $subtext = self::replacePlaceholders($template->subtext, $category, null, $langId, null, $extraTags);
            $optionNumber = $template->option_number;
        }

        // Fallback to legacy database column if template is empty or not yet assigned
        if (empty($headline) && $catTrans) {
            switch ($fieldKey) {
                case 'explore_link':
                    $headline = $catTrans->see_all_text ?? ('See all ' . ($catTrans->name ?? ''));
                    break;
                case 'compare_top_rated':
                    $headline = $catTrans->top_rated_listing_headline ?? ('Best ' . mb_strtolower($catTrans->name ?? '') . ' services');
                    $subtext = $catTrans->top_rated_listing_subtext ?? '';
                    break;
                case 'top_10':
                case 'top_10_under_10':
                    $headline = $catTrans->compare_alternatives_headline ?? ('Compare ' . ($catTrans->name ?? '') . ' alternatives');
                    $subtext = $catTrans->compare_alternatives_subtext ?? '';
                    break;
                case 'pros_cons':
                case 'pros_cons_under_10':
                    $headline = $catTrans->community_says_headline ?? 'What the Localio community says';
                    $subtext = $catTrans->community_says_subtext ?? '';
                    break;
                case 'popular_comparisons':
                    $headline = $catTrans->popular_comparisons_headline ?? 'Popular comparisons';
                    $subtext = $catTrans->popular_comparisons_subtext ?? '';
                    break;
                case 'compare_tool':
                    $headline = $catTrans->compare_tool_headline ?? ('Compare ' . ($catTrans->name ?? '') . ' with any provider');
                    $subtext = $catTrans->compare_tool_subtext ?? '';
                    break;
                case 'explore_subcategories':
                    $headline = $catTrans->explore_subcategories_headline ?? ('Explore ' . ($catTrans->name ?? '') . ' categories');
                    $subtext = $catTrans->explore_subcategories_subtext ?? '';
                    break;
                case 'faq_h1':
                    $headline = !empty($catTrans->faq_h1_title) ? $catTrans->faq_h1_title : (($catTrans->name ?? 'Category') . ' FAQs');
                    $subtext = '';
                    break;
                case 'faq_header_intro':
                    $headline = $catTrans->faq_subtext ?? '';
                    $subtext = '';
                    break;
                case 'category_page_faqs':
                    $headline = $catTrans->category_faqs_headline ?? 'Frequently asked questions';
                    $subtext = $catTrans->category_faqs_subtext ?? '';
                    break;
                case 'category_faq_search':
                    $headline = 'Search ' . strtolower($catTrans->name ?? 'category') . ' FAQs...';
                    $subtext = '';
                    break;
                case 'category_page_discussions':
                    $countVal = $extraTags['[count]'] ?? ($extraTags['count'] ?? null);
                    $countSuffix = $countVal !== null ? " ({$countVal})" : '';
                    $headline = ($catTrans->name ?? 'Category') . ' discussions' . $countSuffix;
                    $subtext = 'Explore questions, experiences, and opinions shared by Localio users.';
                    break;
                case 'faq_explore':
                    $headline = $catTrans->faq_explore_headline ?? ('Explore ' . ($catTrans->name ?? '') . ' categories');
                    $subtext = $catTrans->faq_explore_subtext ?? '';
                    break;
            }
        }

        if (in_array($fieldKey, ['category_faq_search', 'faq_search_placeholder', 'category_discussions_prompt_placeholder', 'discussions_prompt_placeholder'], true)) {
            $headline = self::cleanPlaceholder($headline);
            return [
                'headline' => $headline,
                'subtext' => $subtext,
                'template' => $template,
                'option_number' => $optionNumber,
            ];
        } else {
            $headline = self::cleanHeading($headline);
            return [
                'headline' => $headline,
                'subtext' => $subtext,
                'template' => $template,
                'option_number' => $optionNumber,
            ];
        }
    }

    /**
     * Resolves Feature H1 headline using assigned template.
     */
    public static function resolveFeatureH1(Feature $feature, ?Category $category = null, int $langId = 1): array
    {
        $template = self::getTemplateForResolution('feature', $feature->id, 'feature_h1', $langId, 'features');

        $headline = '';
        $optionNumber = null;

        if ($template) {
            $headline = self::replacePlaceholders($template->headline, $category, $feature, $langId);
            $optionNumber = $template->option_number;
        }

        // Fallback default
        if (empty($headline)) {
            $catName = $category ? (self::getCategoryTranslation($category, $langId)?->name ?? $category->name ?? '') : '';
            $featName = $feature->translations?->name ?? $feature->name ?? '';
            $headline = 'Best ' . $catName . ' with ' . $featName . ' ' . date('Y');
        }

        return [
            'headline' => self::cleanHeading($headline),
            'template' => $template,
            'option_number' => $optionNumber,
        ];
    }

    /**
     * Resolves the Feature introduction paragraphs merging individual text with template.
     */
    public static function resolveFeatureIntro(Feature $feature, ?Category $category = null, ?string $individualIntro = null, int $langId = 1): string
    {
        $template = self::getTemplateForResolution('feature', $feature->id, 'header_intro', $langId, 'features');

        if (!$template && $category) {
            $template = self::getTemplateForResolution('category', $category->id, 'header_intro', $langId, 'category');
        }

        if (!$template) {
            return $individualIntro ?: '<p>Browse and compare the best options</p>';
        }

        return self::formatHeaderIntro(
            $individualIntro ?? '',
            self::replacePlaceholders($template->headline, $category, $feature, $langId) ?? '',
            self::replacePlaceholders($template->subtext, $category, $feature, $langId) ?? ''
        );
    }

    /**
     * Resolves a feature section headline and subtext using assigned template with fallback.
     */
    public static function resolveFeatureSection(Feature $feature, ?Category $category, string $fieldKey, int $langId = 1): array
    {
        // When langId > 1, check if a dedicated translation exists for this feature page section
        if ($langId > 1) {
            $secTrans = EntitySectionTranslation::where('entity_type', 'feature')
                ->where('entity_id', $feature->id)
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('status', EntitySectionTranslation::STATUS_COMPLETED)
                ->first();
            if ($secTrans && (!empty($secTrans->translated_headline) || !empty($secTrans->translated_subtext))) {
                return [
                    'headline'      => self::cleanHeading($secTrans->translated_headline),
                    'subtext'       => $secTrans->translated_subtext ?? '',
                    'template'      => null,
                    'option_number' => null,
                ];
            }
        }

        $template = self::getTemplateForResolution('feature', $feature->id, $fieldKey, $langId, 'features');

        if (!$template && $fieldKey === 'top_10_under_10') {
            $template = self::getTemplateForResolution('feature', $feature->id, 'top_10', $langId, 'features');
        } elseif (!$template && $fieldKey === 'pros_cons_under_10') {
            $template = self::getTemplateForResolution('feature', $feature->id, 'pros_cons', $langId, 'features');
        }

        $headline = '';
        $subtext = '';
        $optionNumber = null;

        if ($template) {
            $headline = self::replacePlaceholders($template->headline, $category, $feature, $langId);
            $subtext = self::replacePlaceholders($template->subtext, $category, $feature, $langId);
            $optionNumber = $template->option_number;
        }

        if ($fieldKey === 'view_all_link' && empty(trim($headline))) {
            $headline = self::replacePlaceholders('View all [entities1_lc]', $category, $feature, $langId);
        }

        return [
            'headline' => $headline,
            'subtext' => $subtext,
            'template' => $template,
            'option_number' => $optionNumber,
        ];
    }

    /**
     * Resolves rating texts for a business across all default criteria,
     * checking primary subcategory first, then parent category, then global default.
     */
    public static function resolveBusinessRatingTexts(\App\Models\Business $business, int $langId = 1): array
    {
        $result = [];
        $defaultCriteria = \App\Models\DefaultRatingCriteria::orderBy('sort_order', 'asc')->get();
        $existingManualTexts = \App\Models\BusinessRatingText::where('business_id', $business->id)->get()->keyBy('criteria_key');

        $parentCat = $business->category;
        $primarySubcat = null;
        if ($parentCat && $business->subCategories) {
            $primarySubcat = $business->subCategories->first(fn($sc) => (int)$sc->parent_id === (int)$parentCat->id);
        }
        if (!$primarySubcat && $business->subCategories) {
            $primarySubcat = $business->subCategories->first();
        }
        if (!$parentCat && $primarySubcat?->parent_id) {
            $parentCat = $primarySubcat->parent;
        }

        $reviews = $business->reviews ? $business->reviews->whereIn('status', ['published', 'active']) : collect();
        $averageRating = floatval($business->admin_rating > 0 ? $business->admin_rating : 4.0);

        $scoresLoaded = false;
        foreach ($defaultCriteria as $crit) {
            $critKey = $crit->key;
            $critId = $crit->id;

            // 1. If manual override exists, preserve it
            $manual = $existingManualTexts->get($critKey);
            if ($manual && (!empty($manual->intro_text) || !empty($manual->end_text))) {
                $result[$critKey] = [
                    'intro_text' => $manual->intro_text,
                    'end_text'   => $manual->end_text,
                ];
                continue;
            }

            // 2. Determine criterion score
            $critScore = 0.0;
            if ($reviews->isNotEmpty()) {
                // Batch the first time a non-manual criterion needs the review scores.
                if (!$scoresLoaded) {
                    (new \Illuminate\Database\Eloquent\Collection($reviews))->loadMissing('ratings.criteria');
                    $scoresLoaded = true;
                }
                $scores = [];
                foreach ($reviews as $rev) {
                    $rMatch = $rev->ratings->first(fn($r) => optional($r->criteria)->default_key === $critKey || strtolower((string) optional($r->criteria)->name) === strtolower($crit->name));
                    if ($rMatch && $rMatch->rating > 0) {
                        $scores[] = floatval($rMatch->rating);
                    }
                }
                if (!empty($scores)) {
                    $critScore = array_sum($scores) / count($scores);
                }
            }
            if ($critScore <= 0) {
                $critScore = $averageRating > 0 ? $averageRating : 4.0;
            }

            // 3. Map score to range
            $rangeKey = self::getCriteriaRangeKeyForRating($critScore);
            $fieldKey = "criteria_{$critId}_range_{$rangeKey}";

            // 4. Resolve Template with Hierarchy:
            // a) Subcategory override
            $template = null;
            if ($primarySubcat) {
                $subcatSection = "criteria_ratings_{$critId}_cat_{$primarySubcat->id}";
                $template = ContentTemplate::where('section_group', $subcatSection)
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', $langId)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc')
                    ->first();
                if (!$template && $langId !== 1) {
                    $template = ContentTemplate::where('section_group', $subcatSection)
                        ->where('field_key', $fieldKey)
                        ->where('lang_id', 1)
                        ->where('is_active', true)
                        ->orderBy('option_number', 'asc')
                        ->first();
                }
            }

            // b) Parent Category
            if (!$template && $parentCat) {
                $parentSection = "criteria_ratings_{$critId}_cat_{$parentCat->id}";
                $template = ContentTemplate::where('section_group', $parentSection)
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', $langId)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc')
                    ->first();
                if (!$template && $langId !== 1) {
                    $template = ContentTemplate::where('section_group', $parentSection)
                        ->where('field_key', $fieldKey)
                        ->where('lang_id', 1)
                        ->where('is_active', true)
                        ->orderBy('option_number', 'asc')
                        ->first();
                }
            }

            // c) Global Default
            if (!$template) {
                $globalSection = "criteria_ratings_{$critId}";
                $template = ContentTemplate::where('section_group', $globalSection)
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', $langId)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc')
                    ->first();
                if (!$template && $langId !== 1) {
                    $template = ContentTemplate::where('section_group', $globalSection)
                        ->where('field_key', $fieldKey)
                        ->where('lang_id', 1)
                        ->where('is_active', true)
                        ->orderBy('option_number', 'asc')
                        ->first();
                }
            }

            // 5. Replace placeholders (prioritize primary business category)
            $activeCategory = $business->category ?? $primarySubcat;
            $headline = '';
            $subtext = '';
            if ($template) {
                $headline = self::replacePlaceholders($template->headline, $activeCategory, null, $langId, $business);
                $subtext = self::replacePlaceholders($template->subtext, $activeCategory, null, $langId, $business);
            }

            $under10Text = ($critId === 1 || $critKey === 'features')
                ? self::resolveCriteriaUnder10Text($business, $critId, $langId)
                : '';

            $result[$critKey] = [
                'intro_text'    => $headline,
                'end_text'      => $subtext,
                'under_10_text' => $under10Text,
            ];
        }

        // Custom criteria can also have manual text without a default template.
        foreach ($existingManualTexts as $key => $manual) {
            if (!isset($result[$key]) && ($manual->intro_text || $manual->end_text)) {
                $result[$key] = [
                    'intro_text' => $manual->intro_text ?? '',
                    'end_text' => $manual->end_text ?? '',
                    'under_10_text' => '',
                ];
            }
        }

        return $result;
    }

    /**
     * Resolves under-10 reviews template text for a rating criterion (Features).
     */
    public static function resolveCriteriaUnder10Text(\App\Models\Business $business, int $criteriaId = 1, int $langId = 1): string
    {
        $parentCat = $business->category;
        $primarySubcat = null;
        if ($parentCat && $business->subCategories) {
            $primarySubcat = $business->subCategories->first(fn($sc) => (int)$sc->parent_id === (int)$parentCat->id);
        }
        if (!$primarySubcat && $business->subCategories) {
            $primarySubcat = $business->subCategories->first();
        }
        if (!$parentCat && $primarySubcat?->parent_id) {
            $parentCat = $primarySubcat->parent;
        }

        $fieldKey = "criteria_{$criteriaId}_under_10";
        $templates = collect();

        // 1. Subcategory override (only if subcategory belongs to parentCat or if business has no parentCat)
        if ($primarySubcat && (!$parentCat || (int)$primarySubcat->parent_id === (int)$parentCat->id)) {
            $subcatSection = "criteria_ratings_{$criteriaId}_cat_{$primarySubcat->id}";
            $templates = ContentTemplate::where('section_group', $subcatSection)
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('is_active', true)
                ->orderBy('option_number', 'asc')
                ->get();
            if ($templates->isEmpty() && $langId !== 1) {
                $templates = ContentTemplate::where('section_group', $subcatSection)
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', 1)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc')
                    ->get();
            }
        }

        // 2. Parent Category override
        if ($templates->isEmpty() && $parentCat) {
            $parentSection = "criteria_ratings_{$criteriaId}_cat_{$parentCat->id}";
            $templates = ContentTemplate::where('section_group', $parentSection)
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('is_active', true)
                ->orderBy('option_number', 'asc')
                ->get();
            if ($templates->isEmpty() && $langId !== 1) {
                $templates = ContentTemplate::where('section_group', $parentSection)
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', 1)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc')
                    ->get();
            }
        }

        // 3. Global Default
        if ($templates->isEmpty()) {
            $globalSection = "criteria_ratings_{$criteriaId}";
            $templates = ContentTemplate::where('section_group', $globalSection)
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('is_active', true)
                ->orderBy('option_number', 'asc')
                ->get();
            if ($templates->isEmpty() && $langId !== 1) {
                $templates = ContentTemplate::where('section_group', $globalSection)
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', 1)
                    ->where('is_active', true)
                    ->orderBy('option_number', 'asc')
                    ->get();
            }
        }

        if ($templates->isEmpty()) {
            $bName = $business->translations->first()->name ?? $business->name ?? 'this provider';
            return '<p>Features and capabilities are compiled from publicly available sources and official specifications, as ' . $bName . ' currently has fewer than 10 verified community reviews.</p>';
        }

        $count = $templates->count();
        $template = $count > 1 ? $templates[$business->id % $count] : $templates->first();

        // Prioritize the business primary category for placeholder replacement (e.g. web hosting providers)
        $activeCategory = $business->category ?? $primarySubcat;
        $rawText = !empty($template->subtext) ? $template->subtext : ($template->headline ?? '');
        return self::replacePlaceholders($rawText, $activeCategory, null, $langId, $business);
    }

    /**
     * Resolves a business page template section headline and subtext using assigned/default template.
     */
    public static function resolveBusinessSection(\App\Models\Business $business, string $fieldKey, int $langId = 1, array $extraTags = []): array
    {
        if ($fieldKey === 'business_discussions_prompt_placeholder') {
            $fieldKey = 'discussions_prompt_placeholder';
        }
        if ($fieldKey === 'business_discussions_empty_headline') {
            $fieldKey = 'discussions_empty_headline';
        }

        // When langId > 1, check if a dedicated translation exists for this business page section
        if ($langId > 1) {
            $secTrans = EntitySectionTranslation::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('status', EntitySectionTranslation::STATUS_COMPLETED)
                ->first();
            if ($secTrans && (!empty($secTrans->translated_headline) || !empty($secTrans->translated_subtext))) {
                return [
                    'headline'      => in_array($fieldKey, ['faq_search', 'faq_search_placeholder', 'discussions_prompt_placeholder', 'faq_discussions_prompt_placeholder', 'business_discussions_prompt_placeholder', 'compare_search_placeholder', 'compare_discussions_prompt_placeholder', 'reviews_discussions_prompt_placeholder'], true)
                        ? self::cleanPlaceholder($secTrans->translated_headline)
                        : self::cleanHeading($secTrans->translated_headline),
                    'subtext'       => $secTrans->translated_subtext ?? '',
                    'template'      => null,
                    'option_number' => null,
                ];
            }
        }

        $category = $business->category ?? $business->subCategories->first();

        // Check if there is an explicit assignment for this specific field_key
        $hasExplicitAsgn = ContentTemplateAssignment::where('entity_type', 'business')
            ->where('entity_id', $business->id)
            ->where('lang_id', $langId)
            ->where('field_key', $fieldKey)
            ->exists();

        // Cross-section fallback: if reviews_pros_cons_under_10 has no explicit lock, check profile_pros_cons_under_10
        if (!$hasExplicitAsgn && $fieldKey === 'reviews_pros_cons_under_10') {
            $hasProfileAsgn = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'profile_pros_cons_under_10')
                ->exists();
            if ($hasProfileAsgn) {
                $profTpl = self::getTemplateForResolution('business', $business->id, 'profile_pros_cons_under_10', $langId, 'business_profile');
                if ($profTpl) {
                    $headline = self::replacePlaceholders($profTpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = self::replacePlaceholders($profTpl->subtext, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $profTpl,
                        'option_number' => $profTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if profile_faqs has no explicit lock, check faqs_h1 from business_faqs
        if (!$hasExplicitAsgn && $fieldKey === 'profile_faqs') {
            $hasFaqAsgn = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'faqs_h1')
                ->exists();
            if ($hasFaqAsgn) {
                $faqH1Tpl = self::getTemplateForResolution('business', $business->id, 'faqs_h1', $langId, 'business_faqs');
                $faqSubTpl = self::getTemplateForResolution('business', $business->id, 'faqs_subtext', $langId, 'business_faqs');
                if ($faqH1Tpl) {
                    $headline = self::replacePlaceholders($faqH1Tpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = $faqSubTpl ? self::replacePlaceholders($faqSubTpl->headline ?: $faqSubTpl->subtext, $category, null, $langId, $business, $extraTags) : '';
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $faqH1Tpl,
                        'option_number' => $faqH1Tpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if profile_discussions_empty_headline has no explicit lock, check discussions_empty_headline
        if (!$hasExplicitAsgn && $fieldKey === 'profile_discussions_empty_headline') {
            $hasDiscEmpty = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'discussions_empty_headline')
                ->exists();
            if ($hasDiscEmpty) {
                $emptyTpl = self::getTemplateForResolution('business', $business->id, 'discussions_empty_headline', $langId, 'business_discussions');
                if ($emptyTpl) {
                    $headline = self::replacePlaceholders($emptyTpl->headline, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => '',
                        'template' => $emptyTpl,
                        'option_number' => $emptyTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if profile_discussions_prompt_placeholder has no explicit lock, check discussions_prompt_placeholder
        if (!$hasExplicitAsgn && $fieldKey === 'profile_discussions_prompt_placeholder') {
            $hasDiscPrompt = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'discussions_prompt_placeholder')
                ->exists();
            if ($hasDiscPrompt) {
                $promptTpl = self::getTemplateForResolution('business', $business->id, 'discussions_prompt_placeholder', $langId, 'business_discussions');
                if ($promptTpl) {
                    $headline = self::replacePlaceholders($promptTpl->headline, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanPlaceholder($headline),
                        'subtext' => '',
                        'template' => $promptTpl,
                        'option_number' => $promptTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if faq_page_discussions has no explicit lock, check profile_discussions
        if (!$hasExplicitAsgn && $fieldKey === 'faq_page_discussions') {
            $hasProfDisc = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'profile_discussions')
                ->exists();
            if ($hasProfDisc) {
                $profDiscTpl = self::getTemplateForResolution('business', $business->id, 'profile_discussions', $langId, 'business_profile');
                if ($profDiscTpl) {
                    $headline = self::replacePlaceholders($profDiscTpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = self::replacePlaceholders($profDiscTpl->subtext, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $profDiscTpl,
                        'option_number' => $profDiscTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if faq_discussions_prompt_placeholder has no explicit lock, check discussions_prompt_placeholder
        if (!$hasExplicitAsgn && $fieldKey === 'faq_discussions_prompt_placeholder') {
            $hasPromptDisc = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'discussions_prompt_placeholder')
                ->exists();
            if ($hasPromptDisc) {
                $promptTpl = self::getTemplateForResolution('business', $business->id, 'discussions_prompt_placeholder', $langId, 'business_discussions');
                if ($promptTpl) {
                    $headline = self::replacePlaceholders($promptTpl->headline, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanPlaceholder($headline),
                        'subtext' => '',
                        'template' => $promptTpl,
                        'option_number' => $promptTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if compare_page_discussions has no explicit lock, check profile_discussions
        if (!$hasExplicitAsgn && $fieldKey === 'compare_page_discussions') {
            $hasProfDisc = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'profile_discussions')
                ->exists();
            if ($hasProfDisc) {
                $profDiscTpl = self::getTemplateForResolution('business', $business->id, 'profile_discussions', $langId, 'business_profile');
                if ($profDiscTpl) {
                    $headline = self::replacePlaceholders($profDiscTpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = self::replacePlaceholders($profDiscTpl->subtext, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $profDiscTpl,
                        'option_number' => $profDiscTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if compare_discussions_prompt_placeholder has no explicit lock, check discussions_prompt_placeholder
        if (!$hasExplicitAsgn && $fieldKey === 'compare_discussions_prompt_placeholder') {
            $hasPromptDisc = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'discussions_prompt_placeholder')
                ->exists();
            if ($hasPromptDisc) {
                $promptTpl = self::getTemplateForResolution('business', $business->id, 'discussions_prompt_placeholder', $langId, 'business_discussions');
                if ($promptTpl) {
                    $headline = self::replacePlaceholders($promptTpl->headline, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanPlaceholder($headline),
                        'subtext' => '',
                        'template' => $promptTpl,
                        'option_number' => $promptTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if reviews_user_reviews has no explicit lock, check profile_reviews
        if (!$hasExplicitAsgn && $fieldKey === 'reviews_user_reviews') {
            $hasProfRev = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'profile_reviews')
                ->exists();
            if ($hasProfRev) {
                $profRevTpl = self::getTemplateForResolution('business', $business->id, 'profile_reviews', $langId, 'business_profile');
                if ($profRevTpl) {
                    $headline = self::replacePlaceholders($profRevTpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = self::replacePlaceholders($profRevTpl->subtext, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $profRevTpl,
                        'option_number' => $profRevTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if reviews_page_discussions has no explicit lock, check profile_discussions
        if (!$hasExplicitAsgn && $fieldKey === 'reviews_page_discussions') {
            $hasProfDisc = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'profile_discussions')
                ->exists();
            if ($hasProfDisc) {
                $profDiscTpl = self::getTemplateForResolution('business', $business->id, 'profile_discussions', $langId, 'business_profile');
                if ($profDiscTpl) {
                    $headline = self::replacePlaceholders($profDiscTpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = self::replacePlaceholders($profDiscTpl->subtext, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $profDiscTpl,
                        'option_number' => $profDiscTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if reviews_discussions_prompt_placeholder has no explicit lock, check discussions_prompt_placeholder
        if (!$hasExplicitAsgn && $fieldKey === 'reviews_discussions_prompt_placeholder') {
            $hasPromptDisc = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'discussions_prompt_placeholder')
                ->exists();
            if ($hasPromptDisc) {
                $promptTpl = self::getTemplateForResolution('business', $business->id, 'discussions_prompt_placeholder', $langId, 'business_discussions');
                if ($promptTpl) {
                    $headline = self::replacePlaceholders($promptTpl->headline, $category, null, $langId, $business, $extraTags);
                    return [
                        'headline' => self::cleanPlaceholder($headline),
                        'subtext' => '',
                        'template' => $promptTpl,
                        'option_number' => $promptTpl->option_number,
                    ];
                }
            }
        }

        // Cross-section fallback: if profile_alternatives has no explicit lock, check alternatives_h1 from business_alternatives
        if (!$hasExplicitAsgn && $fieldKey === 'profile_alternatives') {
            $hasAltAsgn = ContentTemplateAssignment::where('entity_type', 'business')
                ->where('entity_id', $business->id)
                ->where('lang_id', $langId)
                ->where('field_key', 'alternatives_h1')
                ->exists();
            if ($hasAltAsgn) {
                $altH1Tpl = self::getTemplateForResolution('business', $business->id, 'alternatives_h1', $langId, 'business_alternatives');
                $altSubTpl = self::getTemplateForResolution('business', $business->id, 'alternatives_subtext', $langId, 'business_alternatives');
                if ($altH1Tpl) {
                    $headline = self::replacePlaceholders($altH1Tpl->headline, $category, null, $langId, $business, $extraTags);
                    $subtext = $altSubTpl ? self::replacePlaceholders($altSubTpl->headline ?: $altSubTpl->subtext, $category, null, $langId, $business, $extraTags) : '';
                    return [
                        'headline' => self::cleanHeading($headline),
                        'subtext' => $subtext,
                        'template' => $altH1Tpl,
                        'option_number' => $altH1Tpl->option_number,
                    ];
                }
            }
        }

        $template = self::getTemplateForResolution('business', $business->id, $fieldKey, $langId);

        $headline = '';
        $subtext = '';
        $optionNumber = null;

        if ($template) {
            $headline = self::replacePlaceholders($template->headline, $category, null, $langId, $business, $extraTags);
            $subtext = self::replacePlaceholders($template->subtext, $category, null, $langId, $business, $extraTags);
            $optionNumber = $template->option_number;
        }

        if (in_array($fieldKey, ['faq_search', 'faq_search_placeholder', 'discussions_prompt_placeholder', 'faq_discussions_prompt_placeholder', 'business_discussions_prompt_placeholder', 'compare_search_placeholder', 'compare_discussions_prompt_placeholder', 'reviews_discussions_prompt_placeholder'], true)) {
            return [
                'headline' => self::cleanPlaceholder($headline),
                'subtext' => $subtext,
                'template' => $template,
                'option_number' => $optionNumber,
            ];
        }

        return [
            'headline' => self::cleanHeading($headline),
            'subtext' => $subtext,
            'template' => $template,
            'option_number' => $optionNumber,
        ];
    }
    /**
     * Resolves an A vs B comparison page template section with placeholders replaced.
     */
    public static function resolveComparisonSection(?Category $category, $businesses, string $fieldKey, int $langId = 1, array $extraTags = []): array
    {
        $bizCollection = is_iterable($businesses) ? collect($businesses) : collect();

        $bizNames = [];
        foreach ($bizCollection as $b) {
            $trans = $b->translations ?? collect();
            $t = is_iterable($trans) ? collect($trans)->firstWhere('lang_id', $langId) : null;
            if (!$t && is_iterable($trans)) {
                $t = collect($trans)->first();
            }
            $name = $t->name ?? ($b->name ?? '');
            if (!empty($name)) {
                $bizNames[] = $name;
            }
        }

        $b1 = $bizNames[0] ?? '';
        $b2 = $bizNames[1] ?? '';
        $b3 = $bizNames[2] ?? '';
        $b4 = $bizNames[3] ?? '';
        $bVs = !empty($bizNames) ? implode(' vs ', $bizNames) : '';
        $bList = !empty($bizNames) ? implode(', ', $bizNames) : '';

        $firstBiz = $bizCollection->first();
        if (!$category && $firstBiz && $firstBiz->category) {
            $category = $firstBiz->category;
        }

        $template = null;
        $optionNumber = 1;
        if ($category) {
            $template = self::getTemplateForResolution('category', $category->id, $fieldKey, $langId, 'comparison');
        } else {
            $template = ContentTemplate::where('section_group', 'comparison')
                ->where('field_key', $fieldKey)
                ->where('lang_id', $langId)
                ->where('option_number', 1)
                ->first();
            if (!$template && $langId !== 1) {
                $template = ContentTemplate::where('section_group', 'comparison')
                    ->where('field_key', $fieldKey)
                    ->where('lang_id', 1)
                    ->where('option_number', 1)
                    ->first();
            }
        }

        if ($template) {
            $optionNumber = $template->option_number;
        }

        $compExtraTags = array_merge([
            '[business]'       => $b1,
            '[business_cap]'   => ucfirst($b1),
            '[business1]'      => $b1,
            '[business2]'      => $b2,
            '[business3]'      => $b3,
            '[business4]'      => $b4,
            '[business1_cap]'  => ucfirst($b1),
            '[business2_cap]'  => ucfirst($b2),
            '[business_vs]'    => $bVs,
            '[businesses]'     => $bVs,
            '[business_list]'  => $bList,
        ], $extraTags);

        if ($template) {
            $headline = self::replacePlaceholders($template->headline, $category, null, $langId, $firstBiz, $compExtraTags);
            if ($fieldKey === 'comparison_fit') {
                $subtext = $template->subtext ?? 'Consider [business] if…';
            } else {
                $subtext  = self::replacePlaceholders($template->subtext, $category, null, $langId, $firstBiz, $compExtraTags);
            }

            // Clean up possible dangling "vs " if business2 is missing
            if (empty($b2)) {
                $headline = preg_replace('/\s+vs\s*$/i', '', $headline);
                $subtext = preg_replace('/\s+vs\s*$/i', '', $subtext);
            }

            if ($fieldKey === 'comparison_h1' && $bizCollection->isNotEmpty()) {
                $shortDescs = [];
                foreach ($bizCollection as $b) {
                    $trans = $b->translations ?? collect();
                    $t = is_iterable($trans) ? collect($trans)->firstWhere('lang_id', $langId) : null;
                    if (!$t && is_iterable($trans)) {
                        $t = collect($trans)->first();
                    }
                    $sDesc = trim(strip_tags((string)($t?->short_description ?? '')));
                    if (empty($sDesc) && isset($b->id)) {
                        $dbTrans = \App\Models\BusinessTranslation::where('business_id', $b->id)
                            ->where('lang_id', $langId)
                            ->first()
                            ?: \App\Models\BusinessTranslation::where('business_id', $b->id)->first();
                        $sDesc = trim(strip_tags((string)($dbTrans?->short_description ?? '')));
                    }
                    if (!empty($sDesc)) {
                        if (!in_array(substr($sDesc, -1), ['.', '!', '?'])) {
                            $sDesc .= '.';
                        }
                        $shortDescs[] = $sDesc;
                    }
                }

                if (!empty($shortDescs)) {
                    $extraText = implode(' ', $shortDescs);
                    if (preg_match('/^(.*)(<\/p>\s*)$/is', $subtext, $pMatches)) {
                        $subtext = rtrim($pMatches[1]) . ' ' . $extraText . $pMatches[2];
                    } else {
                        $subtext = rtrim($subtext) . (empty($subtext) ? '' : ' ') . $extraText;
                    }
                }
            }

            return [
                'headline'      => self::cleanHeading($headline),
                'subtext'       => $subtext,
                'template'      => $template,
                'option_number' => $optionNumber,
            ];
        }

        // Hardcoded fallbacks if no template exists in DB
        $headline = '';
        $subtext = '';
        if ($fieldKey === 'comparison_h1') {
            $headline = !empty($bVs) ? "{$bVs}: Comparison" : 'Businesses Comparison';
            $catName = $category ? ($category->translations?->firstWhere('lang_id', $langId)?->name ?? $category->name) : '';
            $subtext = !empty($catName)
                ? "Learn more from our team about {$catName} pricing, features, and user ratings in our side-by-side comparison guide."
                : "Learn more from our team about top software and services pricing, features, and user ratings in our side-by-side comparison guide.";

            if ($bizCollection->isNotEmpty()) {
                $shortDescs = [];
                foreach ($bizCollection as $b) {
                    $trans = $b->translations ?? collect();
                    $t = is_iterable($trans) ? collect($trans)->firstWhere('lang_id', $langId) : null;
                    if (!$t && is_iterable($trans)) {
                        $t = collect($trans)->first();
                    }
                    $sDesc = trim(strip_tags((string)($t?->short_description ?? '')));
                    if (empty($sDesc) && isset($b->id)) {
                        $dbTrans = \App\Models\BusinessTranslation::where('business_id', $b->id)
                            ->where('lang_id', $langId)
                            ->first()
                            ?: \App\Models\BusinessTranslation::where('business_id', $b->id)->first();
                        $sDesc = trim(strip_tags((string)($dbTrans?->short_description ?? '')));
                    }
                    if (!empty($sDesc)) {
                        if (!in_array(substr($sDesc, -1), ['.', '!', '?'])) {
                            $sDesc .= '.';
                        }
                        $shortDescs[] = $sDesc;
                    }
                }
                if (!empty($shortDescs)) {
                    $subtext = rtrim($subtext) . ' ' . implode(' ', $shortDescs);
                }
            }
        } elseif ($fieldKey === 'comparison_what_is') {
            $headline = !empty($b1) ? "What is {$b1}?" : 'What is this business?';
        } elseif ($fieldKey === 'comparison_usps') {
            $headline = !empty($b1) ? "Why choose {$b1}?" : 'Why choose this provider?';
        } elseif ($fieldKey === 'comparison_pros_cons') {
            $headline = 'Pros and cons';
            $subtext = !empty($bVs) ? "Compare the key advantages and disadvantages of {$bVs}." : '';
        } elseif ($fieldKey === 'comparison_reviews') {
            $headline = 'Reviews';
            $subtext = !empty($bVs) ? "Authentic customer reviews and ratings for {$bVs}." : '';
        } elseif ($fieldKey === 'comparison_alternatives') {
            $headline = 'Alternatives';
            $subtext = !empty($bVs) ? "Explore top-rated alternatives to {$bVs}." : '';
        } elseif ($fieldKey === 'comparison_fit') {
            $headline = 'Which option fits your needs?';
            $subtext = 'Consider [business] if…';
        } elseif ($fieldKey === 'comparison_features') {
            $headline = 'Compare features';
            $subtext = 'Explore the features and capabilities offered by each provider. Switch between feature groups to compare the areas most relevant to you.';
        }

        return [
            'headline'      => self::cleanHeading($headline),
            'subtext'       => $subtext,
            'template'      => null,
            'option_number' => 1,
        ];
    }

    /**
     * Read-only, cached content resolver for the Claim Business page.
     * Never writes to the database during public GET requests.
     *
     * @return array<string, array{headline: string, subtext: string}>
     */
    public static function resolveClaimBusinessContent(int $langId = 1): array
    {
        $langId = $langId > 0 ? $langId : 1;
        $version = \Illuminate\Support\Facades\Cache::rememberForever(
            'content_tpl_claim_business_ver',
            fn () => 'v1'
        );
        $cacheKey = "content_tpl_claim_business_{$version}_{$langId}";

        return \Illuminate\Support\Facades\Cache::remember($cacheKey, 3600, function () use ($langId) {
            $resolved = self::CLAIM_BUSINESS_DEFAULTS;

            try {
                $rows = ContentTemplate::where('section_group', 'claim_business')
                    ->where('is_active', true)
                    ->whereIn('lang_id', array_values(array_unique([$langId, 1])))
                    ->orderBy('option_number', 'asc')
                    ->get();

                $byKeyLang = [];
                foreach ($rows as $row) {
                    if (!isset($byKeyLang[$row->field_key][(int) $row->lang_id])) {
                        $byKeyLang[$row->field_key][(int) $row->lang_id] = $row;
                    }
                }

                foreach (array_keys(self::CLAIM_BUSINESS_DEFAULTS) as $fieldKey) {
                    $tpl = $byKeyLang[$fieldKey][$langId] ?? $byKeyLang[$fieldKey][1] ?? null;
                    if ($tpl) {
                        if ($tpl->headline !== null && trim((string) $tpl->headline) !== '') {
                            $resolved[$fieldKey]['headline'] = trim((string) $tpl->headline);
                        }
                        if ($tpl->subtext !== null && trim((string) $tpl->subtext) !== '') {
                            $resolved[$fieldKey]['subtext'] = trim((string) $tpl->subtext);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Keep static defaults safely if cache/DB is temporarily unavailable.
            }

            return $resolved;
        });
    }

    /**
     * Invalidate cached Claim Business page content after admin CRUD changes.
     */
    public static function invalidateClaimBusinessCache(): void
    {
        \Illuminate\Support\Facades\Cache::forever(
            'content_tpl_claim_business_ver',
            'v_' . bin2hex(random_bytes(6))
        );
    }
}
