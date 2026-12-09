<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RepublishPublicEventsTest extends TestCase
{
    #[Test]
    public function the_consumer_is_named(): void
    {
        $this->expectExceptionMessage('The consumer is the service name of its deployment');

        new RepublishPublicEvents('', ['public.fixture.parcel_registered']);
    }

    #[Test]
    public function the_public_events_are_named(): void
    {
        $this->expectExceptionMessage('Name the public events the consumer needs');

        new RepublishPublicEvents('catalog', []);
    }
}
