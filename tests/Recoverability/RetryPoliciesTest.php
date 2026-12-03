<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Recoverability;

use ArchIM\Messaging\Outbox\OutboxConfig;
use Ecotone\Messaging\Endpoint\PollingMetadata;
use Ecotone\Messaging\Handler\Recoverability\ErrorHandlerConfiguration;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The retry policies of a deployment as Ecotone 1.328 applies them. The integration test runs with retries of 1 ms, so
 * the production delays are checked here; note that a maximum delay in Ecotone ends the retries instead of capping them.
 */
final class RetryPoliciesTest extends TestCase
{
    #[Test]
    public function a_failing_handler_is_retried_five_times_with_growing_delays_then_dead_lettered(): void
    {
        $retry = ErrorHandlingConfig::retry()->build();

        self::assertSame([1000, 4000, 16000, 64000, 256000], array_map($retry->calculateNextDelay(...), range(1, 5)));
        self::assertFalse($retry->canBeCalledNextTime(6), 'the sixth failure goes to the dead letter');

        [$configuration] = ErrorHandlingConfig::extensionObjects();
        self::assertInstanceOf(ErrorHandlerConfiguration::class, $configuration);
        self::assertSame(ErrorHandlingConfig::ERROR_CHANNEL, $configuration->getErrorChannelName());
        self::assertSame(ErrorHandlingConfig::DEAD_LETTER, $configuration->getDeadLetterQueueChannel());
    }

    #[Test]
    public function forwarding_to_the_broker_is_retried_for_ever_every_thirty_seconds(): void
    {
        $retry = OutboxConfig::forwardingRetry()->build();

        foreach ([1, 2, 3, 4, 5, 10, 100, 1000] as $retryNumber) {
            self::assertTrue($retry->canBeCalledNextTime($retryNumber), "retry {$retryNumber} is allowed");
            self::assertSame(30000, $retry->calculateNextDelay($retryNumber));
        }

        $forwarding = $this->ofClass(ErrorHandlerConfiguration::class, OutboxConfig::extensionObjects());
        self::assertCount(1, $forwarding);
        self::assertSame(OutboxConfig::FORWARDING_ERROR_CHANNEL, $forwarding[0]->getErrorChannelName());
        self::assertNull($forwarding[0]->getDeadLetterQueueChannel(), 'never dead-lettered');
    }

    #[Test]
    public function the_outbox_the_republication_and_every_durable_channel_use_the_forwarding_error_channel(): void
    {
        $polling = [
            ...$this->ofClass(PollingMetadata::class, OutboxConfig::extensionObjects()),
            ...$this->ofClass(PollingMetadata::class, OutboxConfig::durable('fixture.replies')),
        ];

        self::assertSame(
            [
                OutboxConfig::CHANNEL => OutboxConfig::FORWARDING_ERROR_CHANNEL,
                OutboxConfig::REPUBLICATION => OutboxConfig::FORWARDING_ERROR_CHANNEL,
                'fixture.replies_dbal' => OutboxConfig::FORWARDING_ERROR_CHANNEL,
            ],
            array_combine(
                array_map(static fn(PollingMetadata $metadata): string => $metadata->getEndpointId(), $polling),
                array_map(static fn(PollingMetadata $metadata): string => $metadata->getErrorChannelName(), $polling),
            ),
        );
        self::assertSame([], $this->ofClass(ErrorHandlerConfiguration::class, OutboxConfig::durable('fixture.replies')), 'the error channel comes with extensionObjects() only');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     * @param list<object> $objects
     *
     * @return list<T>
     */
    private function ofClass(string $class, array $objects): array
    {
        return array_values(array_filter($objects, static fn(object $object): bool => $object instanceof $class));
    }
}
