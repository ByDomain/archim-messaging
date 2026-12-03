<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Messaging\Attribute\Converter;

/** Event-store converter, in the hand-written style of the module converters. */
final class ParcelRegisteredConverter
{
    #[Converter]
    public function toArray(ParcelRegistered $event): array
    {
        return [
            'parcelId' => $event->parcelId,
            'label' => $event->label,
            'registeredAt' => $event->registeredAt->format(\DATE_ATOM),
            'failAfterRecording' => $event->failAfterRecording,
        ];
    }

    #[Converter]
    public function fromArray(array $data): ParcelRegistered
    {
        return new ParcelRegistered($data['parcelId'], $data['label'], new \DateTimeImmutable($data['registeredAt']), $data['failAfterRecording']);
    }
}
