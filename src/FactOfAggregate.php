<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

/**
 * For public events whose payload starts with the owner's aggregate `id` and its `version`
 * (`SourceEvent::$aggregateId`, `SourceEvent::$version`).
 *
 * @property-read string $id
 * @property-read int $version
 */
trait FactOfAggregate
{
    public function factId(): string
    {
        return $this->id;
    }

    public function factVersion(): int
    {
        return $this->version;
    }
}
