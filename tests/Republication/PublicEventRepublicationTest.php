<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\Fixture\Parcel;
use ArchIM\Messaging\Fixture\ParcelLabelPublicEventTranslator;
use ArchIM\Messaging\Fixture\ParcelPublicEventTranslator;
use ArchIM\Messaging\Fixture\ParcelRegistered;
use ArchIM\Messaging\Fixture\PublicParcelLabelled;
use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use ArchIM\Messaging\Fixture\RecordingDistributedBus;
use ArchIM\Messaging\MessageHeaders;
use Ecotone\EventSourcing\EventStore;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\MessageHeaders as EcotoneMessageHeaders;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\Event;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Two owners in one kernel (ADR 0024): a request is served from the history of the owner of each requested public
 * event, and the history of an owner whose events are not requested is not read.
 */
final class PublicEventRepublicationTest extends TestCase
{
    private const string LABELS_STREAM = 'labels';

    #[Test]
    public function only_the_owner_of_the_requested_events_re_publishes(): void
    {
        [$sent, $read] = $this->republish([PublicParcelLabelled::PUBLIC_NAME]);

        self::assertSame([[PublicParcelLabelled::PUBLIC_NAME, 'label-1', 'catalog']], $sent);
        self::assertSame([self::LABELS_STREAM], $read, 'the other owner\'s streams are not read');
    }

    #[Test]
    public function each_owner_re_publishes_its_events_in_the_order_of_the_histories(): void
    {
        [$sent] = $this->republish([PublicParcelLabelled::PUBLIC_NAME, PublicParcelRegistered::PUBLIC_NAME]);

        self::assertSame([
            [PublicParcelRegistered::PUBLIC_NAME, 'parcel-1', 'catalog'],
            [PublicParcelLabelled::PUBLIC_NAME, 'label-1', 'catalog'],
        ], $sent);
    }

    #[Test]
    public function a_history_is_read_page_by_page_by_position_or_by_count(): void
    {
        [$sent] = $this->republish([PublicParcelRegistered::PUBLIC_NAME, PublicParcelLabelled::PUBLIC_NAME], page: 1, streams: [
            Parcel::class => [self::registered('parcel-1', position: 5), self::registered('parcel-2', position: 6)],
            self::LABELS_STREAM => [self::registered('label-1'), self::registered('label-2'), self::registered('label-3')],
        ]);

        self::assertSame(['parcel-1', 'parcel-2', 'label-1', 'label-2', 'label-3'], array_column($sent, 1));
    }

    #[Test]
    public function the_consumer_is_probed_before_anything_is_sent(): void
    {
        [, , $probes] = $this->republish([PublicParcelRegistered::PUBLIC_NAME]);

        self::assertSame([['catalog', RepublishedPublicEventReceiver::PROBE]], $probes);
    }

    #[Test]
    public function a_page_holds_at_least_one_event(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PublicEventRepublication(0);
    }

    #[Test]
    public function an_event_no_owner_of_the_kernel_re_publishes_is_refused(): void
    {
        $this->expectExceptionMessage('Not re-published by this deployment: public.other.thing_happened');

        $this->republish([PublicParcelRegistered::PUBLIC_NAME, 'public.other.thing_happened']);
    }

    /**
     * The events sent (public name, aggregate id, consumer), the streams read and the probes sent (service, routing key).
     *
     * @param list<string>                    $publicNames
     * @param array<string, list<Event>>|null $streams
     *
     * @return array{list<array{string, string, string}>, list<string>, list<array{string, string}>}
     */
    private function republish(array $publicNames, int $page = 500, ?array $streams = null): array
    {
        $histories = new RepublishableHistories(
            new RepublishableHistory([Parcel::class], new ParcelPublicEventTranslator(), [PublicParcelRegistered::PUBLIC_NAME]),
            new RepublishableHistory([self::LABELS_STREAM], new ParcelLabelPublicEventTranslator(), [PublicParcelLabelled::PUBLIC_NAME]),
        );
        $eventStore = self::eventStore($streams ?? [
            Parcel::class => [self::registered('parcel-1')],
            self::LABELS_STREAM => [self::registered('label-1')],
        ]);
        $commandBus = new class implements CommandBus {
            /** @var list<array{string, string, string}> */
            public array $sent = [];

            public function send(object $command, array $metadata = []): mixed
            {
                throw new \LogicException('Not used');
            }

            public function sendWithRouting(string $routingKey, mixed $command = [], string $commandMediaType = MediaType::APPLICATION_X_PHP, array $metadata = []): mixed
            {
                $this->sent[] = [$metadata[MessageHeaders::PUBLIC_EVENT_NAME], json_decode($command, true, flags: \JSON_THROW_ON_ERROR)['id'], $metadata[PublicEventRepublication::CONSUMER]];

                return null;
            }
        };

        $distributedBus = new RecordingDistributedBus();
        new PublicEventRepublication($page)->republish(new RepublishPublicEvents('catalog', $publicNames), $histories, $eventStore, $commandBus, $distributedBus);

        return [
            $commandBus->sent,
            array_values(array_unique($eventStore->read)),
            array_map(static fn(array $sent): array => [$sent['service'], $sent['routingKey']], $distributedBus->sentCommands),
        ];
    }

    /** @param int|null $position the event's `_position` in its stream, as the DBAL event store adds it */
    private static function registered(string $aggregateId, ?int $position = null): Event
    {
        $metadata = [EcotoneMessageHeaders::EVENT_AGGREGATE_ID => $aggregateId, EcotoneMessageHeaders::EVENT_AGGREGATE_VERSION => 1, EcotoneMessageHeaders::TIMESTAMP => 1765274400];

        return Event::create(
            new ParcelRegistered($aggregateId, 'Pen', new \DateTimeImmutable('2026-12-09 10:00:00')),
            $position === null ? $metadata : [...$metadata, '_position' => $position],
        );
    }

    /** @param array<string, list<Event>> $streams */
    private static function eventStore(array $streams): EventStore
    {
        return new class ($streams) implements EventStore {
            /** @var list<string> */
            public array $read = [];

            /** @param array<string, list<Event>> $streams */
            public function __construct(private readonly array $streams) {}

            public function create(string $streamName, array $streamEvents = [], array $streamMetadata = []): void
            {
                throw new \LogicException('Not used');
            }

            public function appendTo(string $streamName, array $streamEvents): void
            {
                throw new \LogicException('Not used');
            }

            public function delete(string $streamName): void
            {
                throw new \LogicException('Not used');
            }

            public function hasStream(string $streamName): bool
            {
                return isset($this->streams[$streamName]);
            }

            public function load(string $streamName, int $fromNumber = 1, ?int $count = null, ?\Ecotone\EventSourcing\EventStore\MetadataMatcher $metadataMatcher = null, bool $deserialize = true): iterable
            {
                $this->read[] = $streamName;
                if (\count($this->read) > 20) {
                    throw new \LogicException('The history is read again and again');
                }
                $from = array_filter(
                    $this->streams[$streamName],
                    static fn(Event $event, int $index): bool => ($event->getMetadata()['_position'] ?? $index + 1) >= $fromNumber,
                    \ARRAY_FILTER_USE_BOTH,
                );

                return \array_slice(array_values($from), 0, $count);
            }
        };
    }
}
