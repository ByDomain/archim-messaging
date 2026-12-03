<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Reply;

use Assert\Assertion;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\AggregateMessage;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\DistributedBus;

/**
 * Sends a reply to a `ReplyTo` address as a command on its routing key, addressed to `target` through
 * `aggregate.id` (`AggregateMessage::OVERRIDE_AGGREGATE_IDENTIFIER`).
 *
 * - Same deployment: through the command bus. The recipient's endpoint decides the delivery: a synchronous
 *   recipient gets it in the same call, one with `#[Asynchronous]` through its channel.
 * - Another deployment (`ReplyTo::$service`): through the Distributed Bus as JSON, so the payload must be
 *   `\JsonSerializable`. The Distributed Bus drops `aggregate.id`, so the target travels as `reply.target.<name>`
 *   headers; the recipient declares `#[Distributed]` and `identifierMetadataMapping` on its command handler.
 *
 * Send replies from an asynchronous handler behind a durable channel (`OutboxConfig::durable()`), so a reply leaves
 * only after the sender's transaction committed and survives a broker failure.
 */
final readonly class ReplySender
{
    public function __construct(
        private CommandBus $commandBus,
        private ?DistributedBus $distributedBus = null,
    ) {}

    public function reply(ReplyTo $replyTo, object $payload): void
    {
        if (!$replyTo->isRemote()) {
            $this->commandBus->sendWithRouting(
                routingKey: $replyTo->routingKey,
                command: $payload,
                metadata: $replyTo->hasTarget() ? [AggregateMessage::OVERRIDE_AGGREGATE_IDENTIFIER => $replyTo->target] : [],
            );

            return;
        }

        Assertion::notNull($this->distributedBus, \sprintf('Reply to service "%s" needs the Distributed Bus', (string) $replyTo->service));
        Assertion::isInstanceOf($payload, \JsonSerializable::class, 'A reply to another deployment must be JSON serializable');

        $this->distributedBus->sendCommand(
            (string) $replyTo->service,
            $replyTo->routingKey,
            json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            MediaType::APPLICATION_JSON,
            self::targetHeaders($replyTo),
        );
    }

    /** @return array<string, string> */
    private static function targetHeaders(ReplyTo $replyTo): array
    {
        $headers = [];
        foreach ($replyTo->target as $name => $value) {
            $headers[ReplyTo::targetHeader($name)] = $value;
        }

        return $headers;
    }
}
