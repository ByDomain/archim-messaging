<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PublicEventIdTest extends TestCase
{
    #[Test]
    public function the_id_is_the_same_for_the_same_public_name_fact_and_version_whatever_the_payload(): void
    {
        self::assertSame(
            PublicEventId::of(self::registered('p-1', 1, 'P-100'))->toString(),
            PublicEventId::of(self::registered('p-1', 1, 'P-200'))->toString(),
        );
    }

    #[Test]
    public function the_id_differs_by_public_name_fact_and_version(): void
    {
        $id = PublicEventId::of(self::registered('p-1', 1))->toString();

        self::assertNotSame($id, PublicEventId::of(self::registered('p-2', 1))->toString());
        self::assertNotSame($id, PublicEventId::of(self::registered('p-1', 2))->toString());
        self::assertNotSame($id, PublicEventId::of(new readonly class implements PublicEvent {
            public static function publicName(): string
            {
                return 'public.fixture.parcel_sent';
            }

            public function factId(): string
            {
                return 'p-1';
            }

            public function factVersion(): int
            {
                return 1;
            }
        })->toString());
    }

    private static function registered(string $id, int $version, string $label = 'P-100'): PublicParcelRegistered
    {
        return new PublicParcelRegistered($id, $version, $label, new \DateTimeImmutable('2026-11-24 10:00:00'));
    }
}
