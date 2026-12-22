<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;
use Tests\Fixtures\Post;
use Tests\Fixtures\User;
use Tests\Fixtures\TimedPost;
use Sofa\ModelLocking\ModelLock;
use Sofa\ModelLocking\ModelLocked;
use Sofa\ModelLocking\ModelUnlocked;
use Illuminate\Support\Facades\Event;
use Sofa\ModelLocking\ModelUnlockRequested;

class LockingTest extends TestCase
{
    private Post $post;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2030-01-01 12:00:00'));

        $this->user = User::create(['name' => 'Locker']);
        $this->post = Post::create(['title' => 'Locked post']);
    }

    public function test_it_checks_if_active_lock_for_model_exists()
    {
        $this->assertFalse((bool) $this->post->isLocked());

        $this->post->lock();

        $this->assertTrue($this->post->isLocked());
    }

    public function test_it_checks_if_existing_lock_is_still_active()
    {
        $this->post->lock('1 minute');
        $this->assertTrue($this->post->isLocked());

        $this->travel(2)->minutes();

        $this->assertFalse((bool) $this->post->isLocked());
    }

    public function test_it_gets_user_who_locked_model()
    {
        $this->post->lock('1 minute', $this->user);

        $this->assertTrue($this->post->lockedBy()->is($this->user));
        $this->assertTrue($this->post->fresh()->lockedBy()->is($this->user));
    }

    public function test_it_gets_null_as_timestamp_and_user_if_model_is_not_locked()
    {
        $this->assertNull($this->post->lockedUntil());
        $this->assertNull($this->post->lockedBy());
    }

    public function test_it_sets_authenticated_user_by_default_as_the_one_locking_the_model()
    {
        $this->actingAs($this->user);

        $this->post->lock();

        $this->assertTrue($this->post->lockedBy()->is($this->user));
    }

    public function test_it_unlocks_the_model_on_demand()
    {
        $this->post->lock();
        $this->assertTrue($this->post->isLocked());

        $this->post->unlock();

        $this->assertFalse($this->post->relationLoaded('modelLock'));
        $this->assertSame(0, ModelLock::count());
        $this->assertFalse((bool) $this->post->fresh()->isLocked());
    }

    public function test_it_lets_you_request_unlock_of_a_locked_model()
    {
        $this->post->lock('5 minutes');
        $until = $this->post->lockedUntil()->toDateTimeString();

        $result = $this->post->requestUnlock();

        $this->assertSame($until, $result->toDateTimeString());
        $this->assertSame($until, $this->post->lockedUntil()->toDateTimeString());
    }

    public function test_it_does_nothing_when_unlock_is_requested_for_not_locked_model()
    {
        Event::fake([ModelUnlockRequested::class]);

        $this->assertNull($this->post->requestUnlock());

        Event::assertNotDispatched(ModelUnlockRequested::class);
    }

    public function test_it_allows_setting_lock_shortening_when_unlock_request_is_made()
    {
        config(['model_locking.request_shorten_duration' => '66 seconds']);

        $this->post->lock('5 minutes');
        $this->post->requestUnlock();

        $expected = Carbon::now()->addSeconds(66)->toDateTimeString();

        $this->assertSame($expected, $this->post->lockedUntil()->toDateTimeString());
        $this->assertSame($expected, ModelLock::first()->locked_until->toDateTimeString());
    }

    public function test_it_verifies_if_model_can_be_accessed_with_provided_token()
    {
        $token = $this->post->lock();

        $this->assertFalse($this->post->isAccessible('invalid_token'));
        $this->assertTrue($this->post->isAccessible($token));

        $this->post->lock('-1 minute');
        $this->assertTrue($this->post->isAccessible());
    }

    public function test_it_allows_passing_user_id_as_locking_user()
    {
        $this->post->lock('11 minutes', 11);

        $this->assertSame(11, $this->post->modelLock->user_id);
        $this->assertEquals(11, ModelLock::first()->user_id);
    }

    public function test_it_allows_passing_user_instance_as_only_param_to_lock_method()
    {
        $other = (new User())->forceFill(['id' => 99]);

        $this->post->lock($other);

        $this->assertSame(99, $this->post->modelLock->user_id);
    }

    public function test_it_locks_the_model_for_provided_time_by_given_user()
    {
        $this->post->lock('2 minutes', $this->user);

        $this->assertSame(
            Carbon::now()->addMinutes(2)->toDateTimeString(),
            $this->post->lockedUntil()->toDateTimeString()
        );
        $this->assertTrue($this->post->lockedBy()->is($this->user));
    }

    public function test_lock_duration_property_on_the_model_comes_next()
    {
        $post = TimedPost::create(['title' => 'Timed']);

        $post->lock();

        $this->assertSame(
            Carbon::now()->addMinutes(3)->toDateTimeString(),
            $post->lockedUntil()->toDateTimeString()
        );
    }

    public function test_lock_duration_falls_back_to_the_config()
    {
        config([
            'model_locking.duration' => '10 minutes',
            'model_locking.use_authenticated_user' => false,
        ]);

        $this->post->lock();

        $this->assertSame(
            Carbon::now()->addMinutes(10)->toDateTimeString(),
            $this->post->lockedUntil()->toDateTimeString()
        );
    }

    public function test_lock_duration_finally_defaults_to_five_minutes()
    {
        $this->post->lock();

        $this->assertSame(
            Carbon::now()->addMinutes(5)->toDateTimeString(),
            $this->post->lockedUntil()->toDateTimeString()
        );
    }

    public function test_it_fires_event_when_model_is_being_locked()
    {
        Event::fake([ModelLocked::class]);

        $this->post->lock();

        Event::assertDispatchedTimes(ModelLocked::class, 1);
        Event::assertDispatched(ModelLocked::class, fn ($event) => $event->model->is($this->post));
    }

    public function test_it_fires_event_when_model_is_being_unlocked()
    {
        Event::fake([ModelUnlocked::class]);

        $this->post->lock();
        $this->post->unlock();

        Event::assertDispatchedTimes(ModelUnlocked::class, 1);
        Event::assertDispatched(ModelUnlocked::class, fn ($event) => $event->model->is($this->post));
    }

    public function test_it_fires_event_when_unlock_request_is_made_with_requesting_user_and_message()
    {
        Event::fake([ModelUnlockRequested::class]);

        $this->post->lock();
        $this->post->requestUnlock('requesting user', 'request message');

        Event::assertDispatchedTimes(ModelUnlockRequested::class, 1);
        Event::assertDispatched(ModelUnlockRequested::class, function ($event) {
            return $event->model->is($this->post)
                && $event->user === 'requesting user'
                && $event->message === 'request message';
        });
    }

    public function test_relocking_an_active_lock_keeps_the_token_and_extends_the_lock()
    {
        $token = $this->post->lock('5 minutes');
        $first = ModelLock::first()->locked_until->toDateTimeString();

        $this->travel(1)->minutes();

        $this->assertSame($token, $this->post->lock('5 minutes'));

        $this->assertSame(1, ModelLock::count());
        $lock = ModelLock::first();
        $this->assertSame($token, $lock->token);
        $this->assertSame(
            Carbon::now()->addMinutes(5)->toDateTimeString(),
            $lock->locked_until->toDateTimeString()
        );
        $this->assertNotSame($first, $lock->locked_until->toDateTimeString());
    }
}
