<?php

namespace App\Services;

use App\Models\Unit;
use App\Models\UnitOwner;
use Illuminate\Database\Eloquent\Builder;

class StatementService
{
    public function __construct(private OwnerAccess $access, private PortalData $data) {}

    /** @return array<string, mixed> */
    public function snapshot(UnitOwner $owner, Unit $unit, string $from, string $to, bool $paginate = true): array
    {
        $base = $this->access->billings($owner)->where('unit_id', $unit->id)->where('status', '!=', 'CANCELLED');
        $before = (clone $base)->whereHas('billingPeriod', fn (Builder $q): Builder => $q->whereDate('start_date', '<', $from));
        $selected = (clone $base)->whereHas('billingPeriod', fn (Builder $q): Builder => $q->whereBetween('start_date', [$from, $to]));
        $opening = Money::cents($before->sum('balance_amount'));
        $charges = Money::cents((clone $selected)->sum('total_amount'));
        $paid = Money::cents((clone $selected)->sum('paid_amount'));
        $adjusted = Money::cents((clone $selected)->sum('adjusted_amount'));
        $closing = $opening + Money::cents((clone $selected)->sum('balance_amount'));
        $rows = (clone $selected)->with(['unit', 'billingPeriod'])->orderBy('id');
        $billings = $paginate ? $rows->paginate(25)->withQueryString()->through(fn ($b): array => $this->data->billing($b)) : $rows->get()->map(fn ($b): array => $this->data->billing($b));

        return ['unit' => $unit->only(['id', 'name']), 'from' => $from, 'to' => $to, 'as_of' => now()->toIso8601String(), 'opening_balance' => Money::decimal($opening), 'charges' => Money::decimal($charges), 'payments' => Money::decimal($paid), 'adjustments' => Money::decimal($adjusted), 'closing_balance' => Money::decimal($closing), 'reconciled' => $opening + $charges - $paid - $adjusted === $closing, 'billings' => $billings];
    }
}
