<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Reply;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Fixture\DistributedReplyRecipient;
use ArchIM\Messaging\Fixture\Reply;
use ArchIM\Messaging\Fixture\ShortReceiveTimeout;
use Ecotone\Amqp\Distribution\AmqpDistributedBusConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\DistributedBus;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A reply to a recipient in another deployment, on real RabbitMQ: the `aggregate.id` header survives the Distributed
 * Bus and selects the recipient instance; the JSON payload is converted to the recipient's command.
 */
#[Group('integration')]
final class ReplyOverDistributedBusIntegrationTest extends TestCase
{
    private const string RECIPIENT_SERVICE = 'reply_recipient';

    private static string $amqpDsn;

    public static function setUpBeforeClass(): void
    {
        self::$amqpDsn = getenv('AMQP_DSN') ?: 'amqp://archim:archim@localhost:55672/%2f';
    }

    protected function setUp(): void
    {
        try {
            $context = new AmqpConnectionFactory(['dsn' => self::$amqpDsn])->createContext();
            // a message left by an earlier, failed run would be consumed first
            $queue = $context->createQueue('distributed_' . self::RECIPIENT_SERVICE);
            $queue->addFlag(\Interop\Amqp\AmqpQueue::FLAG_DURABLE);
            $context->declareQueue($queue);
            $context->purgeQueue($queue);
            $context->close();
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                self::fail('RabbitMQ is not available in CI: ' . $exception->getMessage());
            }
            self::markTestSkipped('RabbitMQ is not available: ' . $exception->getMessage());
        }
    }

    #[Test]
    public function the_reply_reaches_the_recipient_instance_named_by_the_target(): void
    {
        $recipient = $this->recipientDeployment();
        // the consumer declares its queue binding on its first run, as a running deployment would have done; without
        // it a fresh RabbitMQ returns the reply as unroutable
        $this->drain($recipient);
        $recipient->withStateFor(new DistributedReplyRecipient('r-1'));
        $recipient->withStateFor(new DistributedReplyRecipient('r-2'));
        $sender = $this->senderDeployment();

        new ReplySender($sender->getGateway(CommandBus::class), $sender->getGateway(DistributedBus::class))->reply(
            new ReplyTo(DistributedReplyRecipient::RECEIVE, ['recipientId' => 'r-1'], ['orderId' => 'o-1'], service: self::RECIPIENT_SERVICE),
            new Reply('fulfilled', ['orderId' => 'o-1']),
        );
        $this->drain($recipient);

        self::assertEquals([new Reply('fulfilled', ['orderId' => 'o-1'])], $recipient->getAggregate(DistributedReplyRecipient::class, 'r-1')->replies());
        self::assertSame([], $recipient->getAggregate(DistributedReplyRecipient::class, 'r-2')->replies());
    }

    private function senderDeployment(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            containerOrAvailableServices: [AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn])],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName('reply_sender')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::AMQP_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(ShortReceiveTimeout::of([AmqpDistributedBusConfiguration::createPublisher()])),
        );
    }

    private function recipientDeployment(): FlowTestSupport
    {
        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [DistributedReplyRecipient::class, JsonArrayConverter::class],
            containerOrAvailableServices: [
                new JsonArrayConverter(),
                AmqpConnectionFactory::class => new AmqpConnectionFactory(['dsn' => self::$amqpDsn]),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withServiceName(self::RECIPIENT_SERVICE)
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::AMQP_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects(ShortReceiveTimeout::of([AmqpDistributedBusConfiguration::createConsumer()])),
            addInMemoryStateStoredRepository: true,
        );
    }

    private function drain(FlowTestSupport $deployment): void
    {
        $deployment->run(
            self::RECIPIENT_SERVICE,
            ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withExecutionTimeLimitInMilliseconds(2000)->withStopOnError(true),
        );
    }
}
