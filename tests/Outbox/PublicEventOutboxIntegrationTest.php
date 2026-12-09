<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Outbox;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Fixture\CatalogConsumer;
use ArchIM\Messaging\Fixture\FailingSynchronousReaction;
use ArchIM\Messaging\Fixture\Parcel;
use ArchIM\Messaging\Fixture\ParcelPublicEventTranslator;
use ArchIM\Messaging\Fixture\ParcelRegisteredConverter;
use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use ArchIM\Messaging\Fixture\RegisterParcel;
use ArchIM\Messaging\Fixture\ShortReceiveTimeout;
use ArchIM\Messaging\MessageHeaders;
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
use Ecotone\Modelling\DistributedBus;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * The outbox on real PostgreSQL and RabbitMQ, without the Ecotone Enterprise licence
 * (docs/knowledge-base/engineering/outbox.md, "Verified"):
 * - the event store append and the outbox row commit or roll back together,
 * - the outbox forwards the public event over AMQP with the plain Distributed Bus,
 * - another deployment consumes it by its public name as JSON and deduplicates a repeated delivery.
 *
 * Requires `docker compose up -d postgres rabbitmq` (or DATABASE_DSN / AMQP_DSN pointing elsewhere).
 */
#[Group('integration')]
final class PublicEventOutboxIntegrationTest extends TestCase
{
    private static string $databaseDsn;
    private static string $amqpDsn;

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

        // the test database is shared by the integration tests; other tests leave public events in this outbox
        try {
            $this->connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            // created lazily by the first test that writes to the outbox
        }
    }

    #[Test]
    public function event_and_outbox_message_are_committed_together_and_delivered_to_another_deployment(): void
    {
        [$consumer, $catalogConsumer] = $this->catalogWithEmptyQueue();
        $publisher = $this->publisher();
        $parcelId = Uuid::uuid4()->toString();

        $publisher->sendCommand(new RegisterParcel($parcelId, 'Pen P-100', new \DateTimeImmutable('2026-11-24 10:00:00')));

        self::assertSame(1, $this->outboxRows(), 'the public event waits in the outbox after commit');
        self::assertSame(1, $this->eventsInStream($parcelId));

        $publisher->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());
        self::assertSame(0, $this->outboxRows(), 'the forwarder removed the row after publishing to RabbitMQ');

        $this->drain($consumer);
        self::assertSame(
            [['id' => $parcelId, 'version' => 1, 'label' => 'Pen P-100', 'registeredAt' => '2026-11-24T10:00:00.000000+00:00']],
            $catalogConsumer->received(),
        );
        $metadata = $catalogConsumer->metadata()[0];
        self::assertSame(
            PublicEventId::of(new PublicParcelRegistered($parcelId, 1, 'Pen P-100', new \DateTimeImmutable()))->toString(),
            $metadata[MessageHeaders::PUBLIC_EVENT_ID],
        );
        self::assertSame('fixture', $metadata[MessageHeaders::PUBLIC_EVENT_OWNER]);
        self::assertSame(PublicParcelRegistered::PUBLIC_NAME, $metadata[MessageHeaders::PUBLIC_EVENT_NAME]);
    }

    #[Test]
    public function a_rolled_back_command_leaves_neither_the_event_nor_the_outbox_message(): void
    {
        $publisher = $this->publisher();
        $publisher->sendCommand(new RegisterParcel(Uuid::uuid4()->toString(), 'warm-up: creates tables lazily', new \DateTimeImmutable()));
        $publisher->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());
        $parcelId = Uuid::uuid4()->toString();

        try {
            $publisher->sendCommand(new RegisterParcel($parcelId, 'FAIL after the outbox write', new \DateTimeImmutable()));
            self::fail('The command was expected to fail.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Failure after recording the event.', $exception->getMessage());
        }

        self::assertSame(0, $this->outboxRows());
        self::assertSame(0, $this->eventsInStream($parcelId));
    }

    #[Test]
    public function an_event_no_deployment_subscribes_to_leaves_the_outbox(): void
    {
        $publisher = $this->publisher();
        $publisher->sendCommand(new RegisterParcel(Uuid::uuid4()->toString(), 'warm-up: creates tables lazily', new \DateTimeImmutable()));
        $publisher->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());

        $publisher->sendCommandWithRoutingKey(
            PublicEventOutbox::FORWARD,
            '{"id":"x","version":1}',
            'application/json',
            metadata: [
                MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString(),
                MessageHeaders::PUBLIC_EVENT_OWNER => 'fixture',
                MessageHeaders::PUBLIC_EVENT_NAME => 'public.fixture.nobody_listens_' . bin2hex(random_bytes(4)),
                MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
            ],
        );
        self::assertSame(1, $this->outboxRows());

        $publisher->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        self::assertSame(0, $this->outboxRows(), 'RabbitMQ returned it as unroutable; publish-subscribe without subscribers is not a failure');
    }

    #[Test]
    public function a_repeated_delivery_of_the_same_public_event_is_handled_once(): void
    {
        [$consumer, $catalogConsumer] = $this->catalogWithEmptyQueue();
        $publisher = $this->publisher();
        $payload = json_encode(['id' => 'p-1', 'version' => 3, 'label' => 'Pen P-100'], \JSON_THROW_ON_ERROR);
        $headers = [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()];

        $bus = $publisher->getGateway(DistributedBus::class);
        $bus->publishEvent(PublicParcelRegistered::PUBLIC_NAME, $payload, 'application/json', $headers);
        $bus->publishEvent(PublicParcelRegistered::PUBLIC_NAME, $payload, 'application/json', $headers);
        $this->drain($consumer);

        self::assertCount(1, $catalogConsumer->received());
    }

    private function publisher(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                Parcel::class,
                ParcelPublicEventTranslator::class,
                PublicEventOutbox::class,
                FailingSynchronousReaction::class,
                ParcelRegisteredConverter::class,
                JsonArrayConverter::class,
            ],
            containerOrAvailableServices: [
                new ParcelRegisteredConverter(),
                new JsonArrayConverter(),
                new ParcelPublicEventTranslator(),
                new PublicEventOutbox(),
                new FailingSynchronousReaction(),
                DbalConnectionFactory::class => DbalConnection::fromDsn(self::$databaseDsn),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName('outbox_publisher')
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

    private function catalog(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [CatalogConsumer::class, JsonArrayConverter::class],
            containerOrAvailableServices: [
                new JsonArrayConverter(),
                new CatalogConsumer(),
                DbalConnectionFactory::class => DbalConnection::fromDsn(self::$databaseDsn),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName('outbox_catalog')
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

    private function drain(FlowTestSupport $consumer): void
    {
        $consumer->run(
            'outbox_catalog',
            ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withExecutionTimeLimitInMilliseconds(2000),
        );
    }

    /**
     * Consumes messages left in the queue by earlier runs, so a test sees only what it published itself.
     *
     * @return array{FlowTestSupport, CatalogConsumer}
     */
    private function catalogWithEmptyQueue(): array
    {
        $consumer = $this->catalog();
        $this->drain($consumer);
        $catalogConsumer = $consumer->getServiceFromContainer(CatalogConsumer::class);
        $catalogConsumer->reset();

        return [$consumer, $catalogConsumer];
    }

    private function outboxRows(): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);
    }

    private function eventsInStream(string $parcelId): int
    {
        $table = $this->connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Parcel::class]);
        if ($table === false) {
            return 0;
        }

        return (int) $this->connection()->fetchOne(
            \sprintf('SELECT count(*) FROM %s WHERE metadata->>\'_aggregate_id\' = ?', $table),
            [$parcelId],
        );
    }

    private function connection(): Connection
    {
        return DbalConnection::fromDsn(self::$databaseDsn)->createContext()->getDbalConnection();
    }
}
