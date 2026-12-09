<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Fixture\CatalogConsumer;
use ArchIM\Messaging\Fixture\Parcel;
use ArchIM\Messaging\Fixture\ParcelFollower;
use ArchIM\Messaging\Fixture\ParcelPublicEventTranslator;
use ArchIM\Messaging\Fixture\ParcelRegisteredConverter;
use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use ArchIM\Messaging\Fixture\RegisterParcel;
use ArchIM\Messaging\Fixture\ShortReceiveTimeout;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\PublicEventId;
use Doctrine\DBAL\Connection;
use Ecotone\Amqp\Distribution\AmqpDistributedBusConfiguration;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * ADR 0010 on real PostgreSQL and RabbitMQ, without the Ecotone Enterprise licence: a consumer deployed after the
 * owner published receives the owner's history, with the ids of the original publication, through the handlers of
 * live events; a subscriber that already follows the owner receives nothing; a repeated re-publication is deduplicated.
 *
 * The new consumer gets a service name of its own per run, and its queue is deleted afterwards, so that no earlier run
 * has bound it to live events.
 *
 * Requires `docker compose up -d postgres rabbitmq` (or DATABASE_DSN / AMQP_DSN pointing elsewhere).
 */
#[Group('integration')]
final class RepublicationIntegrationTest extends TestCase
{
    private const string FOLLOWER = 'republication_follower';

    private static string $databaseDsn;
    private static string $amqpDsn;

    private string $newConsumer;

    public static function setUpBeforeClass(): void
    {
        self::$databaseDsn = getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test';
        self::$amqpDsn = getenv('AMQP_DSN') ?: 'amqp://archim:archim@localhost:55672/%2f';
    }

    protected function setUp(): void
    {
        try {
            $this->connection()->executeQuery('SELECT 1');
            new AmqpConnectionFactory(['dsn' => self::$amqpDsn])->createContext()->close();
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                self::fail('PostgreSQL or RabbitMQ is not available in CI: ' . $exception->getMessage());
            }
            self::markTestSkipped('PostgreSQL or RabbitMQ is not available: ' . $exception->getMessage());
        }

        $this->newConsumer = 'republication_catalog_' . bin2hex(random_bytes(4));
        try {
            $this->connection()->executeStatement('DELETE FROM enqueue WHERE queue IN (?, ?)', [OutboxConfig::CHANNEL, OutboxConfig::REPUBLICATION]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            // created lazily by the first test that writes to the outbox
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->newConsumer)) {
            return;
        }
        $context = new AmqpConnectionFactory(['dsn' => self::$amqpDsn])->createContext();
        $context->deleteQueue($context->createQueue('distributed_' . $this->newConsumer));
        $context->close();
    }

    #[Test]
    public function a_consumer_deployed_later_receives_the_history_and_no_other_subscriber_does(): void
    {
        $follower = $this->follower();
        $this->drain($follower, self::FOLLOWER);
        $publisher = $this->publisher();
        $parcels = [Uuid::uuid4()->toString() => 'Pen P-100', Uuid::uuid4()->toString() => 'Pen P-200'];
        foreach ($parcels as $parcelId => $label) {
            $publisher->sendCommand(new RegisterParcel($parcelId, $label, new \DateTimeImmutable('2026-11-24 10:00:00')));
        }
        $publisher->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());
        $this->drain($follower, self::FOLLOWER);
        $followerReceived = \count($follower->getServiceFromContainer(ParcelFollower::class)->received());

        $newConsumer = $this->consumer($this->newConsumer);
        $this->drain($newConsumer, $this->newConsumer);
        self::assertSame([], $this->receivedParcels($newConsumer, $parcels), 'published before it was deployed');

        $this->republishTo($publisher);
        $this->drain($newConsumer, $this->newConsumer);
        $this->drain($follower, self::FOLLOWER);

        $received = $this->receivedParcels($newConsumer, $parcels);
        ksort($received);
        $expected = [];
        foreach ($parcels as $parcelId => $label) {
            $expected[$parcelId] = [
                'payload' => ['id' => $parcelId, 'version' => 1, 'label' => $label, 'registeredAt' => '2026-11-24T10:00:00.000000+00:00'],
                'eventId' => PublicEventId::of(new PublicParcelRegistered($parcelId, 1, $label, new \DateTimeImmutable()))->toString(),
            ];
        }
        ksort($expected);
        self::assertSame($expected, $received, 'the history, with the ids of the original publication');
        self::assertCount($followerReceived, $follower->getServiceFromContainer(ParcelFollower::class)->received(), 'sent to the new consumer only');

        $this->republishTo($publisher);
        $this->drain($newConsumer, $this->newConsumer);
        self::assertCount(2, $this->receivedParcels($newConsumer, $parcels, all: true), 'a repeated re-publication is deduplicated');
    }

    #[Test]
    public function nothing_is_stored_for_a_consumer_no_deployment_answers_to(): void
    {
        $publisher = $this->publisher();
        $publisher->sendCommand(new RegisterParcel(Uuid::uuid4()->toString(), 'Pen P-300', new \DateTimeImmutable()));

        try {
            $publisher->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents('republication_nobody_' . bin2hex(random_bytes(4)), [PublicParcelRegistered::PUBLIC_NAME]));
            self::fail('A re-publication to a consumer that is not deployed must fail at once');
        } catch (ConsumerNotDeployed $exception) {
            self::assertStringContainsString('start the consumer first, or check its service name', $exception->getMessage());
        }

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [OutboxConfig::REPUBLICATION]), 'nothing to retry for ever');
    }

    #[Test]
    public function only_the_public_events_the_owner_re_publishes_can_be_requested(): void
    {
        $this->expectExceptionMessage('Not re-published by this deployment: public.fixture.parcel_shipped');

        $this->publisher()->getGateway(RepublicationGateway::class)->republish(
            new RepublishPublicEvents($this->newConsumer, [PublicParcelRegistered::PUBLIC_NAME, 'public.fixture.parcel_shipped']),
        );
    }

    private function republishTo(FlowTestSupport $publisher): void
    {
        $publisher->getGateway(RepublicationGateway::class)->republish(new RepublishPublicEvents($this->newConsumer, [PublicParcelRegistered::PUBLIC_NAME]));
        $publisher->run(OutboxConfig::REPUBLICATION, ExecutionPollingMetadata::createWithFinishWhenNoMessages());
    }

    /**
     * What the consumer received of the given parcels, by parcel id.
     *
     * @param array<string, string> $parcels
     *
     * @return array<string, array{payload: array<string, mixed>, eventId: string}>|list<array<string, mixed>>
     */
    private function receivedParcels(FlowTestSupport $consumer, array $parcels, bool $all = false): array
    {
        $catalog = $consumer->getServiceFromContainer(CatalogConsumer::class);
        $received = [];
        $every = [];
        foreach ($catalog->received() as $index => $payload) {
            if (!isset($parcels[$payload['id']])) {
                continue;
            }
            $every[] = $payload;
            $received[$payload['id']] = ['payload' => $payload, 'eventId' => $catalog->metadata()[$index][MessageHeaders::PUBLIC_EVENT_ID]];
        }

        return $all ? $every : $received;
    }

    private function publisher(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                Parcel::class,
                ParcelPublicEventTranslator::class,
                PublicEventOutbox::class,
                PublicEventRepublication::class,
                RepublicationGateway::class,
                ParcelRegisteredConverter::class,
                JsonArrayConverter::class,
            ],
            containerOrAvailableServices: [
                new ParcelRegisteredConverter(),
                new JsonArrayConverter(),
                new ParcelPublicEventTranslator(),
                new PublicEventOutbox(),
                new PublicEventRepublication(),
                RepublishableHistories::class => new RepublishableHistories(new RepublishableHistory([Parcel::class], new ParcelPublicEventTranslator(), [PublicParcelRegistered::PUBLIC_NAME])),
                DbalConnectionFactory::class => DbalConnection::fromDsn(self::$databaseDsn),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName('republication_owner')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([
                    ModulePackageList::DBAL_PACKAGE,
                    ModulePackageList::EVENT_SOURCING_PACKAGE,
                    ModulePackageList::AMQP_PACKAGE,
                    ModulePackageList::ASYNCHRONOUS_PACKAGE,
                ]))
                ->withExtensionObjects(ShortReceiveTimeout::of([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                    AmqpDistributedBusConfiguration::createPublisher(),
                ])),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    private function follower(): FlowTestSupport
    {
        return $this->consumer(self::FOLLOWER, new ParcelFollower());
    }

    private function consumer(string $serviceName, ?object $handler = null): FlowTestSupport
    {
        $handler ??= new CatalogConsumer();

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [$handler::class, RepublishedPublicEventReceiver::class, JsonArrayConverter::class],
            containerOrAvailableServices: [
                new JsonArrayConverter(),
                $handler,
                new RepublishedPublicEventReceiver(),
                DbalConnectionFactory::class => DbalConnection::fromDsn(self::$databaseDsn),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName($serviceName)
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([
                    ModulePackageList::DBAL_PACKAGE,
                    ModulePackageList::AMQP_PACKAGE,
                    ModulePackageList::ASYNCHRONOUS_PACKAGE,
                ]))
                ->withExtensionObjects(ShortReceiveTimeout::of([
                    DbalConfiguration::createWithDefaults(),
                    AmqpDistributedBusConfiguration::createConsumer(),
                ])),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    private function drain(FlowTestSupport $consumer, string $serviceName): void
    {
        $consumer->run($serviceName, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withExecutionTimeLimitInMilliseconds(2000));
    }

    private function connection(): Connection
    {
        return DbalConnection::fromDsn(self::$databaseDsn)->createContext()->getDbalConnection();
    }
}
