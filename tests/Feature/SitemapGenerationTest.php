<?php

namespace Tests\Feature;

use App\Services\SitemapChanges;
use App\Services\SitemapEligibility;
use App\Services\SitemapService;
use App\Services\SitemapXml;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SitemapGenerationTest extends TestCase
{
    private string $dir;
    private SitemapEligibility $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/sitemap-'.bin2hex(random_bytes(10));
        mkdir($this->dir);
        config([
            'sitemaps.enabled'=>true, 'sitemaps.publish'=>true, 'sitemaps.purge'=>false,
            'sitemaps.root'=>$this->dir.'/state', 'sitemaps.link'=>$this->dir.'/live',
            'database.default'=>'maps', 'database.connections.maps'=>['driver'=>'sqlite','database'=>':memory:'],
        ]);
        Http::preventStrayRequests();
        $this->source = new class extends SitemapEligibility {
            public array $seen = [];
            public int $total = 2;
            public string $slug = 'original';
            public bool $fail = false;

            public function available($languages): array
            {
                return array_fill(1, 2, (object)array_fill_keys(array_keys(SitemapChanges::SOURCES), 1));
            }

            public function languages()
            {
                return collect(['en-us'=>(object)['id'=>1,'lang_code'=>'en-us'], 'fr-fr'=>(object)['id'=>2,'lang_code'=>'fr-fr']]);
            }

            public function scan(string $family, object $lang, array $cursor, callable $emit): ?array
            {
                if ($this->fail) {
                    throw new \RuntimeException('source interrupted');
                }
                $code = $lang->lang_code;
                $this->seen[] = "$family:$code";
                if ($family === 'category' && $code === 'en-us') {
                    $from = $cursor[0] ?? 0;
                    for ($i=$from; $i<min($from+250, $this->total); $i++) {
                        $emit('categories', "$code/$this->slug-$i");
                    }
                    return $from+250 < $this->total ? [$from+250] : null;
                }
                if ($family === 'page') {
                    $emit('pages', $code);
                    $emit('pages', $code);
                }
                return null;
            }
        };
    }

    protected function tearDown(): void
    {
        if (is_link($this->dir.'/live')) {
            unlink($this->dir.'/live');
        }
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function tick(string $action='tick'): string
    {
        // Reopen from disk on every slice, as the scheduler does.
        return (new SitemapService($this->source))->run($action)['phase'];
    }

    private function drain(string $until='idle'): void
    {
        for ($i=0; $i<120; $i++) {
            if ($this->tick() === $until) {
                return;
            }
        }
        $this->fail('Checkpoint did not converge');
    }

    private function dirty(): void
    {
        SitemapChanges::mark('category');
        touch($this->dir.'/state/category.pending', time()-301);
    }

    public function test_private_stage_split_exact_count_and_static_switch(): void
    {
        config(['sitemaps.publish'=>false]);
        $this->source->total = 10001;
        $this->tick('init');
        $this->drain('ready');
        $this->assertFalse(is_link($this->dir.'/live'));
        $this->assertFalse(SitemapService::due());
        config(['sitemaps.publish'=>true]);
        $this->assertTrue(SitemapService::due());
        $this->drain();
        $base = $this->dir.'/live/';
        $index = simplexml_load_file($base.'sitemap.xml');
        $this->assertCount(4, $index->sitemap);
        foreach ($index->sitemap as $item) {
            $name = basename((string)$item->loc);
            $this->assertSame(SitemapXml::BASE.$name, (string)$item->loc);
            $map = simplexml_load_file($base.$name);
            $this->assertSame('urlset', $map->getName());
            $this->assertCount($name === 'sitemap-categories-en-us-001.xml' ? 10000 : 1, $map->url);
            $this->assertFalse(isset($map->url[0]->lastmod));
        }
    }

    public function test_failures_lock_retry_inflight_invalidation_retirement_and_rollback(): void
    {
        $this->tick('init');
        $this->drain();
        $live = "$this->dir/live";
        $first = readlink($live);
        $map = "$live/sitemap-categories-en-us-001.xml";
        $page = "$live/sitemap-pages-fr-fr-001.xml";
        $inode = fileinode($page);
        $lock = fopen("$this->dir/state/generation.lock", 'c');
        flock($lock, LOCK_EX);
        $this->assertSame('busy', $this->tick());
        fclose($lock);
        $this->dirty();
        $this->drain();
        $this->assertSame($first, readlink($live));
        $this->dirty();
        $this->source->fail = true;
        for ($i=0; $i<3; $i++) {
            try {
                $this->tick();
                $this->fail();
            } catch (\RuntimeException $e) {
                $this->assertSame('source interrupted', $e->getMessage());
            }
        }
        $this->assertFileExists("$this->dir/state/paused");
        $this->assertSame($first, readlink($live));
        $this->source->fail = false;
        $this->source->slug = 'after';
        $this->tick('resume');
        $this->dirty();
        $this->drain();
        $this->assertStringContainsString('after-', file_get_contents($map));
        $this->assertSame($inode, fileinode($page));
        $this->assertFileExists("$this->dir/state/category.pending");
        $this->source->total = 0;
        $this->drain();
        $this->assertStringNotContainsString('categories', file_get_contents("$live/sitemap.xml"));
        $this->assertFileExists($map);
        $this->tick('rollback');
        $this->assertStringContainsString('categories', file_get_contents("$live/sitemap.xml"));
        $this->tick('restore');
        $this->assertStringNotContainsString('categories', file_get_contents("$live/sitemap.xml"));
    }

    public function test_commit_only_markers_and_bulk_mutations(): void
    {
        DB::listen((new SitemapChanges())->handle(...));
        DB::statement('create table category_translations(id integer primary key, slug text)');
        $marker = "$this->dir/state/category.pending";
        DB::beginTransaction();
        DB::table('category_translations')->insert(['slug'=>'test']);
        DB::rollBack();
        $this->assertFileDoesNotExist($marker);
        DB::transaction(function () use ($marker) {
            DB::table('category_translations')->insert([['slug'=>'one'],['slug'=>'two']]);
            DB::table('category_translations')->update(['slug'=>'moved']);
            $this->assertFileDoesNotExist($marker);
        });
        $this->assertFileExists($marker);
        $this->assertFileExists("$this->dir/state/feature.pending");
        unlink($marker);
        DB::table('category_translations')->delete();
        $this->assertFileExists($marker);
    }

    public function test_business_thresholds_country_locale_and_publication(): void
    {
        DB::unprepared("create table businesses(id integer,status integer,active_all_countries integer);
            create table business_translations(id integer,business_id integer,status integer,name text,lang_id integer,slug text,description text,short_description text);
            create table business_country(business_id integer,country_id integer);
            create table category_translations(slug text);
            create table reviews(id integer,business_id integer,status text);
            create table review_translations(reviews_id integer,language_id integer);
            create table business_faqs(id integer,business_id integer,status integer);
            create table business_faq_translations(business_faq_id integer,lang_id integer,question text,answer text);
            create table business_discussions(business_id integer,status text);
            insert into businesses values (1,1,0);
            insert into business_translations values(1,1,1,'Test',2,'test','ok','');
            insert into business_country values (1,3);");
        $lang = (object)['id'=>2,'country_id'=>3,'lang_code'=>'fr-fr','alternatives_slug'=>'autres',
            'reviews_slug'=>'avis','comparisons_slug'=>'comparaisons','faq_slug'=>'faq','discussions_slug'=>'discussions'];
        $scan = function () use ($lang) {
            $urls = [];
            (new SitemapEligibility())->scan('business', $lang, [], function ($k,$v) use (&$urls) {
                $urls[$k]=$v;
            });
            return $urls;
        };
        for ($i=1; $i<=5; $i++) {
            DB::insert("insert into reviews values (?,1,'published')", [$i]);
            if ($i<5) {
                DB::insert('insert into review_translations values (?,2)', [$i]);
            }
        }
        $this->assertSame('fr-fr/test/avis', $scan()['reviews']);
        $this->assertArrayNotHasKey('businesses', $scan());
        DB::insert('insert into review_translations values (5,2)');
        $this->assertSame('fr-fr/test', $scan()['businesses']);
        $lang->country_id = 4;
        $this->assertSame([], $scan());
        DB::update('update businesses set active_all_countries=1');
        $this->assertSame('fr-fr/test/autres', $scan()['alternatives']);
        $lang->id = 1;
        $this->assertSame([], $scan());
        $lang->id = 2;
        DB::update('update business_translations set status=0');
        $this->assertSame([], $scan());
        DB::update('update business_translations set status=1');
        DB::insert("insert into category_translations values ('test')");
        $this->assertSame([], $scan());
    }

    public function test_purge_rate_limit_is_retained_and_does_not_block_activation(): void
    {
        config(['sitemaps.purge'=>true,'public_pages.zone'=>'test','public_pages.purge_token'=>'test']);
        Http::fake(['*'=>Http::response([],429,['Retry-After'=>'1200'])]);
        $this->tick('init');
        $this->drain();
        $this->assertFileExists("$this->dir/live/sitemap.xml");
        $this->assertGreaterThan(time()+1100, (int)file_get_contents("$this->dir/state/purge-after"));
        Http::assertSentCount(1);
    }

    public function test_category_feature_hierarchy_redirect_and_faq_rules(): void
    {
        DB::unprepared("create table top_product_contents(lang_id integer,type text,meta_value text);
            insert into top_product_contents values(1,'text','Headline');
            create table categories(id integer,parent_id integer,status integer,target_category_id integer);
            create table category_translations(id integer,category_id integer,lang_id integer,status integer,name text,slug text,faqs text);
            create table business_discussions(category_id integer,status text);
            create table features(id integer,category_id integer,status text);
            create table feature_translations(id integer,feature_id integer,lang_id integer,name text);
            insert into categories values(1,null,1,null),(2,1,1,null),(3,null,1,1),(4,null,0,null);
            insert into category_translations values
                (1,1,1,1,'AI','ai','[]'),(2,2,1,1,'Agents','agents','[{}]'),
                (3,3,1,1,'Old','old','invalid'),(4,4,1,1,'Draft','draft','[]');
            insert into features values (1,1,'active'),(2,2,'active'),(3,2,'inactive'),(4,3,'active'),(5,1,'active');
            insert into feature_translations values (1,1,1,'Agents'),(2,2,1,'Free Plan'),(3,3,1,'Draft'),
                (4,4,1,'Retired'),(5,5,1,'New Plan');");
        $lang = (object)['id'=>1,'lang_code'=>'en-us','faq_slug'=>'questions','discussions_slug'=>'talk','comparisons_slug'=>'compare'];
        $scan = function () use ($lang) {
            $urls = [];
            foreach (['category','feature'] as $family) {
                (new SitemapEligibility())->scan($family, $lang, [], function ($type,$url) use (&$urls) {
                    $urls[]=$url;
                });
            }
            return $urls;
        };
        $this->assertEqualsCanonicalizing(['en-us/ai','en-us/agents','en-us/agents/questions',
            'en-us/top-rated/ai','en-us/top-rated/agents',
            'en-us/ai/agents/free-plan','en-us/ai/new-plan'], $scan());
        DB::table('categories')->where('id',1)->update(['target_category_id'=>4]);
        $this->assertEqualsCanonicalizing(['en-us/agents','en-us/agents/questions','en-us/top-rated/agents'], $scan());
        $lang->id=2;
        $this->assertSame([], $scan());
    }

    public function test_corrupt_staging_fails_closed_and_recovers(): void
    {
        $this->tick('init');
        $this->drain();
        $first = readlink("$this->dir/live");
        $this->dirty();
        $this->source->slug = 'changed';
        $this->drain('ready');
        $files = glob("$this->dir/state/*/sitemap-categories-*.xml");
        $draft = array_values(array_filter($files, fn ($p) => dirname($p) !== $first))[0];
        $valid = file_get_contents($draft);
        file_put_contents($draft, '<broken>');
        try {
            $this->tick();
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Staged child', $e->getMessage());
        }
        $this->assertSame($first, readlink("$this->dir/live"));
        file_put_contents($draft, $valid);
        $this->drain();
        $this->assertNotSame($first, readlink("$this->dir/live"));
    }

    public function test_disabled_mode_no_files_and_limits_fail_closed(): void
    {
        config(['sitemaps.enabled'=>false]);
        try {
            $this->tick('init');
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
        $this->assertDirectoryDoesNotExist("$this->dir/state");
        $path = "$this->dir/example.xml";
        $xml = SitemapXml::header(false).SitemapXml::entry('en-us/a&b', false).SitemapXml::end(false);
        SitemapXml::append($path, 0, $xml.'orphan');
        SitemapXml::append($path, strlen($xml), '');
        $this->assertSame(hash('sha256',$xml), SitemapXml::validate($path, 1, false));
        $this->assertStringContainsString('a&amp;b', $xml);
        $file = fopen($path,'r+');
        ftruncate($file, 50000001);
        fclose($file);
        foreach ([[50001,true],[10001,false],[1,false]] as [$count,$index]) {
            try {
                SitemapXml::validate($path, $count, $index);
                $this->fail();
            } catch (\RuntimeException $e) {
                $this->assertSame('Invalid sitemap limits', $e->getMessage());
            }
        }
    }

    public function test_scoped_changes_and_unrelated_business_edits(): void
    {
        DB::listen((new SitemapChanges())->handle(...));
        DB::unprepared("create table businesses(id integer, website text,status integer);
            create table reviews(id integer,business_id integer,status text);
            create table business_translations(business_id integer,lang_id integer,slug text);
            insert into businesses values(1,'old',1);
            insert into reviews values(33,1,'draft');
            insert into business_translations values(1,2,'exemple');");
        $this->tick('init');
        $this->drain();
        $marker = "$this->dir/state/business.pending";
        DB::table('businesses')->where('id',1)->update(['website'=>'new']);
        $this->assertFileDoesNotExist($marker);
        DB::table('reviews')->where('id',33)->update(['status'=>'published']);
        $this->assertSame(['review'=>[33]], json_decode(file_get_contents($marker),true));
        touch($marker,time()-301);
        $this->source->seen = [];
        $this->drain();
        $this->assertSame(['business:fr-fr'], $this->source->seen);
        DB::table('business_translations')->insert(array_fill(0,100, ['business_id'=>1,'lang_id'=>1,'slug'=>'example']));
        $this->assertSame(['lang'=>[1]], json_decode(file_get_contents($marker),true));
        touch($marker,time()-301);
        $this->source->seen = [];
        $this->drain();
        $this->assertSame(['business:en-us'], $this->source->seen);
    }

    public function test_thousands_of_changed_children_are_queued_incrementally(): void
    {
        $this->tick('init');
        $this->drain();
        $db = new \PDO("sqlite:$this->dir/state/state.sqlite");
        $state = json_decode($db->query('SELECT data FROM state')->fetchColumn(),true);
        $state['phase'] = 'published';
        $state['after'] = '';
        $state['enqueue'] = true;
        $db->beginTransaction();
        $db->prepare('UPDATE state SET data=?')->execute([json_encode($state)]);
        $add = $db->prepare("INSERT INTO files VALUES(?, 'test', ?, 'fake',1,0,1)");
        for ($i=1; $i<=3000; $i++) {
            $add->execute([sprintf('sitemap-businesses-en-us-%03d.xml',$i),$state['live']]);
        }
        $db->commit();
        config(['sitemaps.purge'=>true,'public_pages.zone'=>'test','public_pages.purge_token'=>'test']);
        Http::fake(['*'=>Http::response(['success'=>true])]);
        $this->assertSame('published',$this->tick());
        $this->assertSame(1000, (int)$db->query('SELECT count(*) FROM purge')->fetchColumn());
        $this->drain();
        Http::assertSent(fn ($request) => count($request['files']) === 30);
        $this->assertLessThanOrEqual(2, Http::recorded()->count());
        $this->assertSame(3003-30*Http::recorded()->count(), (int)$db->query('SELECT count(*) FROM purge')->fetchColumn());
    }

    public function test_guide_precedence_and_published_exact_locale_articles(): void
    {
        $routes = app('router')->getRoutes();
        $match = fn ($path) => $routes->match(\Illuminate\Http\Request::create('/en-us/'.$path));
        $this->assertSame('expert-guide-article', $match('expert-guides/marketing/seo')->getName());
        $this->assertSame('expert-guide-article', $match('expert-guides/marketing/123')->getName());
        $this->assertSame('category.subcategory.feature', $match('hosting/vps/security')->getName());
        $this->assertSame('category.feature.page', $match('hosting/security/2')->getName());
        DB::unprepared("create table expert_guide_articles(id integer,category_id integer,status integer);
            create table expert_guide_categories(id integer,status integer);
            create table expert_guide_category_translations(expert_guide_category_id integer,lang_id integer,status integer,slug text);
            create table expert_guide_article_translations(id integer,expert_guide_article_id integer,lang_id integer,status integer,slug text);
            insert into expert_guide_categories values(1,1);
            insert into expert_guide_articles values(7,1,1),(8,1,0);
            insert into expert_guide_category_translations values(1,1,1,'marketing');
            insert into expert_guide_article_translations values(1,7,1,1,'seo'),(2,8,1,1,'draft'),(3,7,2,1,'translated');");
        $scan = function ($id) {
            $urls = [];
            (new SitemapEligibility())->scan('guide', (object)['id'=>$id,'lang_code'=>$id===1?'en-us':'fr-fr'], [],
                function ($kind,$url) use (&$urls) { $urls[$kind][] = $url; });
            return $urls;
        };
        $this->assertSame(['en-us/expert-guides/marketing/seo'], $scan(1)['guides']);
        $this->assertSame([], $scan(2));
        DB::table('expert_guide_categories')->update(['status'=>0]);
        $this->assertSame([], $scan(1));
    }

    public function test_deals_require_both_translated_fields_and_allow_blank_country_codes(): void
    {
        foreach (['home_contents','who_we_ares','help_center_contents','contact_contents','expert_guides',
            'get_listed','how_it_works','category_page_contents','top_product_contents','policy_translataion','terms_translations'] as $table) {
            DB::statement("create table $table(lang_id integer,status text,type text,meta_value text,meta_key text,key text,description text)");
        }
        DB::unprepared("create table business_discussions(is_top_rated integer,status text);
            create table countries(id integer,status integer,country_code text);
            create table languages(id integer,status integer,country_id integer,lang_code text,faq_slug text,
                alternatives_slug text,reviews_slug text,comparisons_slug text,discussions_slug text);
            insert into countries values(10,1,'US'),(22,1,''),(30,0,'FR');
            insert into languages values(1,1,10,'en-us','','','','',''),(2,1,22,'pt-ao','','','','',''),(3,1,30,'fr-fr','','','','','');
            create table static_content_keys(id integer,key text,default_value text);
            create table static_content_translations(static_content_key_id integer,lang_id integer,value text);
            insert into static_content_keys values(20,'exclusive_deals_title','Title'),(21,'exclusive_deals_des','Description');
            insert into static_content_translations values(20,2,'T?tulo');");
        $source = new SitemapEligibility();
        $languages = $source->languages();
        $this->assertSame(['en-us','pt-ao'], $languages->keys()->all());
        $scan = function ($code) use ($languages,$source) {
            $urls = [];
            $source->scan('page', $languages[$code], [], function ($kind,$url) use (&$urls) { $urls[$kind]=$url; });
            return $urls;
        };
        $this->assertSame('en-us/Exclusive-Businesses-Deals', $scan('en-us')['deals']);
        $this->assertSame([], $scan('pt-ao'));
        DB::listen((new SitemapChanges())->handle(...));
        DB::table('static_content_translations')->insert(['static_content_key_id'=>21,'lang_id'=>2,'value'=>'Descri??o']);
        $this->assertSame(['lang'=>[2]], json_decode(file_get_contents("$this->dir/state/page.pending"), true));
        $this->assertSame('pt-ao/Exclusive-Businesses-Deals', $scan('pt-ao')['deals']);
        DB::table('static_content_translations')->where('lang_id',2)->delete();
        $this->assertSame([], $scan('pt-ao'));
        DB::table('top_product_contents')->insert(['lang_id'=>1,'type'=>'text','meta_value'=>'Top']);
        $this->assertFileExists("$this->dir/state/category.pending");
    }
}
