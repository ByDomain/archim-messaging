<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Reply;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReplyToTest extends TestCase
{
    #[Test]
    public function survives_a_round_trip_through_an_array_unchanged(): void
    {
        $replyTo = new ReplyTo(
            routingKey: 'crm.service_order_finished',
            target: ['caseId' => '9f0f3b4e-5d0a-4a43-9d3c-7b1b6f0e2a11'],
            context: ['attempt' => '2'],
            service: 'crm',
        );

        self::assertEquals($replyTo, ReplyTo::fromArray($replyTo->toArray()));
    }

    #[Test]
    public function defaults_to_no_target_no_context_and_the_same_deployment(): void
    {
        $replyTo = ReplyTo::fromArray(['routingKey' => 'notification.reply']);

        self::assertFalse($replyTo->hasTarget());
        self::assertFalse($replyTo->isRemote());
        self::assertSame(['routingKey' => 'notification.reply', 'target' => [], 'context' => [], 'service' => null], $replyTo->toArray());
    }

    #[Test]
    public function has_a_target_when_recipient_identifiers_are_given(): void
    {
        self::assertTrue(new ReplyTo('crm.reply', ['caseId' => 'c-1'])->hasTarget());
    }

    /** @param array<string, mixed> $replyTo */
    #[Test]
    #[DataProvider('invalidReplyAddresses')]
    public function rejects_an_invalid_reply_address(array $replyTo): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReplyTo::fromArray($replyTo);
    }

    public static function invalidReplyAddresses(): iterable
    {
        yield 'missing routing key' => [['target' => ['id' => '1']]];
        yield 'empty routing key' => [['routingKey' => '']];
        yield 'blank routing key' => [['routingKey' => '   ']];
        yield 'blank service' => [['routingKey' => 'r', 'service' => ' ']];
        yield 'target as a list' => [['routingKey' => 'r', 'target' => ['1']]];
        yield 'target with an empty name' => [['routingKey' => 'r', 'target' => ['' => '1']]];
        yield 'target with a non-string value' => [['routingKey' => 'r', 'target' => ['id' => 1]]];
        yield 'target with a nested value' => [['routingKey' => 'r', 'target' => ['id' => ['1']]]];
        yield 'context as a list' => [['routingKey' => 'r', 'context' => ['a']]];
        yield 'context with a non-string value' => [['routingKey' => 'r', 'context' => ['attempt' => 2]]];
    }
}
