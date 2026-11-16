<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DisconnectionNotice extends SharedModel
{
    protected function casts(): array
    {
        return ['overdue_billing_ids' => 'array'];
    }

    public function billing(): BelongsTo
    {
        return $this->belongsTo(Billing::class);
    }
}
