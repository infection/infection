<?php

declare(strict_types=1);

namespace Infection\Tests\Fixtures\Event;

use Infection\Event\Subscriber\EventSubscriber;
use Infection\Event\Subscriber\SubscriberFactory;

final readonly class DummySubscriberFactory implements SubscriberFactory
{
    public function __construct(private EventSubscriber $subscriber)
    {
    }

    public function create(): EventSubscriber
    {
        return $this->subscriber;
    }
}
