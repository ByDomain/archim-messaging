<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use ArchIM\Messaging\Fixture\Parcel;
use ArchIM\Messaging\Fixture\ParcelPublicEventTranslator;
use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use ArchIM\Messaging\Fixture\RecordingDistributedBus;
use ArchIM\Messaging\Fixture\RegisterParcel;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Modelling\DistributedBus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PublicEventOutboxTest extends TestCase
{
    private const string PARCEL_ID = '0b7e1f9e-5f43-4b8a-9d55-3f0f4b6a1c2d';

    #[Test]
    public function a_public_event_waits_in_the_outbox_until_the_outbox_is_run(): void
    {
        [$ecotone, $bus] = $this->bootstrap();

        $ecotone->sendCommand(new RegisterParcel(self::PARCEL_ID, 'P-100', new \DateTimeImmutable('2026-11-24 10:00:00.123456')));

        self::assertSame([], $bus->published);

        $ecotone->run(OutboxConfig::CHANNEL);

        self::assertCount(1, $bus->published);
        $published = $bus->published[0];
        self::assertSame(PublicParcelRegistered::PUBLIC_NAME, $published['routingKey']);
        self::assertSame('application/json', $published['mediaType']);
        self::assertSame(
            ['id' => self::PARCEL_ID, 'version' => 1, 'label' => 'P-100', 'registeredAt' => '2026-11-24T10:00:00.123456+00:00'],
            json_decode($published['payload'], true, flags: \JSON_THROW_ON_ERROR),
        );
    }

    #[Test]
    public function the_public_event_carries_a_stable_id_its_owner_name_and_the_time_of_the_fact(): void
    {
        [$ecotone, $bus] = $this->bootstrap();

        $ecotone->sendCommand(new RegisterParcel(self::PARCEL_ID, 'P-100', new \DateTimeImmutable('2026-11-24 10:00:00')));
        $ecotone->run(OutboxConfig::CHANNEL);

        $metadata = $bus->published[0]['metadata'];
        $expectedId = PublicEventId::of(new PublicParcelRegistered(self::PARCEL_ID, 1, 'ignored', new \DateTimeImmutable()))->toString();
        self::assertSame($expectedId, $metadata[MessageHeaders::PUBLIC_EVENT_ID], 'the id depends only on name, fact id and version');
        self::assertSame('fixture', $metadata[MessageHeaders::PUBLIC_EVENT_OWNER]);
        self::assertSame(PublicParcelRegistered::PUBLIC_NAME, $metadata[MessageHeaders::PUBLIC_EVENT_NAME]);
        self::assertIsInt($metadata[MessageHeaders::PUBLIC_EVENT_OCCURRED_AT]);
        self::assertSame(
            [MessageHeaders::PUBLIC_EVENT_ID, MessageHeaders::PUBLIC_EVENT_OWNER, MessageHeaders::PUBLIC_EVENT_NAME, MessageHeaders::PUBLIC_EVENT_OCCURRED_AT],
            array_keys($metadata),
            'only the public headers leave the module',
        );
    }

    #[Test]
    public function a_public_event_published_without_the_time_of_the_fact_is_rejected(): void
    {
        [$ecotone] = $this->bootstrap();

        $this->expectExceptionMessage('occurredAt header is missing');

        $ecotone->publishEvent(new PublicParcelRegistered(self::PARCEL_ID, 1, 'P-100', new \DateTimeImmutable()));
    }

    /** @return array{FlowTestSupport, RecordingDistributedBus} */
    private function bootstrap(): array
    {
        $bus = new RecordingDistributedBus();

        $ecotone = EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [Parcel::class, ParcelPublicEventTranslator::class, PublicEventOutbox::class],
            containerOrAvailableServices: [
                new ParcelPublicEventTranslator(),
                new PublicEventOutbox(),
                DistributedBus::class => $bus,
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([SimpleMessageChannelBuilder::createQueueChannel(OutboxConfig::CHANNEL)]),
            addInMemoryEventSourcedRepository: true,
        );

        return [$ecotone, $bus];
    }

    #[Test]
    public function a_public_event_named_against_the_convention_is_rejected(): void
    {
        $this->expectExceptionMessage('Public event name "fixture.parcel_registered" must be public.<module>.<fact_in_past>');

        PublicEventOutbox::headersOf(new readonly class implements PublicEvent {
            public static function publicName(): string
            {
                return 'fixture.parcel_registered';
            }

            public function factId(): string
            {
                return 'p-1';
            }

            public function factVersion(): int
            {
                return 1;
            }
        }, 1795600000);
    }
}
