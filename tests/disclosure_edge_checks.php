<?php

// php tests/disclosure_edge_checks.php -- local, no .env, no external traffic.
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
    config([
        'app.key'=>'base64:'.base64_encode(random_bytes(32)), 'app.debug'=>false, 'logging.default'=>'null',
        'public_pages.disclosure'=>true, 'public_pages.zone'=>str_repeat('a',32), 'public_pages.purge_token'=>'example',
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
DB::connection()->getPdo()->exec(<<<'SQL'
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code TEXT, name TEXT, status INTEGER);
CREATE TABLE countries (id INTEGER PRIMARY KEY);
CREATE TABLE country_languages (language_id INTEGER, country_id INTEGER);
INSERT INTO languages VALUES (1,'en-us','English',1);
INSERT INTO countries VALUES (1);
INSERT INTO country_languages VALUES (1,1);
CREATE TABLE users (id INTEGER PRIMARY KEY, user_type TEXT, email TEXT, remember_token TEXT, password TEXT, updated_at TEXT);
CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY, tokenable_type TEXT, tokenable_id INTEGER, name TEXT,
 token TEXT, abilities TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT);
CREATE TABLE policy_translataion (id INTEGER PRIMARY KEY, lang_id INTEGER, key TEXT, title TEXT, created_at TEXT, updated_at TEXT);
SQL);
$app->instance(App\Services\RecaptchaService::class, new class extends App\Services\RecaptchaService {
    public function verify(?string $token, ?string $action=null, ?string $ip=null): array {
        return ['success'=>$token === 'test' && $action === 'login'];
    }
});
foreach ([1,2] as $id) {
    DB::table('users')->insert(['id'=>$id,'user_type'=>'user','email'=>"a$id@example.com",'password'=>bcrypt('test-pass')]);
}
// Each call has its own session store and auth guard as under PHP-FPM.
$send = function ($uri, $cookies=[], $data=[], $headers=[]) use ($app,$kernel,$base) {
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    $app->forgetInstance('session.store');
    app('cookie')->flushQueuedCookies();
    $request = Request::create($base.$uri, $data ? 'POST':'GET', $data, $cookies, [],
        $headers + ['HTTP_ACCEPT'=>'text/html']);
    $response = $kernel->handle($request);
    verifyEdge($response->status() !== 500, substr((string)$response->exception,0,280));
    return $response;
};
$jar = function ($res) {
    $cookies = [];
    foreach ($res->headers->getCookies() as $c) $cookies[$c->getName()] = $c->getValue();
    return $cookies;
};
// Stub only the large view. Run real route, middleware, login and final header decision.
app('router')->getRoutes()->getByName('affiliate-disclosure')->uses(function () {
    if (auth()->check()) return response('user-'.auth()->id());
    return response('name="csrf-token" content="" window.userId = null; window.userId = null; window.userTrackToken = null; data-csrf="" name="_token" value="" '.
        str_repeat('wire:snapshot="&quot;name&quot;:&quot;header-search-bar&quot;" ',2));
});
$edge = 'Cloudflare-CDN-Cache-Control';
$guest = function () use ($send,$jar,$edge) {
    $res = $send(Policy::PILOT);
    verifyEdge($res->status()===200 && !$jar($res) && str_starts_with($res->headers->get($edge,''),'public,')
        && $res->headers->hasCacheControlDirective('no-store'), 'Guest eligibility');
};
$guest();
foreach ([1,2] as $id) {
    $csrf = $send('/refresh-csrf');
    $data = ['email'=>"a$id@example.com",'password'=>'test-pass','g-recaptcha-response'=>'test',
        'url_intended'=>$base.Policy::PILOT,'_token'=>$csrf->getData()->token];
    $res = $send('/loginprocc',$jar($csrf),$data);
    verifyEdge($res->status()===302 && Auth::id()===$id, "Login $id");
    $jars[$id] = $jar($res);
}
foreach ([1,2,1] as $id) {
    $res = $send(Policy::PILOT,$jars[$id]);
    verifyEdge($res->getContent()==="user-$id" && $res->headers->get($edge)==='no-store', "Isolation $id");
    $guest();
}
foreach (['wpSGCacheBypass','remember_web_example','laravel_session','user_locale'] as $cookie) {
    verifyEdge($send(Policy::PILOT,[$cookie=>'test'])->headers->get($edge)==='no-store', $cookie);
}
verifyEdge($send(Policy::PILOT.'?gclid=test')->headers->get($edge)==='no-store','Tracking');
verifyEdge($send(Policy::PILOT,[],[],['HTTP_AUTHORIZATION'=>'Bearer test'])->headers->get($edge)==='no-store','Bearer');
foreach ([null, false, true, '', ' ', "invalid\nheader"] as $invalid) {
    config(['public_pages.purge_token'=>$invalid]);
    verifyEdge($send(Policy::PILOT)->headers->get($edge)==='no-store','Invalid token');
}
config(['public_pages.purge_token'=>'example']);
foreach ([null, false, 'invalid'] as $invalid) {
    config(['public_pages.zone'=>$invalid]);
    verifyEdge($send(Policy::PILOT)->headers->get($edge)==='no-store','Invalid zone');
}
config(['public_pages.zone'=>str_repeat('a',32)]);
DB::beginTransaction();
PolicyTranslation::create(['key'=>'affiliate-disclosure','lang_id'=>1]);
DB::rollBack();
PolicyTranslation::create(['key'=>'other','lang_id'=>1]);
verifyEdge(Http::recorded()->isEmpty(), 'Rollback');
DB::transaction(fn () => PolicyTranslation::create(['key'=>'affiliate-disclosure','lang_id'=>1]));
verifyEdge(Http::recorded()->count()===1, 'Purge count');
verifyEdge(Http::recorded()->first()[0]['files']===[$base.Policy::PILOT], 'Target URL');
foreach ([403, 429, 500, 200, 'timeout'] as $failure) {
    DB::transaction(fn () => PolicyTranslation::where('key','affiliate-disclosure')->firstOrFail()
        ->update(['title'=>'edited-'.$failure]));
    verifyEdge(PolicyTranslation::where('key','affiliate-disclosure')->value('title')==='edited-'.$failure,
        'Edit survives failed purge');
}
echo "PASS purge failures\n";
echo "PASS guest, two logins, session order, exclusions, targeted purge and rollback\n";
