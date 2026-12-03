<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Reply;

use Assert\Assertion;

/**
 * Where the result of a request is sent: a command on `routingKey`, addressed to the recipient instance identified by
 * `target` (the identifiers of an aggregate or saga; empty when the recipient is not an aggregate), with `context`
 * returned unchanged for the recipient's own correlation.
 *
 * `service` names the recipient's deployment (its Ecotone service name). Without it the recipient runs in the same
 * deployment as the sender; with it the reply travels over the Distributed Bus, which drops `aggregate.id`, so the
 * target travels as flat headers `reply.target.<name>` and the recipient maps them to its identifier:
 * `#[CommandHandler('…', identifierMetadataMapping: ['caseId' => 'reply.target.caseId'])]` (`ReplyTo::targetHeader()`).
 */
final readonly class ReplyTo
{
    public const string TARGET_HEADER_PREFIX = 'reply.target.';

    /**
     * @param array<string, string> $target identifiers of the recipient instance; empty when the recipient is not an aggregate
     * @param array<string, string> $context correlation data within the recipient, opaque to the sender
     */
    public function __construct(
        public string $routingKey,
        public array $target = [],
        public array $context = [],
        public ?string $service = null,
    ) {
        Assertion::notBlank(trim($routingKey), 'Reply routing key must not be empty');
        Assertion::nullOrNotBlank($service === null ? null : trim($service), 'Reply service must not be empty; omit it for a recipient in the same deployment');
        self::assertScalarMap($target, 'target');
        self::assertScalarMap($context, 'context');
    }

    /** @param array<string, mixed> $replyTo */
    public static function fromArray(array $replyTo): self
    {
        Assertion::keyExists($replyTo, 'routingKey', 'Reply address must have a routing key');

        return new self(
            $replyTo['routingKey'],
            $replyTo['target'] ?? [],
            $replyTo['context'] ?? [],
            $replyTo['service'] ?? null,
        );
    }

    /** @return array{routingKey: string, target: array<string, string>, context: array<string, string>, service: ?string} */
    public function toArray(): array
    {
        return [
            'routingKey' => $this->routingKey,
            'target' => $this->target,
            'context' => $this->context,
            'service' => $this->service,
        ];
    }

    public static function targetHeader(string $identifierName): string
    {
        return self::TARGET_HEADER_PREFIX . $identifierName;
    }

    public function hasTarget(): bool
    {
        return $this->target !== [];
    }

    public function isRemote(): bool
    {
        return $this->service !== null;
    }

    /** @param array<array-key, mixed> $map */
    private static function assertScalarMap(array $map, string $name): void
    {
        foreach ($map as $key => $value) {
            Assertion::string($key, \sprintf('Reply %s keys must be names, got `%s`', $name, $key));
            Assertion::notBlank(trim($key), \sprintf('Reply %s keys must not be empty', $name));
            Assertion::string($value, \sprintf('Reply %s value `%s` must be a string', $name, $key));
        }
    }
}
