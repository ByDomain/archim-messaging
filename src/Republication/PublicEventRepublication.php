<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\PublicEventPayload;
use Assert\Assertion;
use Ecotone\EventSourcing\EventStore;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Headers;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\DistributedBus;

/**
 * The owner's side of ADR 0010: its history re-published to one consumer.
 *
 * 1. `republish` (through `RepublicationGateway`, in one transaction) first probes the consumer: a message sent
 *    synchronously to its deployment that RabbitMQ returns as unroutable when no deployment of that name has declared
 *    its queue (not started yet, or a wrong name). Then nothing is stored: the outbox would otherwise retry every
 *    event of the history for ever. It then reads, for each owner in the kernel whose public events are requested
 *    (`RepublishableHistories`, usually one), the owner's streams in their order, page by page, translates every
 *    stored event with the owner's live translator (`HistoryTranslation`) and stores each
 *    requested public event in the outbox channel `OutboxConfig::REPUBLICATION`, one message per event, with the
 *    headers of the original publication (`public.eventId` included) and the consumer's service name.
 * 2. `send` consumes that channel (`ecotone:run archim.republication`) and sends each event as a command over the
 *    Distributed Bus to the consumer's deployment only (`DistributedBus::sendCommand`), where
 *    `RepublishedPublicEventReceiver` hands it to the handlers of live events. Other subscribers receive nothing.
 *
 * Erased personal data is read as erased by the owner's converters, so it is re-published erased. The consumer
 * deduplicates by `public.eventId` and compares versions, as it does for live events.
 */
final class PublicEventRepublication
{
    public const string REPUBLISH = 'archim.public_events.republish';
    public const string SEND = 'archim.public_event.send_to_consumer';
    /** The service name of the consumer's deployment, on a message of the republication channel. */
    public const string CONSUMER = 'archim.republication.consumer';

    private const string POSITION = '_position';

    /** @param positive-int $page stored events read at a time */
    public function __construct(private readonly int $page = 500)
    {
        Assertion::greaterThan($page, 0);
    }

    /**
     * Pages are read by `_position` in a transaction at READ COMMITTED, so an event recorded meanwhile may be read too;
     * it is published live as well, and the consumer deduplicates it.
     */
    #[CommandHandler(self::REPUBLISH, endpointId: 'archim.public_events.republisher')]
    public function republish(
        #[Payload]
        RepublishPublicEvents $request,
        #[Reference]
        RepublishableHistories $histories,
        #[Reference]
        EventStore $eventStore,
        #[Reference]
        CommandBus $commandBus,
        #[Reference]
        DistributedBus $distributedBus,
    ): void {
        $unknown = array_values(array_diff($request->publicNames, $histories->publicNames()));
        Assertion::true($unknown === [], \sprintf('Not re-published by this deployment: %s', implode(', ', $unknown)));
        self::probe($distributedBus, $request->consumer);
        $requested = array_flip($request->publicNames);

        foreach ($histories->histories as $history) {
            if (array_intersect($history->publicNames, $request->publicNames) !== []) {
                $this->republishHistory($history, $requested, $request->consumer, $eventStore, $commandBus);
            }
        }
    }

    /** @param array<string, int> $requested */
    private function republishHistory(RepublishableHistory $history, array $requested, string $consumer, EventStore $eventStore, CommandBus $commandBus): void
    {
        $translation = new HistoryTranslation($history->translator);

        foreach ($history->streams as $stream) {
            if (!$eventStore->hasStream($stream)) {
                continue;
            }
            $from = 1;
            do {
                $events = $eventStore->load($stream, $from, $this->page);
                foreach ($events as $stored) {
                    foreach ($translation->translate($stored) as $translated) {
                        if (!isset($requested[$translated->event::publicName()])) {
                            continue;
                        }
                        $commandBus->sendWithRouting(
                            self::SEND,
                            PublicEventPayload::toJson($translated->event),
                            MediaType::APPLICATION_JSON,
                            [...PublicEventOutbox::headersOf($translated->event, $translated->occurredAt), self::CONSUMER => $consumer],
                        );
                    }
                    $position = $stored->getMetadata()[self::POSITION] ?? null;
                    $from = $position === null ? $from + 1 : (int) $position + 1;
                }
            } while (\count($events) === $this->page);
        }
    }

    private static function probe(DistributedBus $distributedBus, string $consumer): void
    {
        try {
            $distributedBus->sendCommand($consumer, RepublishedPublicEventReceiver::PROBE, '{}', MediaType::APPLICATION_JSON);
        } catch (\RuntimeException $exception) {
            if (!PublicEventOutbox::isUnroutable($exception)) {
                throw $exception;
            }

            throw new ConsumerNotDeployed(\sprintf(
                'No deployment "%s" listens on the Distributed Bus: start the consumer first, or check its service name. Nothing was re-published.',
                $consumer,
            ), previous: $exception);
        }
    }

    /** @param array<string, mixed> $headers */
    #[Asynchronous(OutboxConfig::REPUBLICATION)]
    #[CommandHandler(self::SEND, endpointId: 'archim.public_event.sender')]
    public function send(
        #[Payload]
        string $payload,
        #[Headers]
        array $headers,
        #[Reference]
        DistributedBus $distributedBus,
    ): void {
        $distributedBus->sendCommand(
            $headers[self::CONSUMER],
            RepublishedPublicEventReceiver::RECEIVE,
            $payload,
            MediaType::APPLICATION_JSON,
            MessageHeaders::ofPublicEvent($headers),
        );
    }
}
