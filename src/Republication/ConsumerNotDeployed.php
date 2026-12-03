<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

/** A re-publication was requested for a consumer no deployment on the Distributed Bus answers to. */
final class ConsumerNotDeployed extends \RuntimeException {}
