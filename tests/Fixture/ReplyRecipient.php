<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Modelling\Attribute\Aggregate;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Identifier;

/** A process aggregate waiting for a reply, addressed by its identifier. */
#[Aggregate]
final class ReplyRecipient
{
    public const string RECEIVE = 'fixture.reply_recipient.receive';
    public const string RECEIVE_ASYNCHRONOUSLY = 'fixture.reply_recipient.receive_asynchronously';
    public const string ASYNC_CHANNEL = 'fixture.reply_recipient';

    /** @var list<Reply> */
    private array $replies = [];

    public function __construct(#[Identifier] private string $recipientId) {}

    #[CommandHandler(self::RECEIVE)]
    public function receive(Reply $reply): void
    {
        $this->replies[] = $reply;
    }

    #[Asynchronous(self::ASYNC_CHANNEL)]
    #[CommandHandler(self::RECEIVE_ASYNCHRONOUSLY, endpointId: 'fixture.reply_recipient.receive_asynchronously.endpoint')]
    public function receiveAsynchronously(Reply $reply): void
    {
        $this->replies[] = $reply;
    }

    /** @return list<Reply> */
    public function replies(): array
    {
        return $this->replies;
    }
}
