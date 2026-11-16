<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable;

class Ticket extends Model implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;
    use SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime', 'scheduled_at' => 'datetime', 'requires_scheduling' => 'boolean'];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function ticketStatus(): BelongsTo
    {
        return $this->belongsTo(TicketStatus::class);
    }

    public function ticketService(): BelongsTo
    {
        return $this->belongsTo(TicketService::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function priorityStatus(): BelongsTo
    {
        return $this->belongsTo(PriorityStatus::class);
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(StaffMember::class, 'assigned_to');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(TicketReply::class);
    }

    public function uploads(): MorphMany
    {
        return $this->morphMany(Upload::class, 'uploadable');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null || in_array(mb_strtolower(trim($this->ticketStatus?->name ?? '')), ['resolve', 'resolved', 'closed', 'cancelled'], true);
    }
}
