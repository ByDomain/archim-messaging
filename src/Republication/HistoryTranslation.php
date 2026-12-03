<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\Messaging\PublicEvent;
use Assert\Assertion;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\Event;
use Ecotone\Modelling\EventBus;

/**
 * Translates a stored event with the owner's live translator, so a re-published event is the very public event that
 * was published when the fact was recorded: same payload, same `public.eventId` (derived from the name, the fact and
 * its version). Each `#[EventHandler]` of the translator takes the private event (its first parameter, by class), the
 * stored metadata and an `EventBus`; here the bus collects what the handler publishes instead of sending it.
 */
final class HistoryTranslation
{
    /** @var array<class-string, string> private event class => translator method */
    private array $methods = [];

    public function __construct(private readonly object $translator)
    {
        foreach (new \ReflectionObject($translator)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getAttributes(EventHandler::class) === []) {
                continue;
            }
            $handler = $translator::class . '::' . $method->getName();
            $parameters = $method->getParameters();
            Assertion::count($parameters, 3, \sprintf('%s takes the private event, its metadata and the EventBus (public-events.md, "Publishing")', $handler));
            $type = $parameters[0]->getType();
            Assertion::true(
                $type instanceof \ReflectionNamedType && class_exists($type->getName()) && !new \ReflectionClass($type->getName())->isAbstract(),
                \sprintf('%s takes the private event first, typed with its concrete class (public-events.md, "Publishing")', $handler),
            );
            $event = $type->getName();
            Assertion::keyNotExists($this->methods, $event, \sprintf('%s: %s already has a handler; one handler per private event (public-events.md, "Publishing")', $handler, $event));
            $this->methods[$event] = $method->getName();
        }
    }

    /** @return list<TranslatedEvent> nothing for an event the owner does not publish */
    public function translate(Event $stored): array
    {
        $payload = $stored->getPayload();
        $method = \is_object($payload) ? ($this->methods[$payload::class] ?? null) : null;
        if ($method === null) {
            return [];
        }

        $collector = new class implements EventBus {
            /** @var list<TranslatedEvent> */
            public array $events = [];

            public function publish(object $event, array $metadata = []): void
            {
                Assertion::isInstanceOf($event, PublicEvent::class, 'A translator publishes public events only');
                $occurredAt = $metadata[MessageHeaders::PUBLIC_EVENT_OCCURRED_AT] ?? null;
                Assertion::integer($occurredAt, 'Public event occurredAt header is missing; publish it with SourceEvent::publicMetadata()');
                $this->events[] = new TranslatedEvent($event, $occurredAt);
            }

            public function publishWithRouting(string $routingKey, mixed $event = [], string $eventMediaType = MediaType::APPLICATION_X_PHP, array $metadata = []): void
            {
                throw new \LogicException('A translator publishes public events as objects');
            }
        };

        $this->translator->{$method}($payload, $stored->getMetadata(), $collector);

        return $collector->events;
    }
}
