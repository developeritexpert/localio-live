<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class HealthCheckTest extends TestCase
{
    public function test_health_check_is_stateless_and_uncacheable(): void
    {
        DB::listen(fn () => self::fail('Health check ran a database query.'));

        foreach (['' => 'ok', '?probe=invalid' => 'ok', '?probe='.str_repeat('a', 32) => 'ok:'.str_repeat('a', 32)] as $query => $body) {
            $response = $this->get('/healthz'.$query);
            $response->assertOk()->assertContent($body)
                ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
                ->assertHeader('Cloudflare-CDN-Cache-Control', 'no-store')
                ->assertHeaderMissing('Location')
                ->assertHeaderMissing('Set-Cookie');
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertFalse(request()->hasSession());
        }
    }
}
