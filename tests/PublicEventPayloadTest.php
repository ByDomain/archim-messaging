<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PublicEventPayloadTest extends TestCase
{
    #[Test]
    public function dates_and_backed_enums_become_strings_nested_values_included(): void
    {
        $event = new readonly class (new \DateTimeImmutable('2026-01-02 03:04:05', new \DateTimeZone('UTC'))) implements PublicEvent {
            public string $id;
            public int $version;
            public ?string $missing;
            public SortOrder $order;
            /** @var list<array<string, mixed>> */
            public array $items;

            public function __construct(public \DateTimeImmutable $at)
            {
                $this->id = 'x';
                $this->version = 3;
                $this->missing = null;
                $this->order = SortOrder::Descending;
                $this->items = [['use' => 'GEO', 'at' => $at]];
            }

            public static function publicName(): string
            {
                return 'public.test.happened';
            }

            public function factId(): string
            {
                return $this->id;
            }

            public function factVersion(): int
            {
                return $this->version;
            }
        };

        self::assertSame(
            [
                'id' => 'x',
                'version' => 3,
                'missing' => null,
                'order' => 'desc',
                'items' => [['use' => 'GEO', 'at' => '2026-01-02T03:04:05.000000+00:00']],
                'at' => '2026-01-02T03:04:05.000000+00:00',
            ],
            PublicEventPayload::toArray($event),
        );
    }

    #[Test]
    public function an_object_in_the_payload_is_rejected_with_its_path(): void
    {
        $event = new readonly class implements PublicEvent {
            /** @var array<string, list<object>> */
            public array $value;

            public function __construct()
            {
                $this->value = ['items' => [new \stdClass()]];
            }

            public static function publicName(): string
            {
                return 'public.test.happened';
            }

            public function factId(): string
            {
                return 'x';
            }

            public function factVersion(): int
            {
                return 1;
            }
        };

        $this->expectExceptionMessageMatches('/@anonymous.*\\.value\\.items\\.0 is stdClass/');

        PublicEventPayload::toArray($event);
    }

    #[Test]
    public function the_json_keeps_unicode_slashes_and_the_fraction_of_a_whole_number(): void
    {
        $event = new readonly class implements PublicEvent {
            public string $name;
            public float $share;

            public function __construct()
            {
                $this->name = 'Łódź/Bałuty';
                $this->share = 1.0;
            }

            public static function publicName(): string
            {
                return 'public.test.happened';
            }

            public function factId(): string
            {
                return 'x';
            }

            public function factVersion(): int
            {
                return 1;
            }
        };

        self::assertSame('{"name":"Łódź/Bałuty","share":1.0}', PublicEventPayload::toJson($event));
    }
}

enum SortOrder: string
{
    case Descending = 'desc';
}
