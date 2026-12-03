<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\Fixture\ParcelPublicEventTranslator;
use ArchIM\Messaging\Fixture\ParcelRegistered;
use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\PublicEventId;
use Ecotone\Messaging\MessageHeaders as EcotoneMessageHeaders;
use Ecotone\Modelling\Event;
use Ecotone\Modelling\EventBus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class HistoryTranslationTest extends TestCase
{
    #[Test]
    public function a_stored_event_becomes_the_public_event_of_its_original_publication(): void
    {
        $registeredAt = new \DateTimeImmutable('2026-11-24 10:00:00');
        $stored = Event::createWithType(ParcelRegistered::class, new ParcelRegistered('p-1', 'Pen P-100', $registeredAt), [
            EcotoneMessageHeaders::EVENT_AGGREGATE_ID => 'p-1',
            EcotoneMessageHeaders::EVENT_AGGREGATE_VERSION => 3,
            EcotoneMessageHeaders::TIMESTAMP => 1795600000,
        ]);

        $translated = new HistoryTranslation(new ParcelPublicEventTranslator())->translate($stored);

        self::assertEquals([new TranslatedEvent(new PublicParcelRegistered('p-1', 3, 'Pen P-100', $registeredAt), 1795600000)], $translated);
        self::assertSame(
            PublicEventId::of(new PublicParcelRegistered('p-1', 3, 'Pen P-100', $registeredAt))->toString(),
            PublicEventOutbox::headersOf($translated[0]->event, $translated[0]->occurredAt)['public.eventId'],
            'the id of the original publication',
        );
    }

    #[Test]
    public function an_event_the_owner_does_not_publish_is_skipped(): void
    {
        $stored = Event::createWithType(\stdClass::class, new \stdClass(), []);

        self::assertSame([], new HistoryTranslation(new ParcelPublicEventTranslator())->translate($stored));
    }

    #[Test]
    public function a_translator_handler_takes_the_private_event_first(): void
    {
        $this->expectExceptionMessage('takes the private event first');

        new HistoryTranslation(new class {
            #[\Ecotone\Modelling\Attribute\EventHandler(listenTo: 'fixture.anything')]
            public function untyped($event, array $metadata, EventBus $eventBus): void {}
        });
    }

    #[Test]
    public function a_translator_handler_is_typed_with_a_concrete_class(): void
    {
        $this->expectExceptionMessage('takes the private event first, typed with its concrete class');

        new HistoryTranslation(new class {
            #[\Ecotone\Modelling\Attribute\EventHandler(listenTo: 'fixture.anything')]
            public function byInterface(\Countable $event, array $metadata, EventBus $eventBus): void {}
        });
    }

    #[Test]
    public function a_translator_has_one_handler_per_private_event(): void
    {
        $this->expectExceptionMessage('already has a handler');

        new HistoryTranslation(new class {
            #[\Ecotone\Modelling\Attribute\EventHandler(listenTo: ParcelRegistered::NAME)]
            public function first(ParcelRegistered $event, array $metadata, EventBus $eventBus): void {}

            #[\Ecotone\Modelling\Attribute\EventHandler(listenTo: ParcelRegistered::NAME)]
            public function second(ParcelRegistered $event, array $metadata, EventBus $eventBus): void {}
        });
    }

    #[Test]
    public function a_translator_handler_takes_the_event_its_metadata_and_the_bus(): void
    {
        $this->expectExceptionMessage('takes the private event, its metadata and the EventBus');

        new HistoryTranslation(new class {
            #[\Ecotone\Modelling\Attribute\EventHandler(listenTo: ParcelRegistered::NAME)]
            public function twoParameters(ParcelRegistered $event, array $metadata): void {}
        });
    }

    #[Test]
    public function a_history_names_only_public_events(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RepublishableHistory(['parcels'], new ParcelPublicEventTranslator(), ['fixture.parcel_registered']);
    }
}
