<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

final readonly class RegisterParcel
{
    public function __construct(
        public string $parcelId,
        public string $label,
        public \DateTimeImmutable $registeredAt,
        public bool $failAfterRecording = false,
    ) {}
}
