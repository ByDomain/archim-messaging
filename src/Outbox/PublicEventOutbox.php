<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Outbox;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\PublicEvent;
use ArchIM\Messaging\PublicEventId;
use ArchIM\Messaging\PublicEventPayload;
use Assert\Assertion;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Header;
use Ecotone\Messaging\Attribute\Parameter\Headers;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\DistributedBus;

/**
 * Transactional outbox for public events (docs/knowledge-base/engineering/outbox.md).
 *
 * 1. `store` runs synchronously inside the command transaction: it turns the public event into its JSON contract
 *    and its headers and sends it to the DBAL channel `OutboxConfig::CHANNEL`, so the row in `enqueue` commits or
 *    rolls back together with the state write.
 * 2. `forward` consumes the channel (`ecotone:run archim.public_events`) and publishes the event with the
 *    Distributed Bus under its public name. A failed forward stays in the outbox and is retried. An event no
 *    deployment subscribes to (RabbitMQ returns it as unroutable) is dropped: publish-subscribe without
 *    subscribers is not a failure, and a consumer deployed later gets the owner's history re-published to it
 *    (`Republication\PublicEventRepublication`, ADR 0010).
 *
 * The event is stored as JSON, not as an object, so the owner needs no converter per public event and the stored
 * message is already the contract consumers receive.
 */
final class PublicEventOutbox
{
    public const string FORWARD = 'archim.public_event.forward';

    #[EventHandler(listenTo: PublicEvent::class, endpointId: 'archim.public_event.store')]
    public function store(
        object $event,
        #[Reference]
        CommandBus $commandBus,
        #[Header(MessageHeaders::PUBLIC_EVENT_OCCURRED_AT)]
        ?int $occurredAt = null,
    ): void {
        Assertion::isInstanceOf($event, PublicEvent::class);
        Assertion::notNull($occurredAt, 'Public event occurredAt header is missing; publish it with SourceEvent::publicMetadata()');

        $commandBus->sendWithRouting(
            self::FORWARD,
            PublicEventPayload::toJson($event),
            MediaType::APPLICATION_JSON,
            self::headersOf($event, $occurredAt),
        );
    }

    /** @param array<string, mixed> $headers */
    #[Asynchronous(OutboxConfig::CHANNEL)]
    #[CommandHandler(self::FORWARD, endpointId: 'archim.public_event.forwarder')]
    public function forward(
        #[Payload]
        string $payload,
        #[Headers]
        array $headers,
        #[Reference]
        DistributedBus $distributedBus,
    ): void {
        $publicName = $headers[MessageHeaders::PUBLIC_EVENT_NAME];

        try {
            $distributedBus->publishEvent(
                $publicName,
                $payload,
                MediaType::APPLICATION_JSON,
                MessageHeaders::ofPublicEvent($headers),
            );
        } catch (\RuntimeException $exception) {
            if (!self::isUnroutable($exception)) {
                throw $exception;
            }
        }
    }

    /**
     * The Distributed Bus publishes with publisher confirms and the mandatory flag (not configurable in
     * ecotone/amqp 1.328), so RabbitMQ returns an event no queue is bound for and Ecotone raises a
     * `RuntimeException` with reply code 312. Re-check the message on every Ecotone upgrade
     * (`PublicEventOutboxIntegrationTest`).
     */
    public static function isUnroutable(\RuntimeException $exception): bool
    {
        return str_contains($exception->getMessage(), 'returned as unroutable')
            && str_contains($exception->getMessage(), '(312 NO_ROUTE)');
    }

    /** @return array<string, int|string> */
    public static function headersOf(PublicEvent $event, int $occurredAt): array
    {
        $publicName = $event::publicName();
        Assertion::regex(
            $publicName,
            '/^public\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/',
            \sprintf('Public event name "%s" must be public.<module>.<fact_in_past>', $publicName),
        );

        return [
            MessageHeaders::PUBLIC_EVENT_ID => PublicEventId::of($event)->toString(),
            MessageHeaders::PUBLIC_EVENT_OWNER => explode('.', $publicName)[1],
            MessageHeaders::PUBLIC_EVENT_NAME => $publicName,
            MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => $occurredAt,
        ];
    }
}
