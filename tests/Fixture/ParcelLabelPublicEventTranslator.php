<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\SourceEvent;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/** The translator of a second owner, publishing its own public event from the same private event. */
final class ParcelLabelPublicEventTranslator
{
    #[EventHandler(listenTo: ParcelRegistered::NAME, endpointId: 'labels.public_event.parcel_labelled')]
    public function labelled(ParcelRegistered $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(new PublicParcelLabelled($source->aggregateId, $source->version, $event->label), metadata: $source->publicMetadata());
    }
}
