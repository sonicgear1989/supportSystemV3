<?php

namespace App\Domain\JobSheets\Exceptions;

use DomainException;

final class StaleJobVersion extends DomainException
{
    public static function forJob(string $jobNumber): self
    {
        return new self("Job {$jobNumber} changed in another session. Refresh before trying again.");
    }
}
