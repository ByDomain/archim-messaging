<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use Assert\Assertion;

/**
 * Re-publish the owner's history of `publicNames` to one consumer, the deployment whose Distributed Bus service name
 * is `consumer` (ADR 0010).
 */
final readonly class RepublishPublicEvents
{
    /** @param list<string> $publicNames */
    public function __construct(
        public string $consumer,
        public array $publicNames,
    ) {
        Assertion::notBlank($consumer, 'The consumer is the service name of its deployment');
        Assertion::notEmpty($publicNames, 'Name the public events the consumer needs');
    }
}
