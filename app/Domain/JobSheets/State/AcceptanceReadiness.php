<?php

namespace App\Domain\JobSheets\State;

final readonly class AcceptanceReadiness
{
    /** @param list<string> $blockers */
    public function __construct(public array $blockers) {}

    public function isReady(): bool
    {
        return $this->blockers === [];
    }
}
