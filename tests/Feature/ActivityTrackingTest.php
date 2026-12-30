<?php

namespace Tests\Feature;

use App\Http\Controllers\ActivityController;
use App\Services\InterestTracker;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ActivityTrackingTest extends TestCase
{
    public function test_explicit_pause_stops_collection_and_keeps_response_private(): void
    {
        config(['activity.driver' => 'off']);
        $this->postJson('/api/track-activity', ['session_id' => 'test', 'activity' => ['type' => 'view', 'business_id' => 1]])
            ->assertStatus(503)->assertJson(['status' => 'error'])->assertHeaderMissing('Set-Cookie')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_mysql_mode_does_not_accept_spoofed_users_or_invalid_payloads(): void
    {
        config(['activity.driver' => 'mysql']);
        $this->postJson('/api/track-activity', [])->assertStatus(422);
        $this->postJson('/api/track-activity', [
            'user_id' => 3, 'user_track_token' => str_repeat('0', 64),
            'session_id' => 'test', 'activity' => ['type' => 'view', 'business_id' => 1],
        ])->assertForbidden();
    }

    // Run on an isolated, prepared MySQL test database. No production connections or migrations.
    public function test_mysql_recording_deduplication_expiry_and_interest_updates(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql' || !preg_match('/^localio_test_[a-z0-9]+$/', $db->getDatabaseName())) {
            self::markTestSkipped('Requires a dedicated localio_test_* MySQL fixture.');
        }
        config(['activity.driver' => 'mysql', 'cache.stores.file' => ['driver' => 'array']]);
        Cache::forgetDriver('file');
        Queue::fake();
        $user = random_int(1000000, 2000000);
        $session = bin2hex(random_bytes(16));
        $tracker = app(InterestTracker::class);
        $activity = ['type' => 'view', 'business_id' => 20];
        $events = $db->table('user_activities')->where('session_id', $session);
        $interests = $db->table('user_interests')->where('user_id', $user);
        self::assertFalse($interests->exists());
        try {
            $payload = ['session_id' => $session, 'activity' => $activity];
            $this->postJson('/api/track-activity', $payload)->assertOk()->assertJson(['recorded' => true]);
            $db->enableQueryLog();
            $this->postJson('/api/track-activity', $payload)->assertOk()->assertJson(['recorded' => false]);
            foreach ($db->getQueryLog() as $query) {
                self::assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|replace)/i', $query['query']);
            }
            $db->disableQueryLog();
            $payload += ['user_id' => $user, 'user_track_token' => ActivityController::signUserId($user)];
            $this->postJson('/api/track-activity', $payload)->assertOk()->assertJson(['recorded' => true]);
            self::assertSame(2, $events->count());
            self::assertSame(0.8, $tracker->getUserInterests($user)[0]['score']);
            $this->travel(301)->seconds();
            self::assertTrue($tracker->trackActivity($user, $session, $activity));
            self::assertSame(1.6, (float) $interests->value('score'));
            self::assertTrue($tracker->trackActivity($user, $session, [
                'type' => 'engagement', 'duration' => 60, 'metadata' => ['engagement_ratio' => 0.8],
                'business_id' => 20, 'category_id' => '7', 'product_id' => 3,
            ]));
            self::assertSame(3, $interests->count());
            self::assertSame(7.36, (float) (clone $interests)->where('interest_type', 'business')->value('score'));
            $this->travel(31)->days();
            self::assertTrue($tracker->trackActivity($user, $session, $activity));
            self::assertSame(0.8, (float) (clone $interests)->where('interest_type', 'business')->value('score'));
            self::assertSame(1, $tracker->deleteSpecificDeal($user, 20, 'business'));
            self::assertSame([], $tracker->getUserInterests($user, 'business'));
            // Fail after the insert. Both the activity and the connection lock must be released.
            $fail = true;
            $db->listen(static function ($query) use (&$fail) {
                if ($fail && str_starts_with($query->sql, 'insert into `user_activities')) {
                    $fail = false;
                    throw new \RuntimeException('simulated write failure');
                }
            });
            $retry = ['type' => 'click', 'business_id' => 20];
            $before = $events->count();
            try {
                $tracker->trackActivity($user, $session, $retry);
                self::fail('Expected activity insert failure.');
            } catch (\RuntimeException $error) {
                self::assertSame('simulated write failure', $error->getMessage());
            }
            self::assertSame($before, $events->count());
            self::assertTrue($tracker->trackActivity($user, $session, $retry));
            Queue::assertNothingPushed();
        } finally {
            $this->travelBack();
            $events->delete();
            $interests->delete();
        }
    }
}
