<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ModuleAddressesTest extends TestCase
{
    #[Test]
    public function a_module_is_reached_at_its_name_unless_configured_otherwise(): void
    {
        $addresses = new ModuleAddresses(['party' => 'master_data', 'product' => 'master_data']);

        self::assertSame('master_data', $addresses->of('party'));
        self::assertSame('master_data', $addresses->of('product'));
        self::assertSame('crm', $addresses->of('crm'));
        self::assertSame('ordering', new ModuleAddresses()->of('ordering'));
    }

    #[Test]
    public function an_address_must_not_be_empty(): void
    {
        $this->expectExceptionMessage('A module address must not be empty');

        new ModuleAddresses(['party' => '']);
    }

    #[Test]
    public function a_module_name_must_not_be_empty(): void
    {
        $this->expectExceptionMessage('A module name must not be empty');

        new ModuleAddresses(['' => 'master_data']);
    }

    #[Test]
    public function no_module_is_reached_without_a_name(): void
    {
        $this->expectExceptionMessage('A module name must not be empty');

        new ModuleAddresses()->of('');
    }

    #[Test]
    public function addresses_are_keyed_by_module_name(): void
    {
        $this->expectExceptionMessage('Addresses are keyed by module name');

        new ModuleAddresses(['master_data']);
    }
}
