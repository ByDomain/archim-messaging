<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use ArchIM\Messaging\Fixture\Parcel;
use ArchIM\Messaging\Fixture\ParcelLabelPublicEventTranslator;
use ArchIM\Messaging\Fixture\ParcelPublicEventTranslator;
use ArchIM\Messaging\Fixture\PublicParcelLabelled;
use ArchIM\Messaging\Fixture\PublicParcelRegistered;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RepublishableHistoriesTest extends TestCase
{
    #[Test]
    public function the_owners_of_a_kernel_re_publish_their_public_events_together(): void
    {
        $histories = new RepublishableHistories(
            new RepublishableHistory([Parcel::class], new ParcelPublicEventTranslator(), [PublicParcelRegistered::PUBLIC_NAME]),
            new RepublishableHistory([Parcel::class], new ParcelLabelPublicEventTranslator(), [PublicParcelLabelled::PUBLIC_NAME]),
        );

        self::assertSame([PublicParcelRegistered::PUBLIC_NAME, PublicParcelLabelled::PUBLIC_NAME], $histories->publicNames());
        self::assertSame([], new RepublishableHistories()->publicNames());
    }

    #[Test]
    public function a_public_event_belongs_to_one_owner(): void
    {
        $this->expectExceptionMessage('Two histories re-publish public.fixture.parcel_registered');

        new RepublishableHistories(
            new RepublishableHistory([Parcel::class], new ParcelPublicEventTranslator(), [PublicParcelRegistered::PUBLIC_NAME]),
            new RepublishableHistory(['parcels_again'], new ParcelPublicEventTranslator(), [PublicParcelRegistered::PUBLIC_NAME]),
        );
    }
}
