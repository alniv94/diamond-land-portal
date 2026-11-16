<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tower extends SharedModel
{
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
