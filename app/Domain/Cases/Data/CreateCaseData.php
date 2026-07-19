<?php

namespace App\Domain\Cases\Data;

use App\Domain\Cases\Enums\Priority;
use DateTimeInterface;

final readonly class CreateCaseData
{
    public function __construct(
        public int $customerId,
        public ?int $contactId,
        public int $handlerId,
        public string $title,
        public string $description,
        public Priority $priority = Priority::Normal,
        public ?DateTimeInterface $reportedAt = null,
        public ?string $documentNumber = null,
    ) {}
}
