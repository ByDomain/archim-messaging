<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * Entry point of a re-publication on the owner's side (ADR 0010): a post-deploy step of a new consumer. The runtime's
 * console command calls it; in the library phases the integration tests do. The kernel provides the histories of
 * its owners as the `RepublishableHistories` service.
 */
#[DbalTransaction]
interface RepublicationGateway
{
    #[BusinessMethod(PublicEventRepublication::REPUBLISH)]
    public function republish(#[Payload] RepublishPublicEvents $request): void;
}
