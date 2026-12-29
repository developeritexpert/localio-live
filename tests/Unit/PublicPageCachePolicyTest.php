<?php

namespace Tests\Unit;

use App\Services\PublicEdgePages;
use App\Services\PublicPageCachePolicy as Policy;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use PHPUnit\Framework\TestCase;

final class PublicPageCachePolicyTest extends TestCase
{
    private Container $previous;

    protected function setUp(): void
    {
        $this->previous = Container::getInstance();
        $app = new Application();
        $app->instance('config', new Repository([
            'app' => ['locale' => 'en-us'],
            'public_pages' => [
                'disclosure' => true, 'ttl' => 120,
                'zone' => str_repeat('a', 32), 'purge_token' => str_repeat('b', 32),
                'groups' => ['categories' => ['enabled' => true]],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
    }

    private function request(string $path = '/en-us/categories', string $method = 'GET'): Request
    {
        $request = Request::create('https://localio.com'.$path, $method, [], [], [], ['HTTP_ACCEPT' => '*/*']);
        $pilot = $path === Policy::PILOT;
        $route = new Route('GET', $pilot ? '{locale}/affiliate-disclosure' : '{locale}/categories', [
            'uses' => 'Controller@index', 'controller' => 'Controller@index', 'as' => $pilot ? 'affiliate-disclosure' : 'categories',
        ]);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }

    public function test_continuation_requires_the_initial_guest_ranking(): void
    {
        $state = [
            'langId' => 1, 'perPage' => 4, 'nextPage' => 2, 'startRank' => 5,
            'cursor' => 'public-ranking', 'categorySlug' => null, 'selectedCategoryId' => '',
            'selectedSubcategoryId' => '', 'searchTerm' => '', 'selectedRatings' => [[], ['s' => 'arr']],
            'selectedOptions' => [[], ['s' => 'arr']], 'minPrice' => 0, 'maxPrice' => 699,
            'isPriceFilterActive' => false, 'sortBy' => 'highest_rated', 'seenIds' => [[1,2,3,4], ['s' => 'arr']],
            'chunkIds' => [[], ['s' => 'arr']], 'localeCode' => 'en-us', 'loaded' => false,
            'hasMore' => false, 'nextCursor' => null,
        ];
        self::assertTrue($this->guestWidget('top', 'top-rated-more', $state));
        foreach (['loaded' => true, 'localeCode' => 'de-de', 'searchTerm' => 'private',
            'selectedRatings' => [[5]], 'userId' => 9, 'nextPage' => 3] as $key => $value) {
            self::assertFalse($this->guestWidget('top', 'top-rated-more', [$key => $value] + $state));
        }
        self::assertFalse($this->guestWidget('top', 'unknown-widget', $state));
        self::assertFalse($this->guestWidget('business_faqs', 'top-rated-more', $state));
    }

    public function test_faq_requires_a_pristine_guest_review_form(): void
    {
        $state = ['show' => false, 'step' => 1, 'proSearch' => '', 'conSearch' => '', 'proLimit' => 30, 'conLimit' => 30]
            + array_fill_keys(['businessId', 'businessName', 'businessIcon', 'recommend', 'title2', 'comment', 'reviewId'], null)
            + array_fill_keys(['criteria', 'criteriaRatings', 'categoryIds', 'selectedPros', 'selectedCons'], [[], ['s' => 'arr']]);
        self::assertTrue($this->guestWidget('business_faqs', 'add-review', $state));
        foreach (['show' => true, 'comment' => 'draft', 'reviewId' => 1, 'selectedPros' => [[5]],
            'proSearch' => 'private', 'extra' => 'unexpected'] as $key => $value) {
            self::assertFalse($this->guestWidget('business_faqs', 'add-review', [$key => $value] + $state));
        }
        self::assertFalse($this->guestWidget('top', 'add-review', $state));
    }

    private function guestWidget(string $type, string $widget, array $state): bool
    {
        config(["public_pages.groups.$type.enabled" => true]);
        $top = $type === 'top';
        $path = $top ? '/en-us/top-rated' : '/en-us/gamehoster/faqs';
        $request = Request::create('https://localio.com'.$path, 'GET', [], [], [], ['HTTP_ACCEPT' => '*/*']);
        $controller = $top ? 'Controller@topRatedProduct' : 'Controller@handleBusinessSubPage';
        $route = new Route('GET', '{locale}'.substr($path, 6), ['controller' => $controller, 'uses' => $controller]);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setLaravelSession(new Store('test', new ArraySessionHandler(10)));
        $request->session()->put(['lang_id' => 1, 'lang_code' => 'en-us']);
        $business = new \App\Models\Business();
        $business->status = 1;
        $business->setRelation('translations', collect([(object) ['lang_id' => 1, 'slug' => 'gamehoster', 'status' => 1]]));
        $view = $this->createMock(\Illuminate\View\View::class);
        $view->method('name')->willReturn($top ? 'User.product.top_rated_product' : 'User.product.business_faqs');
        $business->id = 3;
        $faq = (new \App\Models\BusinessFaq)->forceFill(['id' => 9, 'business_id' => 3, 'status' => 1]);
        $faq->setRelation('translations', collect([(object) [
            'business_faq_id' => 9, 'lang_id' => 1, 'question' => 'Question', 'answer' => 'Answer',
        ]]));
        $view->method('getData')->willReturn(['business' => $business, 'allFaqs' => collect([$faq])]);
        $snapshot = htmlspecialchars(json_encode(['data' => $state, 'memo' => [
            'name' => $widget, 'path' => $request->path(), 'locale' => 'en-us',
        ]]), ENT_QUOTES);
        $response = new Response('<link rel="canonical" href="https://localio.com'.$path.'"><div data-faq-id="9" wire:snapshot="'.$snapshot.'"></div>');
        $response->original = $view;

        return PublicEdgePages::safe($request, $response, $type);
    }

    public function test_only_bare_wildcard_adds_eligibility(): void
    {
        foreach (['*/*', 'text/html', 'text/html,application/xhtml+xml,*/*;q=0.8'] as $accept) {
            $request = $this->request();
            $request->headers->set('Accept', $accept);
            self::assertSame('categories', PublicEdgePages::candidate($request));
        }
        foreach (['', '*/*;q=0', 'image/png,*/*', 'application/json', 'application/problem+json,*/*',
            '*/*,application/json', 'text/html,application/json', ['*/*', 'application/json']] as $accept) {
            $request = $this->request();
            $request->headers->set('Accept', $accept);
            self::assertNull(PublicEdgePages::candidate($request));
        }
        self::assertFalse(Policy::anonymousHtmlRequest($this->request(), '/en-us/categories'));
    }

    public function test_wildcard_preserves_request_restrictions(): void
    {
        foreach (['Cookie', 'Authorization', 'X-Requested-With', 'X-Livewire', 'Range', 'Content-Type'] as $header) {
            $request = $this->request();
            $request->headers->set($header, 'present');
            self::assertNull(PublicEdgePages::candidate($request));
        }
        foreach (['/api/categories', '/admin/categories', '/en-us/categories?page=2'] as $path) {
            self::assertNull(PublicEdgePages::candidate($this->request($path)));
        }
        self::assertNull(PublicEdgePages::candidate($this->request('/en-us/categories', 'HEAD')));
        $request = $this->request();
        $request->setUserResolver(fn () => new \stdClass());
        self::assertNull(PublicEdgePages::candidate($request));
    }

    public function test_final_response_must_remain_anonymous_html(): void
    {
        $html = 'name="csrf-token" content="" data-csrf="" name="_token" value="" window.userTrackToken = null;'
            .str_repeat('window.userId = null; wire:snapshot="&quot;name&quot;:&quot;header-search-bar&quot;"', 2);

        foreach (['guest', 'user', 'session', 'cookie', 'json', 'personalized'] as $case) {
            $request = $this->request(Policy::PILOT);
            self::assertSame('en-us', Policy::candidateLocale($request));
            $request->attributes->set('localio.edge', 'disclosure');
            $request->setLaravelSession(new Store('test', new ArraySessionHandler(10)));
            $response = new Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
            match ($case) {
                'user' => $request->setUserResolver(fn () => new \stdClass()),
                'session' => $request->session()->put('cart', [1]),
                'cookie' => $response->headers->set('Set-Cookie', 'id=1'),
                'json' => $response->headers->set('Content-Type', 'application/json'),
                'personalized' => $response->setContent(str_replace('userId = null', 'userId = 42', $html)),
                default => null,
            };
            (new Policy())->finalizeDisclosure(new RequestHandled($request, $response));
            self::assertSame($case === 'guest' ? 'public, max-age=60, must-revalidate' : 'no-store',
                $response->headers->get('Cloudflare-CDN-Cache-Control'), $case);
        }
    }
}
