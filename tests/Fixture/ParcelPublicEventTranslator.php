<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\SourceEvent;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/** Same shape as a module's translator in `Infrastructure/PublicEvent/`. */
final class ParcelPublicEventTranslator
{
    #[EventHandler(listenTo: ParcelRegistered::NAME, endpointId: 'fixture.public_event.parcel_registered')]
    public function registered(ParcelRegistered $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicParcelRegistered($source->aggregateId, $source->version, $event->label, $event->registeredAt),
            metadata: $source->publicMetadata(),
        );
    }
}
