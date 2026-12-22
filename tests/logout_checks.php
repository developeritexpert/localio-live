<?php

// Standalone HTTP checks. Optional "native" case needs disposable Memcached on 127.0.0.1:11349.
use App\Services\PublicDataCache;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

if (PHP_SAPI !== 'cli') {
    exit;
}

function checkLogout(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$cases = ['user', 'vendor', 'admin', 'remember', 'guest', 'missing', 'invalid', 'pending', 'otp', 'fallback'];
if ($argc === 1) {
    foreach ($cases as $case) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__)." $case", $code);
        if ($code !== 0) {
            exit($code);
        }
    }
    exit;
}
$case = $argv[1];
checkLogout(in_array($case, [...$cases, 'native'], true), 'Unknown case');
require __DIR__.'/../vendor/autoload.php';
$dir = sys_get_temp_dir().'/localio-logout-'.bin2hex(random_bytes(12));
mkdir($dir, 0700);
register_shutdown_function(fn () => (new Illuminate\Filesystem\Filesystem())->deleteDirectory($dir));
foreach (['sessions', 'views', 'cache'] as $folder) {
    mkdir("$dir/$folder", 0700);
}

$app = require __DIR__.'/../bootstrap/app.php';
$app->useStoragePath($dir);
$app->useEnvironmentPath($dir);
checkLogout(!$app->configurationIsCached(), 'Run in a local checkout without cached config');
$app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($dir, $case) {
    // Laravel skips CSRF in the testing environment. Verify the real middleware here.
    $app->instance('env', 'local');
    config([
        'app.env'=>'local', 'app.debug'=>false, 'app.url'=>'http://localhost',
        'app.key'=>'base64:'.base64_encode(random_bytes(32)), 'logging.default'=>'null',
        'auth.admin_2fa_enabled'=>true,
        'database.default'=>'isolated', 'database.connections.isolated'=>['driver'=>'sqlite','database'=>':memory:'],
        'session.driver'=>'file', 'session.files'=>"$dir/sessions", 'session.lottery'=>[0, 100],
        'view.compiled'=>"$dir/views",
        'cache.default'=>'file', 'cache.prefix'=>basename($dir),
        'cache.stores.file'=>['driver'=>'file', 'path'=>"$dir/cache", 'lock_path'=>"$dir/cache"],
        'cache.app_data_store'=>in_array($case, ['native','fallback'], true) ? 'memcached' : 'file',
        'cache.stores.memcached.persistent_id'=>null, 'cache.stores.memcached.sasl'=>[null,null],
        'cache.stores.memcached.servers'=>[['host'=>'127.0.0.1','port'=>$case === 'native' ? 11349 : 1,'weight'=>100]],
    ]);
});
$kernel = $app->make(Kernel::class);
$app->instance('request', Request::create('http://localhost/'));
$kernel->bootstrap();
checkLogout(!$app->runningUnitTests(), 'CSRF bypass active');
$app['events']->listen(Illuminate\Console\Events\CommandStarting::class, function ($event) {
    throw new RuntimeException('Unexpected Artisan command '.$event->command);
});
$routes = $app['router']->getRoutes();
$route = $routes->getByName('logout');
checkLogout($route->methods() === ['POST'] && in_array('auth:web', $route->middleware(), true), 'Logout route');
foreach (['GET','HEAD'] as $method) {
    try {
        checkLogout($routes->match(Request::create('/logout', $method))->getActionName() !== $route->getActionName(), $method);
    } catch (Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException $e) {
        // A generic locale route may also match without entering the logout handler.
    }
}

DB::connection()->getPdo()->exec(<<<'SQL'
CREATE TABLE languages (id INTEGER PRIMARY KEY, lang_code TEXT, name TEXT, status INTEGER);
CREATE TABLE countries (id INTEGER PRIMARY KEY);
CREATE TABLE country_languages (language_id INTEGER, country_id INTEGER);
INSERT INTO languages VALUES (1,'en-us','English',1),(2,'fr-fr','French',1);
INSERT INTO countries VALUES (33);
INSERT INTO country_languages VALUES (2,33);
CREATE TABLE users (id INTEGER PRIMARY KEY, user_type TEXT, email TEXT, remember_token TEXT, password TEXT, updated_at TEXT);
CREATE TABLE otp_verifications (id INTEGER PRIMARY KEY, user_id INTEGER, otp_type TEXT, otp TEXT, expires_at TEXT);
CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY, tokenable_type TEXT, tokenable_id INTEGER, name TEXT,
 token TEXT, abilities TEXT, expires_at TEXT, created_at TEXT, updated_at TEXT);
SQL);
$role = match ($case) {
    'admin', 'pending', 'otp' => 'admin',
    'vendor' => 'vendor',
    default => 'user',
};
DB::table('users')->insert(['id'=>1, 'user_type'=>$role, 'email'=>'local@example.test',
    'remember_token'=>'original', 'password'=>'local-hash']);
$guard = Auth::guard('web');
$session = session()->driver();
$session->start();
$oldId = $session->getId();
$csrf = $session->token();
$session->put(['user_id'=>1, 'api_token'=>'session-only', 'lang_code'=>'fr-fr', 'lang_id'=>2,
    'compared_products'=>[11,12], 'recently_viewed_biz_11'=>[12], 'pending_review_business_id'=>11]);
if (in_array($case, ['pending','otp'], true)) {
    $session->put(['admin_2fa_pending'=>true,'admin_2fa_user_id'=>1,'admin_2fa_email'=>'local@example.test']);
} elseif (!in_array($case, ['guest','remember'], true)) {
    $session->put($guard->getName(), 1);
    if ($case === 'admin') {
        $session->put('admin_2fa_verified', true);
    }
}

if ($case === 'user') {
    foreach (['<x-logout-form />','<x-logout-form :dashboard="true" />'] as $index => $template) {
        $html = Blade::render($template);
        checkLogout(str_contains($html, 'method="POST"') && str_contains($html, 'action="'.route('logout').'"')
            && str_contains($html, 'name="_token"') && str_contains($html, $csrf)
            && str_contains($html, $index ? 'ni-signout' : 'fa-power-off'), 'Rendered logout form');
    }
}
$session->save();
$other = new Illuminate\Session\Store('second', $session->getHandler());
$other->start();
$other->put('visitor', 'unchanged');
$other->save();
$otherPath = "$dir/sessions/".$other->getId();
$otherHash = hash_file('sha256', $otherPath);

$encrypt = static fn ($name, $value) => app('encrypter')->encrypt(
    CookieValuePrefix::create($name, app('encrypter')->getKey()).$value, false
);
$cookies = [$session->getName()=>$encrypt($session->getName(), $oldId),
    'user_locale_v2'=>$encrypt('user_locale_v2','fr-fr')];
if ($case === 'remember') {
    $name = $guard->getRecallerName();
    $cookies[$name] = $encrypt($name, '1|original|local-hash');
}
$limitKeys = ['local@example.test|127.0.0.1','admin_2fa_1|127.0.0.1','admin_resend_2fa_1','api-test'];
foreach ($limitKeys as $key) {
    RateLimiter::hit($key, 300);
}
$event = (new Schedule())->command('batch-results:process')->everyMinute()->withoutOverlapping();
checkLogout($event->mutex->create($event), 'Initial scheduler mutex');
foreach (['static_texts_generation','localio:reference:v1:generation','ai_batch_last_poll'] as $key) {
    cache()->put($key, 'sentinel', 300);
}
PublicDataCache::editorial('logout-test', 300, fn () => 'warm');
$generation = cache()->get('localio:editorial:v1');
if ($case === 'native') {
    $memoryKey = 'localio:data:v1:'.hash('sha256', "$generation:logout-test");
    checkLogout(cache()->store('memcached')->has($memoryKey), 'No isolated Memcached hit');
}
if ($case === 'fallback') {
    checkLogout(request()->attributes->has('localio.memcached.offline'), 'Expected memory outage');
}

$input = match ($case) {
    'missing'=>[], 'invalid'=>['_token'=>'incorrect'], 'otp'=>['_token'=>$csrf, 'otp'=>'123456'],
    default=>['_token'=>$csrf],
};
if ($case === 'otp') {
    DB::table('otp_verifications')->insert(['user_id'=>1,'otp_type'=>'admin_2fa','otp'=>'123456','expires_at'=>now()->addMinutes(5)]);
}
$request = Request::create($case === 'otp' ? '/admin/verify-2fa' : '/logout', 'POST', $input, $cookies);
if (in_array($case, ['invalid','missing'], true)) {
    $request->headers->set('Accept', 'application/json');
}
$response = $kernel->handle($request);
$status = $response->getStatusCode();
$location = $response->headers->get('Location');
checkLogout($status < 500, "HTTP $status ".($response->exception?->getMessage() ?? ''));
if (in_array($case, ['missing','invalid'], true)) {
    checkLogout($status === 419 && $guard->check(), 'CSRF rejection');
} elseif ($case === 'guest') {
    checkLogout($status === 302 && $location === route('login'), 'Guest redirect');
} elseif ($case === 'pending') {
    checkLogout($location === route('admin.2fa.show') && session('admin_2fa_pending'), 'Pending OTP state');
} elseif ($case === 'otp') {
    checkLogout($location === route('admin_dashboard') && $guard->check() && session('admin_2fa_verified')
        && !session('admin_2fa_pending'), 'OTP verification');
} else {
    checkLogout($status === 302 && $location === route('home') && session('success') === 'You have logged out successfully', 'Home redirect');
    checkLogout($guard->guest() && $session->getId() !== $oldId && !file_exists("$dir/sessions/$oldId"), 'Old session');
    checkLogout($session->token() && $session->token() !== $csrf, 'CSRF rotation');
    foreach ([$guard->getName(),'api_token','user_id','compared_products','recently_viewed_biz_11','admin_2fa_verified','pending_review_business_id'] as $key) {
        checkLogout(!$session->has($key), "Stale $key");
    }
    $sent = collect($response->headers->getCookies())->keyBy(fn ($cookie) => $cookie->getName());
    checkLogout($request->cookie('user_locale_v2') === 'fr-fr' && !$sent->has('user_locale_v2'), 'Locale cookie');
    if ($case === 'remember') {
        checkLogout($sent->get($name)?->isCleared() && DB::table('users')->value('remember_token') !== 'original', 'Remember cookie');
    }
}
checkLogout(hash_file('sha256', $otherPath) === $otherHash, 'Other visitor');
foreach ($limitKeys as $key) {
    if ($case === 'otp' && str_starts_with($key, 'admin_2fa_')) {
        continue; // Successful verification intentionally clears just its own attempts.
    }
    checkLogout(RateLimiter::attempts($key) === 1, 'Rate limit lost');
}
checkLogout($event->mutex->exists($event), 'Scheduler mutex lost');
foreach (['static_texts_generation','localio:reference:v1:generation','ai_batch_last_poll'] as $key) {
    checkLogout(cache()->get($key) === 'sentinel', "Lost $key");
}
checkLogout(cache()->get('localio:editorial:v1') === $generation
    && PublicDataCache::editorial('logout-test', 300, fn () => 'miss') === 'warm', 'Lost public cache');
if ($case === 'native') {
    checkLogout(cache()->store('memcached')->has($memoryKey), 'Lost memory entry');
}
if ($case === 'user' || $case === 'admin') {
    // Follow the redirect with the browser's encrypted replacement session cookie.
    $cookies[$session->getName()] = $sent->get($session->getName())->getValue();
    Auth::forgetGuards();
    $home = $kernel->handle(Request::create($location, 'GET', [], $cookies));
    checkLogout($home->headers->get('Location') === url('/fr-fr') && getCurrentCountry() === 33, 'Locale and country after logout');
    checkLogout(Auth::guest() && $session->getId() !== $oldId, 'Still authenticated after redirect');
    $refresh = $kernel->handle(Request::create('/refresh-csrf', 'GET', [], $cookies));
    checkLogout($refresh->getStatusCode() === 200 && $refresh->getData()->token === $session->token()
        && $session->token() !== $csrf, 'Fresh guest CSRF');
    if ($case === 'admin') {
        $dashboard = $kernel->handle(Request::create('/admin-dashboard', 'GET', [], $cookies));
        checkLogout($dashboard->headers->get('Location') === route('login'), 'Dashboard still accessible');
    }
}
echo "PASS $case HTTP $status\n";
