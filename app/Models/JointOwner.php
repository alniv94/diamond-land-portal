<?php

namespace App\Models;

class JointOwner extends SharedModel
{
    protected function casts(): array
    {
        return ['joint_members' => 'array'];
    }
}
