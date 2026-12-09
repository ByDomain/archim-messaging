<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\PublicEvent;

/** A public event of a second owner, for a kernel running two owners. */
final readonly class PublicParcelLabelled implements PublicEvent
{
    public const string PUBLIC_NAME = 'public.labels.parcel_labelled';

    public function __construct(
        public string $id,
        public int $version,
        public string $label,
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
