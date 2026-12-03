<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\MessageHeaders;
use Ecotone\Messaging\Attribute\Deduplicated;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * A deployment that already follows the publisher. Its deduplication has a tracking name of its own: in a deployment
 * every module has its own database, while the integration tests share one.
 */
final class ParcelFollower
{
    /** @var list<array<string, mixed>> */
    private array $received = [];

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'follower.parcel_registered')]
    #[EventHandler(listenTo: PublicParcelRegistered::PUBLIC_NAME, endpointId: 'follower.parcel_registered')]
    public function whenParcelRegistered(array $payload): void
    {
        $this->received[] = $payload;
    }

    /** @return list<array<string, mixed>> */
    public function received(): array
    {
        return $this->received;
    }
}
