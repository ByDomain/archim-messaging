<?php

declare(strict_types=1);

namespace ArchIM\Messaging;

use Assert\Assertion;

/**
 * Where each module is reached over the Distributed Bus: the service name of the kernel it runs in (ADR 0024). A
 * module runs in a kernel of its own by default, so its address is its name (`party`); in a kernel running several
 * modules, each of them is reached at that kernel's service name. Senders of commands and reply addresses take a
 * module's address from here, never from a constant, because Ecotone refuses a command whose target is not the
 * receiving kernel's service name.
 */
final readonly class ModuleAddresses
{
    /** @param array<string, string> $addresses address by module name, for the modules not reached at their name */
    public function __construct(private array $addresses = [])
    {
        Assertion::allString(array_keys($addresses), 'Addresses are keyed by module name');
        Assertion::allNotBlank(array_keys($addresses), 'A module name must not be empty');
        Assertion::allNotBlank($addresses, 'A module address must not be empty');
    }

    public function of(string $module): string
    {
        Assertion::notBlank($module, 'A module name must not be empty');

        return $this->addresses[$module] ?? $module;
    }
}
