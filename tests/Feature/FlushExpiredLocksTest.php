<?php

namespace Tests\Feature;

use Carbon\Carbon;
use Tests\TestCase;
use Tests\Fixtures\Post;
use Sofa\ModelLocking\ModelLock;
use Sofa\ModelLocking\ModelUnlocked;
use Illuminate\Support\Facades\Event;

class FlushExpiredLocksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2030-01-01 12:00:00'));
    }

    public function test_it_flushes_only_expired_locks_and_fires_unlocked_events()
    {
        $expiredA = Post::create(['title' => 'A']);
        $expiredB = Post::create(['title' => 'B']);
        $active = Post::create(['title' => 'C']);

        $expiredA->lock('1 minute');
        $expiredB->lock('1 minute');
        $active->lock('10 minutes');

        $this->travel(2)->minutes();

        Event::fake([ModelUnlocked::class]);

        $this->artisan('locks:flush')
            ->expectsOutput('Expired model locks flushed!')
            ->assertExitCode(0);

        $this->assertSame(1, ModelLock::count());
        $this->assertTrue(ModelLock::first()->model->is($active));

        Event::assertDispatchedTimes(ModelUnlocked::class, 2);
        Event::assertDispatched(ModelUnlocked::class, fn ($e) => $e->model->is($expiredA));
        Event::assertDispatched(ModelUnlocked::class, fn ($e) => $e->model->is($expiredB));
        Event::assertNotDispatched(ModelUnlocked::class, fn ($e) => $e->model->is($active));
    }

    public function test_it_does_nothing_when_there_are_no_locks()
    {
        Event::fake([ModelUnlocked::class]);

        $this->artisan('locks:flush')
            ->expectsOutput('Expired model locks flushed!')
            ->assertExitCode(0);

        $this->assertSame(0, ModelLock::count());
        Event::assertNotDispatched(ModelUnlocked::class);
    }
}
