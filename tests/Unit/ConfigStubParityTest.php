<?php

namespace Tests\Unit;

use Tests\TestCase;
use ReflectionClass;
use Tests\Fixtures\Post;
use Sofa\ModelLocking\LockEvent;

class ConfigStubParityTest extends TestCase
{
    /** @var array */
    private $stub;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stub = require __DIR__ . '/../../published/config.stub';
    }

    /**
     * Concrete LockEvent subclasses shipped in src/.
     *
     * @return string[]
     */
    private function lockEvents()
    {
        $events = [];

        foreach (glob(__DIR__ . '/../../src/*.php') as $file) {
            $class = 'Sofa\\ModelLocking\\' . basename($file, '.php');
            $reflection = new ReflectionClass($class);

            if ($reflection->isSubclassOf(LockEvent::class) && ! $reflection->isAbstract()) {
                $events[] = $class;
            }
        }

        sort($events);

        return $events;
    }

    public function test_the_shipped_events_are_discovered()
    {
        $this->assertSame([
            'Sofa\ModelLocking\ModelLocked',
            'Sofa\ModelLocking\ModelUnlockRequested',
            'Sofa\ModelLocking\ModelUnlocked',
        ], $this->lockEvents());
    }

    public function test_every_event_reads_exactly_one_channel_and_every_channel_is_read_once()
    {
        $probes = [];

        foreach (array_keys($this->stub['channels']) as $key) {
            $probes[$key] = ['probe-channel-' . $key];
        }

        config(['model_locking' => array_replace($this->stub, ['channels' => $probes])]);

        $readBy = array_fill_keys(array_keys($probes), []);

        foreach ($this->lockEvents() as $event) {
            $channels = (new $event(new Post()))->broadcastOn();

            $matched = array_keys(array_filter($probes, function ($probe) use ($channels) {
                return $probe === $channels;
            }));

            $this->assertCount(1, $matched, "{$event} must read exactly one key of channels");

            $readBy[$matched[0]][] = $event;
        }

        foreach ($readBy as $key => $events) {
            $this->assertCount(1, $events, "channels.{$key} must be read by exactly one event");
        }
    }

    public function test_broadcast_as_keys_equal_the_event_set()
    {
        $configured = array_keys($this->stub['broadcast_as']);
        sort($configured);

        $this->assertSame($this->lockEvents(), $configured);
    }

    public function test_every_event_resolves_its_configured_alias_and_falls_back_to_its_class()
    {
        $aliases = [];

        foreach ($this->lockEvents() as $event) {
            $aliases[$event] = 'alias-' . class_basename($event);
        }

        config(['model_locking' => array_replace($this->stub, ['broadcast_as' => $aliases])]);

        foreach ($this->lockEvents() as $event) {
            $this->assertSame($aliases[$event], (new $event(new Post()))->broadcastAs());
        }

        config(['model_locking' => $this->stub]);

        foreach ($this->lockEvents() as $event) {
            $this->assertSame($event, (new $event(new Post()))->broadcastAs());
        }
    }
}
