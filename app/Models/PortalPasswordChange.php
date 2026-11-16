<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PortalPasswordChange extends Model
{
    protected $table = 'unit_owner_portal_password_changes';

    protected $guarded = ['id'];

    protected $hidden = ['password_fingerprint'];

    protected function casts(): array
    {
        return ['changed_at' => 'datetime'];
    }
}
