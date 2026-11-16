<?php

namespace App\Services;

use App\Models\PortalInvitation;
use App\Models\PortalPasswordReset;
use App\Models\UnitOwner;
use App\Notifications\OwnerRecoveryNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OwnerAccountService
{
    public function resolve(string $email, ?int $reference): ?UnitOwner
    {
        $owners = UnitOwner::query()->whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->when($reference, fn ($q) => $q->whereKey($reference))->limit(2)->get();

        return $owners->count() === 1 ? $owners->first() : null;
    }

    public function issue(UnitOwner $owner, bool $activation = false): void
    {
        abort_unless($owner->isActive(), 422, 'Only active owners can be invited.');
        $model = $activation ? new PortalInvitation : new PortalPasswordReset;
        $token = Str::random(64);
        $expires = now()->addHours($activation ? config('owner-portal.invitation_hours') : 1);
        DB::transaction(function () use ($owner, $model, $token, $expires): void {
            UnitOwner::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();
            $model->newQuery()->where('unit_owner_id', $owner->id)->delete();
            $model->newQuery()->create(['unit_owner_id' => $owner->id, 'token' => hash('sha256', $token), 'expires_at' => $expires]);
        });
        $url = $activation
         ? URL::temporarySignedRoute('activation', $expires, ['token' => $token, 'owner_reference' => $owner->id])
         : route('password.reset', ['token' => $token, 'owner_reference' => $owner->id]);
        $owner->notify(new OwnerRecoveryNotification($url, $activation));
    }

    public function reset(int $ownerId, string $token, string $password, bool $activation = false): void
    {
        DB::transaction(function () use ($ownerId, $token, $password, $activation): void {
            $model = $activation ? new PortalInvitation : new PortalPasswordReset;
            $record = $model->newQuery()->where('unit_owner_id', $ownerId)->where('token', hash('sha256', $token))->lockForUpdate()->first();
            $owner = UnitOwner::query()->whereKey($ownerId)->lockForUpdate()->first();
            if (! $record || $record->used_at !== null || $record->expires_at->isPast() || ! $owner?->isActive()) {
                throw ValidationException::withMessages(['token' => 'This link has expired or has already been used. Request a new link from management.']);
            }
            if ($owner->password && Hash::check($password, $owner->password)) {
                throw ValidationException::withMessages(['password' => 'Choose a new password that is different from your current password.']);
            }
            $owner->update(['password' => $password]);
            $owner->recordPasswordChange();
            $record->update(['used_at' => now()]);
            PortalPasswordReset::query()->where('unit_owner_id', $ownerId)->whereNull('used_at')->update(['used_at' => now()]);
            PortalInvitation::query()->where('unit_owner_id', $ownerId)->whereNull('used_at')->update(['used_at' => now()]);
        });
    }
}
