<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends SharedModel
{
    public function owners(): BelongsToMany
    {
        return $this->belongsToMany(UnitOwner::class, 'unit_owner_links', 'unit_id', 'owner_id')->withPivot('ownership_percentage', 'is_primary');
    }

    public function tower(): BelongsTo
    {
        return $this->belongsTo(Tower::class);
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class);
    }

    public function classification(): BelongsTo
    {
        return $this->belongsTo(UnitClassification::class, 'unit_classification_id');
    }

    public function occupants(): HasMany
    {
        return $this->hasMany(UnitOccupant::class);
    }

    public function parkings(): HasMany
    {
        return $this->hasMany(Parking::class);
    }
}
