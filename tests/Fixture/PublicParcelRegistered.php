<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\PublicEvent;

final readonly class PublicParcelRegistered implements PublicEvent
{
    public const string PUBLIC_NAME = 'public.fixture.parcel_registered';

    public function __construct(
        public string $id,
        public int $version,
        public string $label,
        public \DateTimeImmutable $registeredAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }

    public function factId(): string
    {
        return $this->id;
    }

    public function factVersion(): int
    {
        return $this->version;
    }
}
