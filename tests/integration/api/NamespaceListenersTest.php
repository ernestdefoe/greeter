<?php

namespace ErnestDefoe\Greeter\Tests\integration\api;

use Flarum\Testing\integration\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Gatehouse declared Ernestdefoe\Gatehouse\ (lower-case d) before 1.5.1, and from 1.5.2 it also dispatches each
 * event under that old name for listeners written before the rename. This extension listens to the new
 * name only, so it hears each event exactly once.
 */
class NamespaceListenersTest extends TestCase
{
    #[Test]
    public function the_gatehouse_events_are_heard_under_the_new_name_only(): void
    {
        $this->extension('flarum-messages', 'ernestdefoe-gatehouse', 'ernestdefoe-greeter');
        $events = $this->app()->getContainer()->make('events');

        $this->assertArrayHasKey('ErnestDefoe\\Gatehouse\\Event\\Approved', $events->getRawListeners());
        $this->assertArrayNotHasKey('Ernestdefoe\\Gatehouse\\Event\\Approved', $events->getRawListeners(), 'only Gatehouse\'s own re-dispatch may use the old name');
    }
}
