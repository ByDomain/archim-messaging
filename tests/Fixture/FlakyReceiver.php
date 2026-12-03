<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Header;
use Ecotone\Messaging\MessageHeaders;
use Ecotone\Modelling\Attribute\CommandHandler;

/** A module's asynchronous handler on a DBAL channel that fails until it is repaired. */
final class FlakyReceiver
{
    public const string CHANNEL = 'fixture.flaky';
    public const string RECEIVE = 'fixture.flaky.receive';

    private bool $failing = true;

    /** @var list<string> */
    private array $attempts = [];

    /** @var list<string> */
    private array $handled = [];

    #[Asynchronous(self::CHANNEL)]
    #[CommandHandler(self::RECEIVE, endpointId: 'fixture.flaky.receiver')]
    public function receive(string $payload, #[Header(MessageHeaders::MESSAGE_ID)] string $messageId): void
    {
        $this->attempts[] = $messageId;
        if ($this->failing) {
            throw new \RuntimeException('The receiver is broken.');
        }
        $this->handled[] = $payload;
    }

    public function repair(): void
    {
        $this->failing = false;
    }

    /** @return list<string> message ids, one per attempt */
    public function attempts(): array
    {
        return $this->attempts;
    }

    /** @return list<string> */
    public function handled(): array
    {
        return $this->handled;
    }
}
