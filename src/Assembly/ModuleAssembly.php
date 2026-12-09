<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Assembly;

use ArchIM\Messaging\Republication\RepublishableHistory;
use Interop\Queue\ConnectionFactory;

/**
 * What a deployment of a module needs around the module's own classes (ADR 0024), framework neutral: the module's
 * integration test bootstrap and its Symfony bundle both read it, so that the wiring has one source.
 *
 * Classes the module defines are found by scanning its namespaces and built by the container (the bundle) or the
 * bootstrap (the tests); what has no single implementation, the ports, is listed here with the module's default.
 */
interface ModuleAssembly
{
    /** The module's name, also its default address on the Distributed Bus (`ModuleAddresses`). */
    public function name(): string;

    /**
     * Namespaces whose classes Ecotone resolves: handlers, aggregates, projections, converters, gateways.
     *
     * @return non-empty-list<string>
     */
    public function namespaces(): array;

    /**
     * The ports of the module that a deployment may implement differently, by the service id the module refers to
     * each with, and the interface its implementation provides. An interface the module defines is its own id; an
     * interface several modules use (`PersonalDataKeys`) is referred to by an id carrying the module's name, so that
     * modules in one kernel do not share one service (ADR 0024).
     *
     * @return array<non-empty-string, class-string> service id => interface
     */
    public function ports(): array;

    /** The module's default implementation of the port with this service id, on the kernel's connection. */
    public function port(string $id, ConnectionFactory $connectionFactory): object;

    /**
     * The module's own channels in a deployment.
     *
     * @return list<object>
     */
    public function extensionObjects(): array;

    /**
     * What the module's migration runs: the tables Ecotone does not create and those read before their projection ran.
     * Idempotent statements, so running them on every deployment is safe.
     *
     * @return list<string>
     */
    public function schemaSql(): array;

    /** What the module re-publishes to a consumer deployed later (ADR 0010), or null when it re-publishes nothing. */
    public function republishableHistory(): ?RepublishableHistory;
}
