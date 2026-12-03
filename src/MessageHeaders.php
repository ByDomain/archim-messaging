<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

final class MessageHeaders
{
    /** UUIDv5 of the public name, fact id and fact version: stable across retries and re-publication. */
    public const string PUBLIC_EVENT_ID = 'public.eventId';
    /** The module that owns the event (second segment of the public name). */
    public const string PUBLIC_EVENT_OWNER = 'public.owner';
    public const string PUBLIC_EVENT_NAME = 'public.name';
    /** Unix seconds of the source event, i.e. the time of the fact, not of the publication. */
    public const string PUBLIC_EVENT_OCCURRED_AT = 'public.occurredAt';

    /** The headers a public event leaves its owner with; nothing else of the owner's message goes out. */
    public const array PUBLIC_EVENT = [self::PUBLIC_EVENT_ID, self::PUBLIC_EVENT_OWNER, self::PUBLIC_EVENT_NAME, self::PUBLIC_EVENT_OCCURRED_AT];

    /**
     * @param array<string, mixed> $headers
     *
     * @return array<string, mixed>
     */
    public static function ofPublicEvent(array $headers): array
    {
        return array_intersect_key($headers, array_flip(self::PUBLIC_EVENT));
    }
}
