<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PortalInvitation extends Model
{
    protected $table = 'unit_owner_portal_invitations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'successful' => 'boolean'];
    }
}
