<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Enqueue\EnqueueMessageChannelBuilder;

/**
 * Messaging's own copy of `ArchIM\Testing\ShortReceiveTimeout`, since Messaging's tests use no other archim/* package
 * than the shared kernel (`phparkitect.php`): the DBAL and AMQP channels among a test bootstrap's extension objects
 * wait `MILLISECONDS` for a message instead of Ecotone's ten seconds, so that a run ending when no message is left does
 * not wait for nothing on an empty channel.
 */
final class ShortReceiveTimeout
{
    public const int MILLISECONDS = 500;

    /**
     * @param list<object> $extensionObjects
     *
     * @return list<object>
     */
    public static function of(array $extensionObjects): array
    {
        foreach ($extensionObjects as $extensionObject) {
            if ($extensionObject instanceof EnqueueMessageChannelBuilder) {
                $extensionObject->withReceiveTimeout(self::MILLISECONDS);
            }
        }

        return $extensionObjects;
    }
}
