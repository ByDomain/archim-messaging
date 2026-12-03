<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\DistributedBus;

final class RecordingDistributedBus implements DistributedBus
{
    /** @var list<array{routingKey: string, payload: string, mediaType: string, metadata: array<string, mixed>}> */
    public array $published = [];

    /** @var list<array{service: string, routingKey: string, payload: string, mediaType: string, metadata: array<string, mixed>}> */
    public array $sentCommands = [];

    public function publishEvent(string $routingKey, string $event, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        $this->published[] = ['routingKey' => $routingKey, 'payload' => $event, 'mediaType' => $sourceMediaType, 'metadata' => $metadata];
    }

    public function sendCommand(string $targetServiceName, string $routingKey, string $command, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        $this->sentCommands[] = ['service' => $targetServiceName, 'routingKey' => $routingKey, 'payload' => $command, 'mediaType' => $sourceMediaType, 'metadata' => $metadata];
    }

    public function convertAndSendCommand(string $targetServiceName, string $routingKey, object|array $command, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }

    public function convertAndPublishEvent(string $routingKey, object|array $event, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }

    public function sendMessage(string $targetServiceName, string $targetChannelName, string $payload, string $sourceMediaType = MediaType::TEXT_PLAIN, array $metadata = []): void
    {
        throw new \LogicException('Not used');
    }
}
