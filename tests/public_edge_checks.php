<?php

// php tests/public_edge_checks.php -- local, no .env, no external traffic.
use App\Models\PolicyTranslation;
use App\Services\PublicPageCachePolicy as Policy;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../vendor/autoload.php';
function verifyEdge($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
}
$dir = sys_get_temp_dir().'/disclosure-'.bin2hex(random_bytes(10));
mkdir($dir, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem)->deleteDirectory($dir));
$app = require __DIR__.'/../bootstrap/app.php';
$app->useEnvironmentPath($dir);
$app->useStoragePath($dir);
verifyEdge(!$app->configurationIsCached(), 'Use an isolated config path');
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($dir) {
    $app->instance('env', 'local');
    foreach (config('public_pages.groups') as $group) verifyEdge(!$group['enabled'], 'defaults');
    config(['public_pages.groups.business'=>['enabled'=>true,'paths'=>'/en-us/gamehoster'],
        'public_pages.groups.legal'=>['enabled'=>true,'paths'=>'/en-us/privacy-policy'],
        'app.key'=>'base64:'.base64_encode(random_bytes(32)), 'app.debug'=>false, 'logging.default'=>'null',
        'public_pages.disclosure'=>true, 'public_pages.zone'=>str_repeat('a',32), 'public_pages.purge_token'=>'simulated-purge-token-for-local-testing',
        'database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:', 'database.connections.sqlite.url'=>null,
        'session.driver'=>'file','session.files'=>$dir,'session.lottery'=>[0,100],
        'cache.default'=>'array','cache.app_data_store'=>'file','cache.stores.file.path'=>$dir.'/cache',
        'view.compiled'=>$dir,
    ]);
});
$kernel = $app->make(Kernel::class);
$base = 'https://localio.com';
$app->instance('request', Request::create($base));
$kernel->bootstrap();
set_exception_handler(static function (Throwable $e) {fwrite(STDERR, (string)$e); exit(1);});
Http::preventStrayRequests();
$failure = null;
Http::fake(['https://api.cloudflare.com/*'=>static function () use (&$failure) {
    if ($failure === 'timeout') throw new RuntimeException('Synthetic transport failure');
    return Http::response(['success'=>$failure === null], $failure ?? 200);
}]);
use App\Services\PublicEdgePages as Pages;
use Illuminate\Routing\Route;

DB::statement('create table businesses (id integer primary key, status integer)');
DB::statement('insert into businesses values (1,1)');
$app->terminate();
verifyEdge(count(Http::recorded())===1, 'first purge');
verifyEdge(Http::recorded()[0][0]['files']===[$base.'/en-us/gamehoster'], 'dependency');
DB::beginTransaction();
DB::table('businesses')->update(['status'=>0]);
$app->terminate();
DB::rollBack();
$app->terminate();
verifyEdge(count(Http::recorded())===1, 'rollback');
DB::transaction(function () {
    for ($i=0;$i<50;$i++) DB::table('businesses')->update(['status'=>$i%2]);
});
$app->terminate();
verifyEdge(count(Http::recorded())===3, 'bulk dedup');
verifyEdge(Http::recorded()[1][0]['tags'] === ['localio-business'], 'unscoped status change');
verifyEdge(Http::recorded()[2][0]['files'] === [$base.'/en-us/gamehoster'], 'existing URL purge');
foreach ([429,500,'timeout'] as $failure) {
    $before = count(Http::recorded());
    DB::table('businesses')->update(['status'=>1]);
    $app->terminate();
    if ($failure !== 'timeout') {
        verifyEdge(count(Http::recorded()) === $before + 2, 'one tag and one URL purge, no retries');
        verifyEdge(Http::recorded()[$before][1]->status() === $failure, 'tag purge failure status');
    }
    verifyEdge(DB::table('businesses')->value('status')===1,'edit survives');
}
$cases = [
    'business'=>['gamehoster','resolveSlug'], 'category'=>['web-hosting','resolveSlug'],
    'subcategory'=>['game-server-hosting','resolveSlug'], 'categories'=>['categories','index'],
    'feature'=>['web-hosting/ddos-protection','handleBusinessSubPage'], 'top'=>['top-rated','topRatedProduct'],
    'alternatives'=>['gamehoster/alternatives','handleBusinessSubPage'],
    'comparisons'=>['gamehoster/comparisons','allBusinessComparisons'],
    'pair'=>['game-server-hosting-comparison/gamehoster-vs-greybull','productComparisonSeo'],
    'home'=>['','home'], 'legal'=>['privacy-policy','privacyPolicy'],
];
foreach ($cases as $type=>[$slug,$action]) {
    $path = rtrim('/en-us/'.$slug,'/');
    $request = Request::create($base.$path,'GET',[],[],[],['HTTP_ACCEPT'=>'text/html']);
    $route = new Route('GET','{locale}/{rest?}', ['controller'=>'Controller@'.$action,'uses'=>'Controller@'.$action]);
    $route->where('rest','.*')->bind($request);
    $request->setRouteResolver(fn()=>$route);
    config(['public_pages.groups'=>[$type=>['enabled'=>false,'paths'=>$path]]]);
    verifyEdge(!Pages::candidate($request),'disabled');
    config(["public_pages.groups.$type.enabled"=>true]);
    verifyEdge(Pages::candidate($request)===$type, $type);
    foreach (['Cookie'=>['laravel_session=x','remember_web_x=x','x=y',''], 'Authorization'=>['Bearer x'],
        'Proxy-Authorization'=>['x'],'Range'=>['bytes=1-'],'X-Livewire'=>['1'],'X-PJAX'=>['1'],
        'X-Inertia'=>['1'],'Accept'=>['application/json'],'X-Forwarded-Host'=>['bad.test'],
        'X-CSRF-TOKEN'=>['x'],'X-HTTP-Method-Override'=>['GET'],'X-Original-URL'=>['/admin']] as $name=>$values) {
        foreach ($values as $value) {
            $copy = Request::create($base.$path,'GET',[],[],[],['HTTP_ACCEPT'=>'text/html']);
            $copy->setRouteResolver(fn()=>$route);
            $copy->headers->set($name,$value);
            verifyEdge(!Pages::candidate($copy),$type.$name);
        }
    }
    foreach (['?page=2','?','/','%2f','/x.css',';x'] as $suffix) {
        $copy = Request::create($base.$path.$suffix,'GET',[],[],[],['HTTP_ACCEPT'=>'text/html']);
        $copy->server->set("REQUEST_URI",$path.$suffix);
        $copy->setRouteResolver(fn()=>$route);
        verifyEdge(!Pages::candidate($copy),$type.$suffix);
    }
    foreach ([1,2,null,2,1,null] as $id) {
        $request->setUserResolver(fn()=> $id ? (object)['id'=>$id] : null);
        verifyEdge((bool)Pages::candidate($request)===!$id,'user order');
    }
    $route->setParameter('locale','de-de');
    verifyEdge(!Pages::candidate($request),'locale');
    $route->setParameter('locale','en-us');
    foreach (['',false,'bad token','short'] as $token) {
        config(['public_pages.purge_token'=>$token]);
        verifyEdge(!Pages::candidate($request),'token');
    }
    config(['public_pages.purge_token'=>'simulated-purge-token-for-local-testing']);
}
echo "PASS 11 groups, private matrix, commit, rollback, dedup and failure isolation\n";

// Exercise the final response guard without requiring a seeded business database.
config(['public_pages.groups'=>['business'=>['enabled'=>true,'paths'=>'/en-us/gamehoster']]]);
$request = Request::create($base.'/en-us/gamehoster','GET',[],[],[],['HTTP_ACCEPT'=>'text/html']);
$route = new Route('GET','{locale}/{slug}', ['controller'=>'Controller@resolveSlug','uses'=>'Controller@resolveSlug']);
$route->bind($request);
$request->setRouteResolver(fn()=>$route);
$request->setLaravelSession(session()->driver());
$request->session()->put(['lang_id'=>1,'lang_code'=>'en-us']);
app()->setLocale('en-us');
$request->attributes->set('localio.edge','business');
$translation=(object)['id'=>15,'lang_id'=>1,'slug'=>'gamehoster','status'=>1];
$business = new App\Models\Business();
$business->id = 31;
$business->status = 1;
$business->setRelation('translations',collect([$translation]));
$view = view('User.product.product_detail',compact('business'));
$snapshot = htmlspecialchars(json_encode(['memo'=>['path'=>'en-us/gamehoster','locale'=>'en-us','name'=>'header-search-bar'],'data'=>[]]),ENT_QUOTES);
$html = '<link rel="canonical" href="https://localio.com/en-us/gamehoster"><meta name="csrf-token" content="">'
    .'window.userId = null; window.userId = null; window.userTrackToken = null; data-csrf="" name="_token" value="" '
    .str_repeat('wire:snapshot="'.$snapshot.'" ',2);
$eligible = function ($extra='', $headers=[]) use ($request,$view,$html) {
    $response = new Illuminate\Http\Response($html.$extra,200,$headers+['Content-Type'=>'text/html']);
    $response->original = $view;
    (new Policy)->finalizeDisclosure(new Illuminate\Foundation\Http\Events\RequestHandled($request,$response));
    $public = str_starts_with($response->headers->get('Cloudflare-CDN-Cache-Control',''),'public');
    if ($public) {
        verifyEdge(in_array('localio-business-31', explode(',', $response->headers->get('Cache-Tag', '')), true), 'final business tag');
        verifyEdge($response->headers->hasCacheControlDirective('private'), 'browser stays private');
    } else {
        verifyEdge(!$response->headers->has('Cache-Tag'), 'no private tags');
    }
    return $public;
};
verifyEdge($eligible(),'public response');
verifyEdge(!$eligible('', ['Cache-Control'=>'private, no-store']), 'controller no-store');
verifyEdge(!$eligible('', ['Cloudflare-CDN-Cache-Control'=>'no-store']), 'CDN veto');
$request->attributes->set('edge.cacheVeto',true);
$browser = ['Pragma'=>'no-cache', 'Expires'=>'Fri, 01 Jan 1990 00:00:00 GMT',
    'Cache-Control'=>'no-cache, must-revalidate, no-store, max-age=0, private'];
$hook = Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache::class;
$hook::$disableBackButtonCache = true;
verifyEdge(!$eligible('', $browser), 'browser middleware must not erase a controller veto');
$request->attributes->remove('edge.cacheVeto');
verifyEdge($eligible('', $browser), 'Livewire browser policy');
$hook::$disableBackButtonCache = false;
verifyEdge(!$eligible('', $browser), 'matching private headers without Livewire');
$business->status=0;
verifyEdge(!$eligible(),'restricted business');
$business->status=1;
$translation->status=0;
verifyEdge(!$eligible(),'unpublished translation');
$translation->status=1;
$translation->lang_id=2;
verifyEdge(!$eligible(),'wrong translation');
$translation->lang_id=1;
verifyEdge(!$eligible('', ['Set-Cookie'=>'test=1']) && !$eligible('', ['Vary'=>'Cookie']), 'unsafe response');
verifyEdge(!$eligible('data-csrf="secret"') && !$eligible('wire:snapshot="{}"'), 'unsafe body');
$request->session()->put('comparison',[1]);
verifyEdge(!$eligible(),'private session');
echo "PASS publication, translation, cookie, variation, snapshot, token and session gates\n";
