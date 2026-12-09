<?php

declare(strict_types=1);

namespace ArchIM\Messaging\Republication;

use Assert\Assertion;

/**
 * The histories of the owners running in one kernel (ADR 0010, ADR 0024): one per module that re-publishes, usually
 * one. A public name belongs to one owner (`public.<module>.<event>`), so a request is split among them by name.
 */
final readonly class RepublishableHistories
{
    /** @var list<RepublishableHistory> */
    public array $histories;

    public function __construct(RepublishableHistory ...$histories)
    {
        $seen = [];
        foreach ($histories as $history) {
            foreach ($history->publicNames as $publicName) {
                Assertion::keyNotExists($seen, $publicName, \sprintf('Two histories re-publish %s', $publicName));
                $seen[$publicName] = true;
            }
        }
        $this->histories = array_values($histories);
    }

    /** @return list<string> */
    public function publicNames(): array
    {
        return array_merge(...array_map(static fn(RepublishableHistory $history): array => $history->publicNames, $this->histories));
    }
}
