<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Amqp\Distribution\AmqpDistributionModule;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Interop\Amqp\AmqpQueue;

/**
 * Messaging's own copy of `ArchIM\Testing\DistributedBusConsumer` (Messaging's tests use no other archim/* package,
 * `phparkitect.php`). Consumes, in a test, the messages waiting for a service on the Distributed Bus, without waiting
 * ten seconds on its empty queue.
 *
 * Ecotone declares the consumer's channel (`distributed_<service>`) itself, with its default receive timeout of ten
 * seconds, and a run with `ExecutionPollingMetadata::createWithFinishWhenNoMessages()` drops any execution time limit
 * (`PollingMetadata::setFinishWhenNoMessages()` sets it to zero), so every such run waits ten seconds on an empty
 * queue. `drain()` runs the consumer for `RUN_MILLISECONDS` at a time instead, which also bounds its wait for a
 * message, until RabbitMQ reports the queue empty; the first run declares the queue and its bindings, as a deployment
 * does when it starts.
 */
final class DistributedBusConsumer
{
    public const int RUN_MILLISECONDS = 500;

    /** Far more runs than any test needs: a queue that never empties is a failing test, not a long one. */
    private const int MAX_RUNS = 100;

    public static function drain(FlowTestSupport $deployment, string $service, string $amqpDsn): void
    {
        for ($run = 0; $run < self::MAX_RUNS; ++$run) {
            $deployment->run($service, ExecutionPollingMetadata::createWithDefaults()->withExecutionTimeLimitInMilliseconds(self::RUN_MILLISECONDS)->withStopOnError(true));
            if (self::waiting($service, $amqpDsn) === 0) {
                return;
            }
        }

        throw new \RuntimeException(\sprintf('The queue of %s still holds messages after %d runs of its consumer', $service, self::MAX_RUNS));
    }

    /** The messages ready in the service's queue, read with a passive declaration, which never creates it. */
    private static function waiting(string $service, string $amqpDsn): int
    {
        $context = new AmqpConnectionFactory(['dsn' => $amqpDsn])->createContext();
        try {
            $queue = $context->createQueue(AmqpDistributionModule::CHANNEL_PREFIX . $service);
            $queue->addFlag(AmqpQueue::FLAG_PASSIVE);

            return $context->declareQueue($queue);
        } finally {
            $context->close();
        }
    }
}
