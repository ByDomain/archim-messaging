<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

final readonly class Reply implements \JsonSerializable
{
    /** @param array<string, string> $context */
    public function __construct(
        public string $outcome,
        public array $context = [],
    ) {}

    /** @return array{outcome: string, context: array<string, string>} */
    public function jsonSerialize(): array
    {
        return ['outcome' => $this->outcome, 'context' => $this->context];
    }
}
