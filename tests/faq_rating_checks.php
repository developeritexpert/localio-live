<?php
// CLI only. Pass a disposable MySQL 8 socket under /tmp/faqtest.*/mysql.sock.
// Uses a fresh, empty database called faqtest. Never load the project .env.
use App\Services\FaqRatings;
use App\Services\FaqRatingReport;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

if (PHP_SAPI !== 'cli' || !preg_match('~^/tmp/faqtest\.[a-zA-Z0-9]+/mysql\.sock$~D',$argv[1]??'')) exit(2);
require __DIR__.'/../vendor/autoload.php';
$dir = dirname($argv[1]);
$app = require __DIR__.'/../bootstrap/app.php';
$app->useStoragePath($dir);
$app->useEnvironmentPath($dir);
if ($app->configurationIsCached() || is_file($app->getCachedRoutesPath())) exit(2);
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class, function ($app) use ($dir) {
    $app->instance('env','local');
    config(['database.default'=>'isolated','database.connections.isolated'=>[
        'driver'=>'mysql','unix_socket'=>$dir.'/mysql.sock','username'=>'root','password'=>'','database'=>'faqtest',
        'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','strict'=>true],
        'session.driver'=>'array','cache.default'=>'array','cache.app_data_store'=>'file','cache.stores.file.path'=>$dir,
        'app.key'=>'base64:'.base64_encode(random_bytes(32)),'view.compiled'=>$dir,'logging.default'=>'null']);
});
$kernel = $app->make(Kernel::class);
$app->instance('request',Request::create('/'));
$kernel->bootstrap();
set_exception_handler(static function ($e) {fwrite(STDERR, substr((string)$e,0,1100));exit(1);});
function expectFaq($ok,$msg) { if (!$ok) throw new RuntimeException($msg); }
$db = DB::connection();
if (!$db->select('show tables')) {
    $db->getPdo()->exec(<<<'SQL'
CREATE TABLE business_faqs (id bigint unsigned primary key,business_id int,status int,helpful_count int default 0,not_helpful_count int default 0,updated_at timestamp null);
CREATE TABLE business_faq_feedbacks (id bigint unsigned primary key auto_increment,business_faq_id bigint unsigned not null,user_id bigint unsigned,is_helpful tinyint,report_reason text,created_at timestamp null,updated_at timestamp null, FOREIGN KEY (business_faq_id) REFERENCES business_faqs(id) ON DELETE CASCADE);
CREATE TABLE businesses(id int primary key,status int);
CREATE TABLE business_translations(business_id int,lang_id int,short_description text,description text);
CREATE TABLE business_faq_translations(business_faq_id int,lang_id int,question text,answer text,id int auto_increment primary key);
CREATE TABLE categories(id int primary key,status int);
CREATE TABLE category_translations(category_id int,lang_id int,status int,faqs text);
CREATE TABLE top_product_contents(lang_id int,meta_key text,meta_value text);
CREATE TABLE faqs(id int primary key,status varchar(20));
CREATE TABLE faq_translations(faq_id int,lang_id int,question text,answer text);
INSERT INTO businesses VALUES (1,1);
INSERT INTO business_translations VALUES (1,1,'public','description');
INSERT INTO business_faqs (id,business_id,status) VALUES(1,1,1),(2,1,0),(3,1,1),(4,1,1);
INSERT INTO business_faq_translations (business_faq_id,lang_id,question,answer) VALUES(1,1,'One','First'),(1,2,'Deux','Second'),(2,1,'Inactive','Inactive'),(3,1,'Third','Test'),(4,1,'Fourth','Test');
INSERT INTO business_faq_feedbacks (business_faq_id,user_id,is_helpful,report_reason) VALUES(1,1,NULL,'issue'),(3,5,1,NULL);
INSERT INTO categories VALUES(1,1);
INSERT INTO faqs VALUES(1,'active');
INSERT INTO faq_translations VALUES(1,1,'Help','Text');
SQL);
    (require __DIR__.'/../database/migrations/2026_12_24_120000_scope_faq_feedback_to_answers.php')->up();
}
$item=['question'=>'Web & hosting?', 'answer'=>"A test\nwith ".chr(195).chr(169)];
DB::table('category_translations')->delete();
DB::table('category_translations')->insert(['category_id'=>1,'lang_id'=>1,'status'=>1,'faqs'=>json_encode([$item])]);
DB::table('business_faq_feedbacks')->whereNotNull('answer_key')->delete();
DB::table('business_faqs')->update(['helpful_count'=>0,'not_helpful_count'=>0]);
$send = function($id,$key,$choice=true,$csrf=true,$states=false) use ($kernel) {
    Auth::forgetGuards();
    if ($id) Auth::guard()->setUser((new App\Models\User)->forceFill(['id'=>$id]));
    session()->start();
    $data=$states ? ['keys'=>$key] : ['key'=>$key, 'is_helpful'=>$choice];
    $data['_token']=$csrf ? session()->token() : 'bad';
    $request = Request::create($states ? '/business-faq/ratings' : '/business-faq/vote','POST',$data,[],[],['HTTP_ACCEPT'=>'application/json']);
    $request->cookies->replace([config('session.cookie')=>app('encrypter')->encrypt(
        Illuminate\Cookie\CookieValuePrefix::create(config('session.cookie'),app('encrypter')->getKey()).session()->getId(),false)]);
    session()->save();
    $res=$kernel->handle($request);
    if ($res->status()===500) throw $res->exception;
    return $states ? $res : $res->status();
};
$key='business:1:1';
expectFaq($send(0,$key)===401,'guest');
expectFaq($send(1,$key,true,false)===419,'csrf');
expectFaq($send(1,'bad')===422 && $send(1,$key,'maybe')===422,'malformed');
expectFaq($send(1,'business:999:1')===404 && $send(1,'business:2:1')===404,'unknown/inactive');
$db->enableQueryLog();
expectFaq($send(1,$key,false)===201,'first vote');
echo count($db->getQueryLog())." queries for business vote\n";
expectFaq($send(1,$key,true)===409 && $send(2,$key,false)===201 && $send(3,$key,true)===201,'repeat and independent');
expectFaq($send(5,'business:3:1')===409,'legacy');
expectFaq($send(1,'business:1:2')===201 && $send(1,'help:1:1')===201,'language and source');
$category=FaqRatings::jsonKey('category',1,1,$item);
$top=FaqRatings::jsonKey('top',1,1,FaqRatings::DIRECTORY[0]);
expectFaq($send(1,$category)===201 && $send(1,$top)===201,'JSON');
$db->flushQueryLog();
$states=FaqRatings::states(1,[$category,$key,$top,'help:1:1','business:1:2']);
expectFaq(count($states)===5 && !$states[$key] && count($db->getQueryLog())===1,'refresh');
$batch=$send(1,array_keys($states),true,true,true);
expectFaq($batch->status()===200 && $batch->headers->hasCacheControlDirective('no-store')
    && $batch->getData(true)['votes']==$states,'private batch from HTTP');
expectFaq($send(0,[$key],true,true,true)->status()===401,'guest state denial');
expectFaq($send(2,[$key,$category],true,true,true)->getData(true)['votes']===[$key=>false],'per user');
$report=new FaqRatingReport;
foreach (['business','category','help','top','legacy'] as $source) {
    $db->flushQueryLog();
    $list=$report->listing($source,'all','lowest');
    expectFaq($list->first()->total>0 && count($db->getQueryLog())===1,$source);
}
foreach (['rated'=>2,'positive'=>1,'negative'=>1,'unrated'=>2,'tied'=>0] as $filter=>$n) {
    expectFaq($report->listing('business',$filter,'lowest')->count()===$n,$filter);
}
foreach (['lowest','negative','total'] as $sort) {
    $first=$report->listing('business','all',$sort)->first();
    expectFaq($first->total===3 && (int)$first->yes_count===1 && (int)$first->no_count===2 && abs($first->percentage-33.3333)<0.01,$sort);
}
expectFaq(DB::table('business_faqs')->where('id',1)->value('helpful_count')===2,'counter');
echo "PASS rating, CSRF, legacy, language, admin aggregation, filtering, sorting\n";
if (function_exists('pcntl_fork')) {
    DB::disconnect();
    $children = [];
    $start = microtime(true)+0.3;
    for ($i=0; $i<4; ++$i) {
        $pid = pcntl_fork();
        if ($pid===0) {
            usleep(max(0,(int)(($start-microtime(true))*1000000)));
            $result=$send(9,'business:4:1',(bool)($i%2));
            exit(match ($result) {201=>0,409=>10,default=>2});
        }
        expectFaq($pid>0,'fork');
        $children[]=$pid;
    }
    $codes=[];
    foreach ($children as $pid) {
        pcntl_waitpid($pid,$status);
        $codes[]=pcntl_wexitstatus($status);
    }
    sort($codes);
    expectFaq($codes===[0,10,10,10], 'race '.json_encode($codes));
    $row=DB::table('business_faqs')->where('id',4)->first();
    expectFaq($row->helpful_count+$row->not_helpful_count===1,'duplicate counter');
    echo "PASS concurrent HTTP requests, one winner and three conflicts\n";
}
// Render the actual admin content section without requiring unrelated dashboard data.
$view=app(App\Http\Controllers\FaqRatingController::class)->index(Request::create('/admin-dashboard/faqs/ratings'),$report);
$template=str_replace(["@extends('admin_layout.master')","@section('content')",'@endsection'],'',file_get_contents($view->getPath()));
$html=Illuminate\Support\Facades\Blade::render($template,$view->getData(),true);
expectFaq(str_contains($html,'33.3%') && str_contains($html,'/admin-dashboard/businesses/faq/1'),'admin Blade');
$router=app('router')->getRoutes();
expectFaq(in_array('admin',$router->getByName('admin.faq.ratings')->middleware(),true),'admin guard');
expectFaq(in_array('auth:web',$router->getByName('faq.ratings.states')->middleware(),true),'state guard');
echo "PASS admin view and route guards\n";
