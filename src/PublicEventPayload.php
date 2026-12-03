<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

/**
 * The JSON contract of a public event: its public properties, with dates as ISO 8601 strings (with microseconds)
 * and backed enums as their values. Anything else is a programming error in the owner's published language.
 */
final class PublicEventPayload
{
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    /** @return array<string, mixed> */
    public static function toArray(PublicEvent $event): array
    {
        return self::normalizeArray(get_object_vars($event), $event::class);
    }

    public static function toJson(PublicEvent $event): string
    {
        return json_encode(self::toArray($event), \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private static function normalizeArray(array $values, string $path): array
    {
        $normalized = [];
        foreach ($values as $key => $value) {
            $normalized[$key] = self::normalize($value, $path . '.' . $key);
        }

        return $normalized;
    }

    private static function normalize(mixed $value, string $path): mixed
    {
        return match (true) {
            $value === null, \is_scalar($value) => $value,
            \is_array($value) => self::normalizeArray($value, $path),
            $value instanceof \DateTimeImmutable => $value->format(self::DATE_FORMAT),
            $value instanceof \BackedEnum => $value->value,
            default => throw new \InvalidArgumentException(\sprintf(
                'Public event payload may hold only scalars, arrays, dates and backed enums; %s is %s.',
                $path,
                get_debug_type($value),
            )),
        };
    }
}
