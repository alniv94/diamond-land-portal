<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use OwenIt\Auditing\Auditable;

class UnitOwner extends Authenticatable implements \OwenIt\Auditing\Contracts\Auditable
{
    use Auditable;
    use HasFactory, Notifiable;
    use SoftDeletes;

    protected $fillable = ['contact_number', 'address', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'credit_balance' => 'decimal:2'];
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    public function notifications(): MorphMany
    {
        return $this->morphMany(PortalNotification::class, 'notifiable')->latest();
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'unit_owner_links', 'owner_id', 'unit_id')->withPivot('ownership_percentage', 'is_primary');
    }

    public function individualOwner(): HasOne
    {
        return $this->hasOne(IndividualOwner::class, 'owner_id');
    }

    public function corporateOwner(): HasOne
    {
        return $this->hasOne(CorporateOwner::class, 'owner_id');
    }

    public function jointOwner(): HasOne
    {
        return $this->hasOne(JointOwner::class, 'owner_id');
    }

    public function uploads(): MorphMany
    {
        return $this->morphMany(Upload::class, 'uploadable');
    }

    public function requiresPasswordChange(): bool
    {
        return ! PortalPasswordChange::query()
            ->where('unit_owner_id', $this->id)
            ->where('password_fingerprint', hash('sha256', (string) $this->password))
            ->exists();
    }

    public function recordPasswordChange(): void
    {
        PortalPasswordChange::updateOrCreate(['unit_owner_id' => $this->id], [
            'password_fingerprint' => hash('sha256', (string) $this->password),
            'changed_at' => now(),
        ]);
    }

    public function isActive(): bool
    {
        return strcasecmp((string) $this->status, 'Active') === 0 && $this->system_key !== 'UNSOLD_SHARED_OWNER';
    }

    public function getDisplayNameAttribute(): string
    {
        if ($this->owner_type === 'corporate') {
            return $this->corporateOwner?->company_name ?: 'Unit owner';
        }
        if ($this->owner_type === 'individual') {
            return trim(implode(' ', array_filter([$this->individualOwner?->first_name, $this->individualOwner?->middle_name, $this->individualOwner?->last_name]))) ?: 'Unit owner';
        }
        $joint = $this->jointOwner;
        $members = $joint?->joint_members ?: array_map(fn (int $i): array => ['first_name' => $joint?->getAttribute('spouse_'.$i.'_first_name'), 'middle_name' => $joint?->getAttribute('spouse_'.$i.'_middle_name'), 'last_name' => $joint?->getAttribute('spouse_'.$i.'_last_name')], [1, 2]);

        return implode(' & ', array_filter(array_map(fn (array $member): string => trim(implode(' ', array_filter([$member['first_name'] ?? null, $member['middle_name'] ?? null, $member['last_name'] ?? null]))), $members))) ?: 'Joint owners';
    }
}
