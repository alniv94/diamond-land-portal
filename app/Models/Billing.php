<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Billing extends SharedModel
{
    protected function casts(): array
    {
        return ['due_date' => 'date', 'generated_at' => 'date'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function billingPeriod(): BelongsTo
    {
        return $this->belongsTo(BillingPeriod::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillingItem::class);
    }

    public function associationDues(): HasMany
    {
        return $this->hasMany(AssociationDue::class);
    }

    public function parkingDues(): HasMany
    {
        return $this->hasMany(ParkingDue::class);
    }

    public function specialAssessmentDues(): HasMany
    {
        return $this->hasMany(SpecialAssessmentDue::class);
    }

    public function violations(): HasMany
    {
        return $this->hasMany(Violation::class);
    }

    public function penalties(): HasMany
    {
        return $this->hasMany(Penalty::class);
    }
}
