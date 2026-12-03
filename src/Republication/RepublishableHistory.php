<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use Assert\Assertion;

/**
 * What an owner may re-publish to a new consumer (ADR 0010): its event streams in the order they are read, the
 * translator that turns their events into public events, and the public events that build state. Events that start
 * work in another module (Ordering's process events) are not on the list, and a module with none of them provides no
 * history at all.
 *
 * The translator is the owner's live one (`Infrastructure/PublicEvent/<Module>PublicEventTranslator`): every handler
 * takes the private event, its metadata and the `EventBus` (`HistoryTranslation`).
 */
final readonly class RepublishableHistory
{
    /**
     * @param list<string> $streams
     * @param list<string> $publicNames
     */
    public function __construct(
        public array $streams,
        public object $translator,
        public array $publicNames,
    ) {
        Assertion::notEmpty($streams, 'A history has at least one stream');
        Assertion::notEmpty($publicNames, 'A history re-publishes at least one public event');
        Assertion::allRegex($publicNames, '/^public\.[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/');
    }
}
