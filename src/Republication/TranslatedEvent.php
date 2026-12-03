<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\PublicEvent;

/** A public event translated from a stored event, with the moment of its source fact (Unix seconds). */
final readonly class TranslatedEvent
{
    public function __construct(
        public PublicEvent $event,
        public int $occurredAt,
    ) {}
}
