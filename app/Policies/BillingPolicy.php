<?php

namespace App\Policies;

use App\Models\Billing;
use App\Models\UnitOwner;

class BillingPolicy
{
    public function view(UnitOwner $owner, Billing $billing): bool
    {
        return (int) $billing->unit_owner_id === $owner->id && $owner->units()->whereKey($billing->unit_id)->exists();
    }
}
