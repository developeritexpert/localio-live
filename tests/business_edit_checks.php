<?php

use App\Livewire\BusinessEdit;
use App\Models\Business;
use App\Models\BusinessTranslation;
use App\Models\Language;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Collection;

require __DIR__.'/../vendor/autoload.php';

$db = new Manager();
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->bootEloquent();
$conn = $db->getConnection();
$conn->statement('CREATE TABLE business_translations (business_id INTEGER, lang_id INTEGER, name TEXT, slug TEXT)');
$conn->statement("INSERT INTO business_translations VALUES (12, 4, 'French', 'fr-custom'), (12, 33, 'English', 'us-custom')");

$editor = new BusinessEdit();
$editor->businessId = 12;
$editor->languages = new Collection([
    (new Language())->forceFill(['id' => 4, 'lang_code' => 'fr-fr']),
    (new Language())->forceFill(['id' => 33, 'lang_code' => 'en-US']),
]);
$business = (new Business())->forceFill(['id' => 12, 'languages_supported' => null]);
$load = new ReflectionMethod($editor, 'loadInitialTranslation');
foreach ([33, 4, 0] as $maxId) {
    $business->setRelation('translations', BusinessTranslation::where('lang_id', '<=', $maxId)->get());
    $load->invoke($editor, $business);
    if ($editor->languages_supported !== ($maxId ?: 33) ||
        $editor->name !== [33 => 'English', 4 => 'French', 0 => ''][$maxId]) {
        throw new RuntimeException('Region and translation do not match');
    }
}

$editor->affiliate_link = 'https://example.com/?ref=123';
$editor->updatedAffiliateLink($editor->affiliate_link);
$conn->enableQueryLog();
foreach ([4 => 'fr-custom', 33 => 'us-custom', 99 => ''] as $id => $slug) {
    $editor->languages_supported = $id;
    $editor->updatedLanguagesSupported($id);
    if ($editor->slug !== $slug || !$editor->is_affiliate_partner ||
        $editor->affiliate_link !== 'https://example.com/?ref=123') {
        throw new RuntimeException('Translation switch changed affiliate data or retained a stale slug');
    }
}
if (count($conn->getQueryLog()) !== 3) {
    throw new RuntimeException('Expected one translation lookup per switch');
}

$conn->statement('CREATE TABLE businesses (
    id INTEGER PRIMARY KEY, affiliate_partner TEXT, affiliate_link TEXT, is_affiliate INTEGER,
    meta_title TEXT, meta_description TEXT, category_id INTEGER, active_all_countries INTEGER,
    icon_id INTEGER, image_id INTEGER, languages_supported INTEGER, year_found TEXT,
    permanent_url TEXT, admin_business_url TEXT, status INTEGER, admin_rating REAL,
    pro_cons_intro TEXT, pro_cons_summary TEXT, pro_cons_headline TEXT, updated_at TEXT
)');
$conn->statement('INSERT INTO businesses (id) VALUES (12)');
$editor->status = 1;
$editor->languages_supported = 33;
(new ReflectionMethod($editor, 'updateBusinessData'))->invoke($editor, Business::findOrFail(12));
$saved = $conn->table('businesses')->find(12);
if ($saved->affiliate_link !== $editor->affiliate_link || $saved->is_affiliate !== 1) {
    throw new RuntimeException('Affiliate URL was not persisted');
}

$view = file_get_contents(__DIR__.'/../resources/views/livewire/business-edit.blade.php');
if (!str_contains($view, 'wire:model="affiliate_link"') ||
    !str_contains($view, 'wire:loading wire:target="updateBusiness,storeBusiness"') ||
    preg_match('/this\.\$wire\.set\([^)]+, data\);/', $view)) {
    throw new RuntimeException('Check deferred editing and scoped save indicator');
}
echo "Business edit checks passed\n";
