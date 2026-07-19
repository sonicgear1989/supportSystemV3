<?php

namespace App\Policies;

use App\Domain\Reporting\Enums\ReportType;
use App\Models\ReportExport;
use App\Models\User;

class ReportExportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive();
    }

    public function create(User $user): bool
    {
        return $user->isActive();
    }

    public function createType(User $user, ReportType|string $type): bool
    {
        $type = is_string($type) ? ReportType::tryFrom($type) : $type;

        return $this->create($user)
            && $type !== null
            && (! $type->isInternal() || $user->canManage());
    }

    public function view(User $user, ReportExport $export): bool
    {
        return $user->isActive()
            && ($export->requested_by === $user->getKey() || $user->canManage());
    }
}
