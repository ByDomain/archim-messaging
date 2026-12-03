<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\PublicEvent;
use Assert\Assertion;
use Ecotone\Messaging\Attribute\Parameter\Headers;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\EventBus;

/**
 * The consumer's side of ADR 0010, in every deployment that follows another module's public events: an event the
 * owner re-published to this deployment (`PublicEventRepublication::send`) is published on the local event bus under
 * its public name, with its original headers, so it reaches the very handlers of live events, their deduplication by
 * `public.eventId` and their asynchronous channels. The public headers are passed on as the contract of a public event;
 * Ecotone propagates the incoming headers anyway (`MessageHeadersPropagatorInterceptor`), so they do not narrow what a
 * handler receives.
 */
final class RepublishedPublicEventReceiver
{
    public const string RECEIVE = 'archim.public_event.republished';
    public const string PROBE = 'archim.public_event.republication_probe';

    /** @param array<string, mixed> $headers */
    #[Distributed]
    #[CommandHandler(self::RECEIVE, endpointId: 'archim.public_event.republished_receiver')]
    public function receive(
        #[Payload]
        string $payload,
        #[Headers]
        array $headers,
        #[Reference]
        EventBus $eventBus,
    ): void {
        $publicName = $headers[MessageHeaders::PUBLIC_EVENT_NAME] ?? null;
        Assertion::string($publicName, 'A re-published event carries its public name');
        Assertion::startsWith($publicName, PublicEvent::ROUTING_PREFIX, 'Only public events are re-published');

        $eventBus->publishWithRouting($publicName, $payload, MediaType::APPLICATION_JSON, MessageHeaders::ofPublicEvent($headers));
    }

    /** Sent by the owner before a re-publication, only to learn that this deployment is there (`PublicEventRepublication`). */
    #[Distributed]
    #[CommandHandler(self::PROBE, endpointId: 'archim.public_event.republication_probe_receiver')]
    public function probe(): void {}
}
