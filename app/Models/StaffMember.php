<?php

namespace App\Models;

class StaffMember extends SharedModel
{
    protected $table = 'users';

    protected $hidden = ['password', 'remember_token', 'email'];
}
