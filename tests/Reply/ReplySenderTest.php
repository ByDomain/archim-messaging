<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Reply;

use ArchIM\Messaging\Fixture\RecordingDistributedBus;
use ArchIM\Messaging\Fixture\Reply;
use ArchIM\Messaging\Fixture\ReplyRecipient;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Channel\SimpleMessageChannelBuilder;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Modelling\CommandBus;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReplySenderTest extends TestCase
{
    private const string RECIPIENT = 'r-1';
    private const string OTHER_RECIPIENT = 'r-2';

    #[Test]
    public function delivers_the_reply_to_a_synchronous_recipient_identified_by_the_target(): void
    {
        $ecotone = $this->bootstrap();

        $this->sender($ecotone)->reply(new ReplyTo(ReplyRecipient::RECEIVE, ['recipientId' => self::RECIPIENT]), new Reply('done', ['orderId' => 'o-1']));

        self::assertEquals([new Reply('done', ['orderId' => 'o-1'])], $this->repliesOf($ecotone, self::RECIPIENT));
        self::assertSame([], $this->repliesOf($ecotone, self::OTHER_RECIPIENT));
    }

    #[Test]
    public function delivers_the_reply_to_an_asynchronous_recipient_through_its_channel(): void
    {
        $ecotone = $this->bootstrap();

        $this->sender($ecotone)->reply(new ReplyTo(ReplyRecipient::RECEIVE_ASYNCHRONOUSLY, ['recipientId' => self::RECIPIENT]), new Reply('done'));
        self::assertSame([], $this->repliesOf($ecotone, self::RECIPIENT));

        $ecotone->run(ReplyRecipient::ASYNC_CHANNEL);

        self::assertEquals([new Reply('done')], $this->repliesOf($ecotone, self::RECIPIENT));
    }

    #[Test]
    public function sends_a_reply_to_another_deployment_as_json_over_the_distributed_bus(): void
    {
        $bus = new RecordingDistributedBus();

        new ReplySender($this->bootstrap()->getGateway(CommandBus::class), $bus)->reply(
            new ReplyTo('crm.service_order_finished', ['caseId' => 'c-1'], ['attempt' => '2'], service: 'crm'),
            new Reply('done', ['attempt' => '2']),
        );

        self::assertSame(
            [[
                'service' => 'crm',
                'routingKey' => 'crm.service_order_finished',
                'payload' => '{"outcome":"done","context":{"attempt":"2"}}',
                'mediaType' => 'application/json',
                'metadata' => ['reply.target.caseId' => 'c-1'],
            ]],
            $bus->sentCommands,
        );
    }

    #[Test]
    public function a_reply_to_another_deployment_needs_the_distributed_bus(): void
    {
        $this->expectExceptionMessage('needs the Distributed Bus');

        $this->sender($this->bootstrap())->reply(new ReplyTo('crm.reply', service: 'crm'), new Reply('done'));
    }

    private function sender(FlowTestSupport $ecotone): ReplySender
    {
        return new ReplySender($ecotone->getGateway(CommandBus::class));
    }

    /** @return list<Reply> */
    private function repliesOf(FlowTestSupport $ecotone, string $recipientId): array
    {
        return $ecotone->getAggregate(ReplyRecipient::class, $recipientId)->replies();
    }

    private function bootstrap(): FlowTestSupport
    {
        $ecotone = EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [ReplyRecipient::class],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([SimpleMessageChannelBuilder::createQueueChannel(ReplyRecipient::ASYNC_CHANNEL)]),
            addInMemoryStateStoredRepository: true,
        );
        $ecotone->withStateFor(new ReplyRecipient(self::RECIPIENT));
        $ecotone->withStateFor(new ReplyRecipient(self::OTHER_RECIPIENT));

        return $ecotone;
    }

    #[Test]
    public function a_reply_to_another_deployment_goes_as_json_with_unicode_slashes_fractions_and_every_target_identifier(): void
    {
        $bus = new RecordingDistributedBus();

        new ReplySender($this->bootstrap()->getGateway(CommandBus::class), $bus)->reply(
            new ReplyTo('crm.reply', ['caseId' => 'c-1', 'stepId' => 's-2'], service: 'crm'),
            new class implements \JsonSerializable {
                public function jsonSerialize(): array
                {
                    return ['note' => 'Łódź/Bałuty', 'share' => 1.0];
                }
            },
        );

        self::assertSame('{"note":"Łódź/Bałuty","share":1.0}', $bus->sentCommands[0]['payload']);
        self::assertSame(['reply.target.caseId' => 'c-1', 'reply.target.stepId' => 's-2'], $bus->sentCommands[0]['metadata']);
    }

    #[Test]
    public function a_reply_to_another_deployment_must_be_json_serializable(): void
    {
        $this->expectExceptionMessage('A reply to another deployment must be JSON serializable');

        new ReplySender($this->bootstrap()->getGateway(CommandBus::class), new RecordingDistributedBus())
            ->reply(new ReplyTo('crm.reply', service: 'crm'), new \stdClass());
    }
}
