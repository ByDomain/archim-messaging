<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

/** Minimal event-sourced aggregate standing in for a module's aggregate. */
#[EventSourcingAggregate]
final class Parcel
{
    use WithAggregateVersioning;

    #[Identifier]
    private string $parcelId;

    #[CommandHandler]
    public static function register(RegisterParcel $command): array
    {
        return [new ParcelRegistered($command->parcelId, $command->label, $command->registeredAt, $command->failAfterRecording)];
    }

    #[EventSourcingHandler]
    public function applyRegistered(ParcelRegistered $event): void
    {
        $this->parcelId = $event->parcelId;
    }
}
