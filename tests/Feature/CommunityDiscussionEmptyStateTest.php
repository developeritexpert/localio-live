<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessDiscussion;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CommunityDiscussionEmptyStateTest extends TestCase
{
    use DatabaseTransactions;

    public function test_zero_discussions_hides_zero_count_and_renders_unified_empty_card(): void
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => 'Disc Cat',
            'slug'        => 'disc-cat-' . uniqid(),
        ]);

        $slug = 'disc-empty-biz-' . uniqid();
        $biz = Business::create([
            'status'               => 1,
            'created_by'           => $admin->id,
            'active_all_countries' => 1,
            'category_id'          => $cat->id,
        ]);
        BusinessTranslation::create([
            'business_id' => $biz->id,
            'lang_id'     => 1,
            'name'        => 'EmptyDiscBiz',
            'slug'        => $slug,
            'description' => '<p>Overview</p>',
        ]);
        $biz->languages()->sync([1]);

        $resp = $this->get('/en-us/' . $slug);
        $resp->assertStatus(200);
        $html = $resp->getContent();

        $this->assertStringContainsString('discussion-empty-card', $html);
        $this->assertStringContainsString('Be the first to start a discussion!', $html);
        $this->assertStringContainsString('Your questions and experiences could help other users.', $html);
        $this->assertStringNotContainsString('EmptyDiscBiz discussions (0)', $html);
        $this->assertStringNotContainsString('<div class="discussions-preview-list" id="previewDiscussionsList">', $html);
    }

    public function test_active_discussions_keep_count_and_standard_list_card(): void
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => 'Disc Active Cat',
            'slug'        => 'disc-active-cat-' . uniqid(),
        ]);

        $slug = 'disc-active-biz-' . uniqid();
        $biz = Business::create([
            'status'               => 1,
            'created_by'           => $admin->id,
            'active_all_countries' => 1,
            'category_id'          => $cat->id,
        ]);
        BusinessTranslation::create([
            'business_id' => $biz->id,
            'lang_id'     => 1,
            'name'        => 'ActiveDiscBiz',
            'slug'        => $slug,
            'description' => '<p>Overview</p>',
        ]);
        $biz->languages()->sync([1]);

        BusinessDiscussion::create([
            'business_id' => $biz->id,
            'user_id'     => $admin->id,
            'title'       => 'First sample thread?',
            'content'     => 'Looking for details.',
            'status'      => 'active',
        ]);

        $resp = $this->get('/en-us/' . $slug);
        $resp->assertStatus(200);
        $html = $resp->getContent();

        $this->assertStringContainsString('(1)', $html);
        $this->assertStringContainsString('id="previewDiscussionsList"', $html);
        $this->assertStringNotContainsString('<div class="card p-4 p-md-5 text-center discussion-empty-card"', $html);
    }

    public function test_standalone_business_discussions_page_zero_and_active_states(): void
    {
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        $cat = Category::create(['status' => 1, 'is_parent' => 1]);
        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => 'Standalone Disc Cat',
            'slug'        => 'standalone-disc-cat-' . uniqid(),
        ]);

        $slug = 'standalone-disc-biz-' . uniqid();
        $biz = Business::create([
            'status'               => 1,
            'created_by'           => $admin->id,
            'active_all_countries' => 1,
            'category_id'          => $cat->id,
        ]);
        BusinessTranslation::create([
            'business_id' => $biz->id,
            'lang_id'     => 1,
            'name'        => 'StandaloneDiscBiz',
            'slug'        => $slug,
            'description' => '<p>Overview</p>',
        ]);
        $biz->languages()->sync([1]);

        $resp0 = $this->get('/en-us/' . $slug . '/discussions');
        $resp0->assertStatus(200);
        $html0 = $resp0->getContent();
        $this->assertStringContainsString('discussion-empty-card', $html0);
        $this->assertStringContainsString('Be the first to start a discussion!', $html0);
        $this->assertStringContainsString('what-to-discuss-card', $html0);
        $this->assertStringContainsString('Ask a question', $html0);
        $this->assertStringContainsString('Share your experience', $html0);
        $this->assertStringContainsString('Share useful tips', $html0);
        $this->assertStringContainsString('Ask for advice', $html0);
        $this->assertStringNotContainsString('top_rated_img.png', $html0);
        $this->assertStringNotContainsString('(0)', strip_tags(preg_replace('/.*?<h1[^>]*>(.*?)<\/h1>.*/s', '$1', $html0)));
        $this->assertStringNotContainsString('discussion-composer-card', $html0);

        $disc = BusinessDiscussion::create([
            'business_id' => $biz->id,
            'user_id'     => $admin->id,
            'title'       => 'Standalone first question?',
            'content'     => 'Testing active feed.',
            'status'      => 'active',
        ]);

        $resp1 = $this->get('/en-us/' . $slug . '/discussions');
        $resp1->assertStatus(200);
        $html1 = $resp1->getContent();
        $this->assertStringContainsString('discussion-composer-card', $html1);
        $this->assertStringContainsString('id="discussion-' . $disc->id . '"', $html1);
        $this->assertStringNotContainsString('discussion-empty-card', $html1);
    }
}
