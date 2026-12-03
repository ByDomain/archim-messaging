<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Outbox;

use Ecotone\Dbal\DbalBackedMessageChannelBuilder;
use Ecotone\Messaging\Attribute\ServiceContext;
use Ecotone\Messaging\Channel\CombinedMessageChannel;
use Ecotone\Messaging\Endpoint\PollingMetadata;
use Ecotone\Messaging\Handler\Recoverability\ErrorHandlerConfiguration;
use Ecotone\Messaging\Handler\Recoverability\RetryTemplateBuilder;

/**
 * Outbox channels of a module's deployment. Every module has its own database, so the channel names are the same
 * in every deployment and its rows stay in the module's own `enqueue` table.
 *
 * - `CHANNEL`: public events on their way to the Distributed Bus (`PublicEventOutbox`).
 * - `REPUBLICATION`: the owner's history on its way to one consumer (`Republication\PublicEventRepublication`,
 *   ADR 0010), on a channel of its own so that a long re-publication never holds up live public events.
 * - `durable()`: a module's own asynchronous channel that must not lose a message, e.g. a reply to an orderer:
 *   a DBAL channel combined in front of the module's channel under its name, so handlers keep their
 *   `#[Asynchronous('<name>')]` and a message reaches `<name>` only after the transaction committed.
 *
 * All of them only forward to the broker and fail almost only while it is down, so a failed message is retried for
 * ever on `FORWARDING_ERROR_CHANNEL`, every 30 seconds (`forwardingRetry()`), and never reaches the dead letter of
 * `Recoverability\ErrorHandlingConfig`: the outbox forwards it once the broker is back.
 *
 * The runtime package loads this namespace; tests that need the outbox add `extensionObjects()` themselves, and
 * `durable()` only together with them.
 */
final class OutboxConfig
{
    public const string CHANNEL = 'archim.public_events';
    public const string REPUBLICATION = 'archim.republication';
    public const string FORWARDING_ERROR_CHANNEL = 'archim.forwarding_errors';

    /** @return list<object> */
    #[ServiceContext]
    public function outboxChannels(): array
    {
        return self::extensionObjects();
    }

    /** @return list<object> */
    public static function extensionObjects(?RetryTemplateBuilder $forwardingRetry = null): array
    {
        return [
            DbalBackedMessageChannelBuilder::create(self::CHANNEL),
            DbalBackedMessageChannelBuilder::create(self::REPUBLICATION),
            ErrorHandlerConfiguration::create(self::FORWARDING_ERROR_CHANNEL, $forwardingRetry ?? self::forwardingRetry()),
            self::forwarding(self::CHANNEL),
            self::forwarding(self::REPUBLICATION),
        ];
    }

    /**
     * Retries for ever, every 30 seconds. A fixed delay, because Ecotone 1.328 cannot cap a growing one: with
     * `exponentialBackoffWithMaxDelay()` a delay above the maximum ends the retries, and without a dead letter the
     * message then falls back to the channel's resend with no delay at all.
     */
    public static function forwardingRetry(): RetryTemplateBuilder
    {
        return RetryTemplateBuilder::fixedBackOff(30000);
    }

    public static function durableChannelName(string $channelName): string
    {
        return $channelName . '_dbal';
    }

    /**
     * Routes `$channelName` through its DBAL outbox. The channel `$channelName` itself (AMQP in deployment, an
     * in-memory queue in tests) is declared by the module.
     *
     * @return list<object>
     */
    public static function durable(string $channelName): array
    {
        $outbox = self::durableChannelName($channelName);

        return [
            DbalBackedMessageChannelBuilder::create($outbox),
            self::forwarding($outbox),
            CombinedMessageChannel::create($channelName, [$outbox, $channelName]),
        ];
    }

    /**
     * Makes `$channelName` a forwarding channel: a channel whose handler only hands the message to the broker, so it
     * fails almost only while the broker is down. Its message is retried for ever, every 30 seconds, and never goes to
     * the dead letter (`FORWARDING_ERROR_CHANNEL`, declared by `extensionObjects()`).
     */
    public static function forwarding(string $channelName): PollingMetadata
    {
        return PollingMetadata::create($channelName)->setErrorChannelName(self::FORWARDING_ERROR_CHANNEL);
    }
}
