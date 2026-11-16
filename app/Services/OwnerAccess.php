<?php

namespace App\Services;

use App\Models\Billing;
use App\Models\Collection;
use App\Models\DisconnectionNotice;
use App\Models\Ticket;
use App\Models\Unit;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Builder;

class OwnerAccess
{
    public function units(UnitOwner $owner): Builder
    {
        return Unit::query()->whereHas('owners', fn (Builder $query): Builder => $query->whereKey($owner->id));
    }

    public function billings(UnitOwner $owner): Builder
    {
        return Billing::query()->where('unit_owner_id', $owner->id)->whereIn('unit_id', $this->units($owner)->select('units.id'));
    }

    public function outstanding(UnitOwner $owner): Builder
    {
        return $this->billings($owner)->whereIn('status', ['OPEN', 'PARTIAL', 'OVERDUE'])->where('balance_amount', '>', 0);
    }

    public function payments(UnitOwner $owner): Builder
    {
        return Collection::query()->where('unit_owner_id', $owner->id)->whereIn('unit_id', $this->units($owner)->select('units.id'))->where('status', 'PAID')->where(fn (Builder $q): Builder => $q->where('is_reversal', false)->orWhereNull('is_reversal'))
            ->with(['unit', 'allocations' => fn ($query) => $query->whereIn('billing_id', $this->billings($owner)->select('billings.id'))->with('billing')]);
    }

    public function tickets(UnitOwner $owner): Builder
    {
        return Ticket::query()->where('client_type', UnitOwner::class)->where('client_id', $owner->id);
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    public function notices(UnitOwner $owner): \Illuminate\Support\Collection
    {
        $notices = DisconnectionNotice::query()->whereIn('unit_id', $this->units($owner)->select('units.id'))
            ->whereIn('status', ['GENERATED', 'SENT'])->latest('id')->limit(25)
            ->get(['id', 'billing_id', 'overdue_billing_ids', 'reference_number', 'due_date']);
        $ids = fn ($notice): array => $notice->billing_id ? [(int) $notice->billing_id] : array_map('intval', $notice->overdue_billing_ids ?? []);
        $allowed = $this->billings($owner)->whereIn('id', $notices->flatMap($ids)->unique())->pluck('id')->all();

        return $notices->filter(fn ($notice): bool => $ids($notice) !== [] && array_diff($ids($notice), $allowed) === [])
            ->take(5)->map(fn ($notice): array => ['id' => $notice->id, 'billing_id' => $ids($notice)[0], 'reference_number' => $notice->reference_number, 'due_date' => $notice->due_date])->values();
    }
}
