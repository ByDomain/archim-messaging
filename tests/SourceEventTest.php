<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use Ecotone\Messaging\MessageHeaders as EcotoneMessageHeaders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SourceEventTest extends TestCase
{
    private const array METADATA = [
        EcotoneMessageHeaders::EVENT_AGGREGATE_ID => 'p-1',
        EcotoneMessageHeaders::EVENT_AGGREGATE_VERSION => 3,
        EcotoneMessageHeaders::TIMESTAMP => 1795600000,
    ];

    #[Test]
    public function the_fact_is_read_from_the_metadata_of_an_event_recorded_by_an_aggregate(): void
    {
        $source = SourceEvent::fromMetadata(self::METADATA);

        self::assertSame(['p-1', 3, 1795600000], [$source->aggregateId, $source->version, $source->occurredAt]);
        self::assertSame([MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => 1795600000], $source->publicMetadata());
    }

    /** @param array<string, mixed> $metadata */
    #[Test]
    #[DataProvider('incompleteMetadata')]
    public function an_event_without_its_aggregate_version_or_time_is_rejected(array $metadata, string $message): void
    {
        $this->expectExceptionMessage($message);

        SourceEvent::fromMetadata($metadata);
    }

    public static function incompleteMetadata(): iterable
    {
        $without = static fn(string $header): array => array_diff_key(self::METADATA, [$header => true]);

        yield 'no aggregate id' => [$without(EcotoneMessageHeaders::EVENT_AGGREGATE_ID), 'aggregate id is missing'];
        yield 'many aggregate ids' => [[EcotoneMessageHeaders::EVENT_AGGREGATE_ID => ['a' => 'p-1', 'b' => 'p-2']] + self::METADATA, 'must be a single identifier'];
        yield 'no version' => [$without(EcotoneMessageHeaders::EVENT_AGGREGATE_VERSION), 'aggregate version is missing'];
        yield 'no time' => [$without(EcotoneMessageHeaders::TIMESTAMP), 'time is missing'];
    }
}
