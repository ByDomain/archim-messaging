<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Modelling\Attribute\EventHandler;

/** Fails inside the command transaction on demand, after the public event went to the outbox. */
final class FailingSynchronousReaction
{
    #[EventHandler(listenTo: PublicParcelRegistered::class, endpointId: 'fixture.failing_reaction')]
    public function react(PublicParcelRegistered $event, array $metadata): void
    {
        if (str_starts_with($event->label, 'FAIL')) {
            throw new \RuntimeException('Failure after recording the event.');
        }
    }
}
