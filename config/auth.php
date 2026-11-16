<?php

use App\Models\UnitOwner;

return [
    'defaults' => ['guard' => 'owner', 'passwords' => 'owners'],
    'guards' => ['owner' => ['driver' => 'session', 'provider' => 'owners']],
    'providers' => ['owners' => ['driver' => 'eloquent', 'model' => UnitOwner::class]],
    'passwords' => ['owners' => ['provider' => 'owners', 'table' => 'unit_owner_portal_password_resets', 'expire' => 60, 'throttle' => 900]],
];
