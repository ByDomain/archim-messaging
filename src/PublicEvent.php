<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

/**
 * A fact a module publishes for other modules (docs/knowledge-base/engineering/public-events.md).
 *
 * Lives in the owner's `PublishedLanguage/PublicEvent/`, is never stored in the event store and carries no
 * `#[NamedEvent]`; its public name is its only name. Public properties hold only scalars, arrays of them,
 * `\DateTimeImmutable` and backed enums, so the payload is plain JSON (`PublicEventPayload`).
 */
interface PublicEvent
{
    public const string ROUTING_PREFIX = 'public.';

    /** `public.<module>.<fact_in_past>` */
    public static function publicName(): string;

    /** Identifier of the owner's aggregate that recorded the source event. */
    public function factId(): string;

    /** Version of that aggregate after the source event: monotonic per aggregate, not comparable across aggregates. */
    public function factVersion(): int;
}
