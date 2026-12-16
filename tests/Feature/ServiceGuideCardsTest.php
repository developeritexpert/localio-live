<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Services\ContentTemplateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class ServiceGuideCardsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_parse_service_guide_items_splits_standard_headings_and_preserves_body(): void
    {
        $html = '<h3>First question?</h3><p><strong>Plan A</strong> answers the first question.</p>'
            . '<h3>Second question?</h3><p><strong>Plan B</strong> answers part 1.</p><p>More details.</p>';

        $items = ContentTemplateService::parseServiceGuideItems($html);

        $this->assertCount(2, $items);
        $this->assertSame('First question?', $items[0]['heading']);
        $this->assertStringContainsString('<strong>Plan A</strong>', $items[0]['body']);
        $this->assertSame('Second question?', $items[1]['heading']);
        $this->assertStringContainsString('More details.', $items[1]['body']);
    }

    public function test_parse_service_guide_items_handles_legacy_markers_and_headingless_text(): void
    {
        $legacy = "[headline]Legacy One[/headline]<br><p>Body one</p>\n### Markdown Two\n<p>Body two</p>";
        $items = ContentTemplateService::parseServiceGuideItems($legacy);

        $this->assertCount(2, $items);
        $this->assertSame('Legacy One', $items[0]['heading']);
        $this->assertSame('Markdown Two', $items[1]['heading']);

        $plain = '<p>Plain standalone guide paragraph without headings.</p>';
        $plainItems = ContentTemplateService::parseServiceGuideItems($plain);
        $this->assertCount(1, $plainItems);
        $this->assertSame('', $plainItems[0]['heading']);
        $this->assertStringContainsString('Plain standalone guide paragraph', $plainItems[0]['body']);

        $this->assertSame([], ContentTemplateService::parseServiceGuideItems('<p><br></p>'));
    }

    public function test_product_detail_renders_service_guide_cards_without_outer_box(): void
    {
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => 'Guide Cat',
            'slug'        => 'guide-cat-' . uniqid(),
        ]);

        $slug = 'guide-biz-' . uniqid();
        $biz = Business::create([
            'status'               => 1,
            'created_by'           => 1,
            'active_all_countries' => 1,
            'category_id'          => $cat->id,
        ]);
        BusinessTranslation::create([
            'business_id'        => $biz->id,
            'lang_id'            => 1,
            'name'               => 'Guide Biz',
            'slug'               => $slug,
            'description'        => '<p>Overview text</p>',
            'service_guide_html' => '<h3>Q1?</h3><p>Answer 1.</p><h3>Q2?</h3><p>Answer 2.</p><h3>Q3?</h3><p>Answer 3.</p>',
        ]);

        $resp = $this->get('/en-us/' . $slug);
        $resp->assertStatus(200);
        $html = $resp->getContent();

        $this->assertStringContainsString('service-guide-grid', $html);
        $this->assertSame(3, substr_count($html, '<div class="service-guide-card">'));
        $this->assertStringNotContainsString('<div class="service-guide-box">', $html);
        $this->assertStringContainsString('id="section-services"', $html);
        $this->assertNotFalse(Blade::compileString(file_get_contents(resource_path('views/User/product/product_detail.blade.php'))));
    }
}
