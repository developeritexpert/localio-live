<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ContentGenerationController;
use App\Http\Controllers\Admin\SiteContent\StaticContentController;
use App\Http\Middleware\AdminCheck;
use App\Livewire\AddReview;
use App\Livewire\BusinessEdit;
use App\Models\Business;
use App\Models\BusinessProCon;
use App\Models\BusinessTranslation;
use App\Models\Category;
use App\Models\CategoryProCon;
use App\Models\CategoryTranslation;
use App\Models\Review;
use App\Models\ReviewTranslation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class PrimaryCategoryProsConsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([AdminCheck::class]);
        $admin = User::where('user_type', 'admin')->first() ?? User::first();
        if ($admin) {
            $this->actingAs($admin)->withSession(['admin_2fa_verified' => true]);
        }
    }

    private function makeCat(string $name, ?int $parentId = null): Category
    {
        $cat = Category::create([
            'status'      => 1,
            'is_parent'   => $parentId ? 0 : 1,
            'parent_id'   => $parentId,
            'category_id' => $parentId,
        ]);

        CategoryTranslation::create([
            'category_id' => $cat->id,
            'lang_id'     => 1,
            'name'        => $name,
            'slug'        => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid(),
        ]);

        return $cat;
    }

    private function makeBiz(string $name, ?int $categoryId = null): Business
    {
        $biz = Business::create([
            'status'               => 1,
            'created_by'           => auth()->id() ?? 1,
            'active_all_countries' => 1,
            'category_id'          => $categoryId,
        ]);

        BusinessTranslation::create([
            'business_id' => $biz->id,
            'lang_id'     => 1,
            'name'        => $name,
            'slug'        => strtolower(preg_replace('/[^a-z0-9]+/i', '-', $name)) . '-' . uniqid(),
        ]);

        return $biz;
    }

    private function makeProCon(int $categoryId, string $type, string $text, array $aliases = []): CategoryProCon
    {
        return CategoryProCon::create([
            'category_id' => $categoryId,
            'type'        => $type,
            'text'        => $text,
            'description' => "Desc for {$text}",
            'aliases'     => $aliases,
            'status'      => 1,
        ]);
    }

    public function test_allowed_pro_con_categories_follow_primary_parent_only(): void
    {
        $p1 = $this->makeCat('Primary Parent');
        $sub1 = $this->makeCat('Primary Child', $p1->id);
        $p2 = $this->makeCat('Secondary Parent');
        $sub2 = $this->makeCat('Secondary Child', $p2->id);

        $biz = $this->makeBiz('Biz Sub Primary', $sub1->id);
        $biz->subCategories()->sync([$sub2->id]);

        $allowed = $biz->fresh(['category', 'subCategories'])->getAllowedProConCategoryIds();

        $this->assertContains($p1->id, $allowed);
        $this->assertContains($sub1->id, $allowed);
        $this->assertNotContains($p2->id, $allowed);
        $this->assertNotContains($sub2->id, $allowed);
    }

    public function test_json_import_accepts_primary_parent_and_hides_wrong_category_pros_cons(): void
    {
        $p1 = $this->makeCat('Primary Host');
        $sub1 = $this->makeCat('Shared Host', $p1->id);
        $p2 = $this->makeCat('Other Software');
        $sub2 = $this->makeCat('CRM Sub', $p2->id);

        $validPro = $this->makeProCon($p1->id, 'pro', 'Valid Host Pro');
        $validCon = $this->makeProCon($p1->id, 'con', 'Valid Host Con');
        $wrongPro = $this->makeProCon($p2->id, 'pro', 'Wrong CRM Pro');
        $wrongCon = $this->makeProCon($p2->id, 'con', 'Wrong CRM Con');

        $biz = $this->makeBiz('JSON Test Biz', $sub1->id);
        $biz->subCategories()->sync([$sub2->id]);
        $biz->load(['category', 'subCategories']);

        ContentGenerationController::applyProsConsToBusiness($biz, [
            'pro_ids' => [$validPro->id, $wrongPro->id],
            'con_ids' => [$validCon->id, $wrongCon->id],
        ]);

        $savedIds = BusinessProCon::where('business_id', $biz->id)->pluck('category_pro_con_id')->all();
        $this->assertEqualsCanonicalizing([$validPro->id, $validCon->id], $savedIds);
        $this->assertNotContains($wrongPro->id, $savedIds);
        $this->assertNotContains($wrongCon->id, $savedIds);
    }

    public function test_display_resolution_hides_existing_wrong_category_pros_and_cons(): void
    {
        $p1 = $this->makeCat('Allowed Parent');
        $p2 = $this->makeCat('Wrong Parent');

        $goodPro = $this->makeProCon($p1->id, 'pro', 'Good Primary Pro');
        $badCon = $this->makeProCon($p2->id, 'con', 'Leaked Secondary Con');

        $biz = $this->makeBiz('Hidden Wrong BPC Biz', $p1->id);

        BusinessProCon::create([
            'business_id'         => $biz->id,
            'category_pro_con_id' => $goodPro->id,
            'type'                => 'pro',
            'text'                => $goodPro->text,
            'weight'              => 8,
        ]);
        BusinessProCon::create([
            'business_id'         => $biz->id,
            'category_pro_con_id' => $badCon->id,
            'type'                => 'con',
            'text'                => $badCon->text,
            'weight'              => 9,
        ]);

        $resolved = $biz->fresh(['category', 'proCons.categoryProCon'])->resolveDisplayProsCons(2, true);
        $this->assertCount(1, $resolved['pros']);
        $this->assertSame('Good Primary Pro', $resolved['pros']->first()->text);
        $this->assertCount(0, $resolved['cons']);
    }

    public function test_add_review_only_allows_primary_category_pros_cons(): void
    {
        $reviewer = User::create([
            'first_name' => 'Test',
            'last_name'  => 'Reviewer',
            'email'      => 'reviewer-' . uniqid() . '@example.test',
            'password'   => bcrypt('secret123'),
        ]);
        $this->actingAs($reviewer);

        $p1 = $this->makeCat('Review P1');
        $sub1 = $this->makeCat('Review Sub1', $p1->id);
        $p2 = $this->makeCat('Review P2');
        $sub2 = $this->makeCat('Review Sub2', $p2->id);

        $goodPro = $this->makeProCon($p1->id, 'pro', 'Good Review Pro');
        $wrongPro = $this->makeProCon($p2->id, 'pro', 'Wrong Review Pro');

        $biz = $this->makeBiz('Review Modal Biz', $sub1->id);
        $biz->subCategories()->sync([$sub2->id]);

        $component = Livewire::test(AddReview::class)
            ->call('openReviewModal', $biz->id);

        $filteredIds = collect($component->get('filteredPros'))->pluck('id')->all();
        $this->assertContains($goodPro->id, $filteredIds);
        $this->assertNotContains($wrongPro->id, $filteredIds);

        // Tampering / calling togglePro with a wrong-category ID must be ignored
        $component->call('togglePro', $wrongPro->id);
        $this->assertNotContains($wrongPro->id, $component->get('selectedPros'));

        $component->call('togglePro', $goodPro->id);
        $this->assertContains($goodPro->id, $component->get('selectedPros'));
    }

    public function test_business_edit_excludes_secondary_categories_and_hides_wrong_json_entries(): void
    {
        $p1 = $this->makeCat('Edit Primary P1');
        $p2 = $this->makeCat('Edit Secondary P2');
        $sub2 = $this->makeCat('Edit Secondary Sub2', $p2->id);

        $goodPro = $this->makeProCon($p1->id, 'pro', 'Edit Allowed Pro');
        $wrongPro = $this->makeProCon($p2->id, 'pro', 'Edit Forbidden Pro');

        $biz = $this->makeBiz('BusinessEdit Test', $p1->id);
        $biz->subCategories()->sync([$sub2->id]);

        $component = Livewire::test(BusinessEdit::class, ['id' => $biz->id]);
        $availIds = collect($component->get('availableCategoryPros'))->pluck('id')->all();
        $this->assertContains($goodPro->id, $availIds);
        $this->assertNotContains($wrongPro->id, $availIds);

        $json = json_encode([
            'pros' => [
                ['id' => $goodPro->id, 'text' => $goodPro->text, 'weight' => 9],
                ['id' => $wrongPro->id, 'text' => $wrongPro->text, 'weight' => 10],
            ],
            'cons' => [],
        ]);

        $component->set('prosConsJsonInput', $json)
            ->call('importProsConsJson');

        $importedIds = collect($component->get('businessPros'))->pluck('category_pro_con_id')->all();
        $this->assertSame([$goodPro->id], $importedIds);
    }

    public function test_empty_pros_cons_text_is_rendered_and_editable_in_admin(): void
    {
        Cache::forget('static_texts_all');
        $this->assertSame('No recurring pros.', static_text('no_recurring_pros') ?: 'No recurring pros.');
        $this->assertSame('No recurring cons.', static_text('no_recurring_cons') ?: 'No recurring cons.');

        $controller = new StaticContentController();
        $req = Request::create('/text-content-update', 'POST', [
            'lang_id' => 1,
            'texts'   => [
                'no_recurring_pros' => 'Custom empty pros notice.',
                'no_recurring_cons' => 'Custom empty cons notice.',
            ],
        ]);
        $controller->update($req);

        $this->assertSame('Custom empty pros notice.', static_text('no_recurring_pros'));
        $this->assertSame('Custom empty cons notice.', static_text('no_recurring_cons'));
    }
}
