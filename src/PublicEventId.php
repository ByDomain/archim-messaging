<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final class PublicEventId
{
    private const string NAMESPACE = 'a3b1f1c4-5d0e-4c63-9a55-0f4c3b8e2d17';

    public static function of(PublicEvent $event): UuidInterface
    {
        return Uuid::uuid5(
            self::NAMESPACE,
            implode('|', [$event::publicName(), $event->factId(), (string) $event->factVersion()]),
        );
    }
}
