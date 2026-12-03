<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use Assert\Assertion;
use Ecotone\Messaging\MessageHeaders as EcotoneMessageHeaders;

/**
 * The private event a public event is translated from, read from the metadata of the handled message:
 * the aggregate that recorded it, its version after the event and the time it was recorded.
 */
final readonly class SourceEvent
{
    private function __construct(
        public string $aggregateId,
        public int $version,
        public int $occurredAt,
    ) {}

    /** @param array<string, mixed> $metadata */
    public static function fromMetadata(array $metadata): self
    {
        $aggregateId = $metadata[EcotoneMessageHeaders::EVENT_AGGREGATE_ID] ?? null;
        $version = $metadata[EcotoneMessageHeaders::EVENT_AGGREGATE_VERSION] ?? null;
        $occurredAt = $metadata[EcotoneMessageHeaders::TIMESTAMP] ?? null;

        Assertion::notNull($aggregateId, 'Source event aggregate id is missing; translate only events recorded by an aggregate');
        Assertion::false(\is_array($aggregateId), 'Source event aggregate id must be a single identifier');
        Assertion::notNull($version, 'Source event aggregate version is missing');
        Assertion::notNull($occurredAt, 'Source event time is missing');

        return new self((string) $aggregateId, (int) $version, (int) $occurredAt);
    }

    /**
     * Metadata to publish the public event with.
     *
     * @return array<string, int>
     */
    public function publicMetadata(): array
    {
        return [MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => $this->occurredAt];
    }
}
