<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\UnitOwner;

class UnitPolicy
{
    public function view(UnitOwner $owner, Unit $unit): bool
    {
        return $unit->owners()->whereKey($owner->id)->exists();
    }
}
