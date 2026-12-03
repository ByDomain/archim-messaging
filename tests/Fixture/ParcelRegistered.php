<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Modelling\Attribute\NamedEvent;

/** Private event-sourcing event of the publishing module. */
#[NamedEvent(self::NAME)]
final readonly class ParcelRegistered
{
    public const string NAME = 'fixture.parcel_registered';

    public function __construct(
        public string $parcelId,
        public string $label,
        public \DateTimeImmutable $registeredAt,
        public bool $failAfterRecording = false,
    ) {}
}
