<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Fixture;

use ArchIM\Messaging\Reply\ReplyTo;
use Ecotone\Modelling\Attribute\Aggregate;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\Identifier;

/**
 * A process aggregate in another deployment, waiting for a reply sent over the Distributed Bus. Like a public event
 * consumer it receives the JSON payload as an array and maps it itself; the target comes from `reply.target.*`.
 */
#[Aggregate]
final class DistributedReplyRecipient
{
    public const string RECEIVE = 'fixture.distributed_reply_recipient.receive';

    /** @var list<Reply> */
    private array $replies = [];

    public function __construct(#[Identifier] private string $recipientId) {}

    #[Distributed]
    #[CommandHandler(self::RECEIVE, identifierMetadataMapping: ['recipientId' => ReplyTo::TARGET_HEADER_PREFIX . 'recipientId'])]
    public function receive(array $reply): void
    {
        $this->replies[] = new Reply($reply['outcome'], $reply['context']);
    }

    /** @return list<Reply> */
    public function replies(): array
    {
        return $this->replies;
    }
}
