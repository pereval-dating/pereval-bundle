<?php
declare(strict_types=1);

namespace Pereval\Bundle;

use Pereval\Symfony\EventDispatcherSink;
use Pereval\Symfony\WebhookEvent;
use Pereval\Symfony\WebhookSinkInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface as SymfonyDispatcher;

/** Prevent a fresh Symfony install from acknowledging events without a listener. */
final class ListenerAwareSink implements WebhookSinkInterface
{
    private EventDispatcherInterface $dispatcher;
    private EventDispatcherSink $sink;

    public function __construct(EventDispatcherInterface $dispatcher)
    {
        $this->dispatcher = $dispatcher;
        $this->sink = new EventDispatcherSink($dispatcher);
    }

    public function deliver(WebhookEvent $event): void
    {
        if ($this->dispatcher instanceof SymfonyDispatcher && !$this->dispatcher->hasListeners(WebhookEvent::class)) {
            throw new \LogicException('Register a Pereval WebhookEvent listener before accepting deliveries.');
        }
        $this->sink->deliver($event);
    }
}
