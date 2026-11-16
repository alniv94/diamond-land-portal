<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAllocation extends SharedModel
{
    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }
}
