<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingItem extends SharedModel
{
    public function meterReading(): BelongsTo
    {
        return $this->belongsTo(MeterReading::class)->withTrashed();
    }

    public function nonMeteredCharge(): BelongsTo
    {
        return $this->belongsTo(NonMeteredCharge::class)->withTrashed();
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class)->withTrashed();
    }
}
