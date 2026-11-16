<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;

class Upload extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;
    use SoftDeletes;

    protected $guarded = ['id'];

    public function uploadable(): MorphTo
    {
        return $this->morphTo();
    }
}
