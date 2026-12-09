<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Recoverability;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Fixture\FlakyReceiver;
use ArchIM\Messaging\Fixture\ShortReceiveTimeout;
use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use Doctrine\DBAL\Connection;
use Ecotone\Amqp\Distribution\AmqpDistributedBusConfiguration;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Dbal\DbalConnection;
use Ecotone\Dbal\Recoverability\DeadLetterGateway;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Messaging\Handler\Recoverability\ErrorContext;
use Ecotone\Messaging\Handler\Recoverability\RetryTemplateBuilder;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

/**
 * The error handling of every deployment (`ErrorHandlingConfig`, `OutboxConfig`) on real PostgreSQL and RabbitMQ,
 * without the Ecotone Enterprise licence: a failing handler of a module ends in the DBAL dead letter after its retries
 * and can be replayed; a public event the outbox cannot forward stays in the outbox, is never dead-lettered, and leaves
 * once the broker is reachable. Retries run after 1 ms here; the delays of a deployment are `ErrorHandlingConfig::retry()` and
 * `OutboxConfig::forwardingRetry()`.
 *
 * Requires `docker compose up -d postgres rabbitmq` (or DATABASE_DSN / AMQP_DSN pointing elsewhere).
 */
#[Group('integration')]
final class ErrorHandlingIntegrationTest extends TestCase
{
    private const int RETRIES = 2;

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

        // the test database is shared by the integration tests; earlier runs may leave messages in these queues
        try {
            $this->connection()->executeStatement('DELETE FROM enqueue WHERE queue IN (?, ?)', [FlakyReceiver::CHANNEL, OutboxConfig::CHANNEL]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            // created lazily by the first test that sends to a DBAL channel
        }
    }

    #[Test]
    public function a_failing_message_is_retried_then_dead_lettered_and_can_be_replayed(): void
    {
        $ecotone = $this->module();
        $receiver = $ecotone->getServiceFromContainer(FlakyReceiver::class);
        $payload = 'parcel ' . Uuid::uuid4()->toString();

        $ecotone->sendCommandWithRoutingKey(FlakyReceiver::RECEIVE, $payload);
        $this->runUntilIdle($ecotone, FlakyReceiver::CHANNEL);

        self::assertCount(1 + self::RETRIES, $receiver->attempts(), 'handled once, then retried');
        self::assertSame(0, $this->queued(FlakyReceiver::CHANNEL), 'no longer resent');
        $deadLetter = $ecotone->getGateway(DeadLetterGateway::class);
        $stored = $this->deadLettered($deadLetter, $receiver->attempts());
        self::assertNotNull($stored, 'stored in the dead letter');

        $receiver->repair();
        $deadLetter->reply($stored->getMessageId());
        $this->runUntilIdle($ecotone, FlakyReceiver::CHANNEL);

        self::assertSame([$payload], $receiver->handled(), 'replayed to its handler');
        self::assertNull($this->deadLettered($deadLetter, $receiver->attempts()));
    }

    #[Test]
    public function a_public_event_the_outbox_cannot_forward_stays_in_the_outbox_until_the_broker_is_back(): void
    {
        $brokerDown = $this->publisher('amqp://archim:archim@localhost:1/%2f');
        $publicName = 'public.fixture.forwarding_' . bin2hex(random_bytes(4));
        $brokerDown->sendCommandWithRoutingKey(
            PublicEventOutbox::FORWARD,
            '{"id":"x","version":1}',
            'application/json',
            metadata: [
                MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString(),
                MessageHeaders::PUBLIC_EVENT_OWNER => 'fixture',
                MessageHeaders::PUBLIC_EVENT_NAME => $publicName,
                MessageHeaders::PUBLIC_EVENT_OCCURRED_AT => time(),
            ],
        );
        $deadLettersBefore = $brokerDown->getGateway(DeadLetterGateway::class)->count();

        $brokerDown->run(
            OutboxConfig::CHANNEL,
            ExecutionPollingMetadata::createWithFinishWhenNoMessages(failAtError: false)->withExecutionAmountLimit(5),
        );

        self::assertSame(1, $this->queued(OutboxConfig::CHANNEL), 'retried, still waiting in the outbox');
        self::assertSame($deadLettersBefore, $brokerDown->getGateway(DeadLetterGateway::class)->count(), 'never dead-lettered');

        $this->publisher(self::$amqpDsn)->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages());

        self::assertSame(0, $this->queued(OutboxConfig::CHANNEL), 'forwarded once the broker is reachable');
    }

    private function module(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [FlakyReceiver::class],
            containerOrAvailableServices: [
                new FlakyReceiver(),
                DbalConnectionFactory::class => DbalConnection::fromDsn(self::$databaseDsn),
            ],
            configuration: $this->configuration('error_handling_module', [ModulePackageList::DBAL_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE])
                ->withExtensionObjects(ShortReceiveTimeout::of([
                    DbalConfiguration::createWithDefaults(),
                    DbalBackedMessageChannelBuilder::create(FlakyReceiver::CHANNEL),
                    ...$this->errorHandling(),
                ])),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    private function publisher(string $amqpDsn): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [PublicEventOutbox::class, JsonArrayConverter::class],
            containerOrAvailableServices: [
                new PublicEventOutbox(),
                new JsonArrayConverter(),
                DbalConnectionFactory::class => DbalConnection::fromDsn(self::$databaseDsn),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => $amqpDsn]),
            ],
            configuration: $this->configuration('error_handling_publisher', [ModulePackageList::DBAL_PACKAGE, ModulePackageList::AMQP_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE])
                ->withExtensionObjects(ShortReceiveTimeout::of([
                    DbalConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(RetryTemplateBuilder::fixedBackOff(1)),
                    AmqpDistributedBusConfiguration::createPublisher(),
                    ...$this->errorHandling(),
                ])),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /** @param list<string> $packages */
    private function configuration(string $serviceName, array $packages): ServiceConfiguration
    {
        return ErrorHandlingConfig::withDefaultErrorChannel(
            ServiceConfiguration::createWithDefaults()
                ->withServiceName($serviceName)
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept($packages)),
        );
    }

    /** @return list<object> */
    private function errorHandling(): array
    {
        return ErrorHandlingConfig::extensionObjects(RetryTemplateBuilder::fixedBackOff(1)->maxRetryAttempts(self::RETRIES));
    }

    private function runUntilIdle(FlowTestSupport $ecotone, string $channel): void
    {
        $ecotone->run($channel, ExecutionPollingMetadata::createWithFinishWhenNoMessages(failAtError: false)->withExecutionAmountLimit(20));
    }

    /** @param list<string> $messageIds */
    private function deadLettered(DeadLetterGateway $deadLetter, array $messageIds): ?ErrorContext
    {
        foreach ($deadLetter->list(100, 0) as $stored) {
            if (\in_array($stored->getMessageId(), $messageIds, true)) {
                return $stored;
            }
        }

        return null;
    }

    private function queued(string $channel): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$channel]);
    }

    private function connection(): Connection
    {
        return DbalConnection::fromDsn(self::$databaseDsn)->createContext()->getDbalConnection();
    }
}
