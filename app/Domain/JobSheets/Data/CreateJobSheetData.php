<?php

namespace App\Domain\JobSheets\Data;

use App\Domain\JobSheets\Enums\ServiceType;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Carbon\CarbonInterface;

final readonly class CreateJobSheetData
{
    public function __construct(
        public Customer $customer,
        public ?Contact $contact,
        public ?User $engineer,
        public ?CarbonInterface $serviceAt,
        public ServiceType $serviceType,
        public ?string $remarks,
    ) {}
}
