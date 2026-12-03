<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\MessageHeaders;
use Ecotone\Messaging\Attribute\Deduplicated;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;

/** Consumer in another deployment: knows only the public name and the JSON payload, not the publisher's classes. */
final class CatalogConsumer
{
    /** @var list<array<string, mixed>> */
    private array $received = [];

    /** @var list<array<string, mixed>> */
    private array $metadata = [];

    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'catalog.parcel_registered')]
    #[EventHandler(listenTo: PublicParcelRegistered::PUBLIC_NAME, endpointId: 'catalog.parcel_registered')]
    public function whenParcelRegistered(array $payload, array $metadata): void
    {
        $this->received[] = $payload;
        $this->metadata[] = $metadata;
    }

    public function reset(): void
    {
        $this->received = [];
        $this->metadata = [];
    }

    /** @return list<array<string, mixed>> */
    public function received(): array
    {
        return $this->received;
    }

    /** @return list<array<string, mixed>> */
    public function metadata(): array
    {
        return $this->metadata;
    }
}
