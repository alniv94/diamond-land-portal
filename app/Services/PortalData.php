<?php

namespace App\Services;

use App\Models\Billing;
use App\Models\Collection;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\Unit;
use App\Models\UnitOwner;
use App\Models\Upload;

class PortalData
{
    /** @return array<string, mixed> */
    public function owner(UnitOwner $owner): array
    {
        $owner->loadMissing(['individualOwner', 'corporateOwner', 'jointOwner']);

        return ['id' => $owner->id, 'display_name' => $owner->display_name, 'owner_type' => $owner->owner_type, 'email' => $owner->email, 'contact_number' => $owner->contact_number, 'address' => $owner->address, 'credit_balance' => $owner->credit_balance, 'updated_at' => $owner->updated_at?->toIso8601String(), 'gender' => $owner->individualOwner?->gender];
    }

    /** @return array<string, mixed> */
    public function unit(Unit $unit): array
    {
        return ['id' => $unit->id, 'name' => $unit->name, 'tower' => $unit->tower?->name, 'property' => $unit->tower?->property?->name, 'floor' => $unit->floor?->name, 'classification' => $unit->classification?->name, 'area_size' => $unit->area_size, 'occupancy_status' => $unit->occupancy_status, 'ownership_percentage' => $unit->pivot?->ownership_percentage, 'is_primary' => (bool) $unit->pivot?->is_primary];
    }

    /** @return array<string, mixed> */
    public function billing(Billing $billing): array
    {
        return ['id' => $billing->id, 'billing_number' => $billing->billing_number, 'unit_id' => $billing->unit_id, 'unit' => $billing->unit?->name, 'period' => $billing->billingPeriod?->name, 'due_date' => $billing->due_date?->toDateString(), 'total_amount' => $billing->total_amount, 'paid_amount' => $billing->paid_amount, 'adjusted_amount' => $billing->adjusted_amount, 'balance_amount' => $billing->balance_amount, 'status' => $billing->status, 'overdue' => in_array($billing->status, ['OPEN', 'PARTIAL', 'OVERDUE'], true) && $billing->due_date?->isBefore(today()) && Money::cents($billing->balance_amount) > 0];
    }

    /** @return array<int, array<string, mixed>> */
    public function billingComponents(Billing $billing): array
    {
        $billing->load(['items.meterReading', 'items.nonMeteredCharge', 'items.charge', 'associationDues', 'parkingDues', 'specialAssessmentDues', 'violations', 'penalties']);
        $components = [];
        foreach ($billing->items as $item) {
            $source = $item->meter_reading_id ? $item->meterReading : $item->nonMeteredCharge;
            $components[] = ['label' => $item->description ?: $item->charge?->name ?: 'Charge', 'total_amount' => $source?->total_amount ?? '0.00', 'paid_amount' => $item->paid_amount ?? '0.00', 'balance_amount' => $item->remaining_amount ?? '0.00'];
        }
        foreach (['associationDues' => 'Association dues', 'parkingDues' => 'Parking dues', 'specialAssessmentDues' => 'Special assessment', 'violations' => 'Violation', 'penalties' => 'Penalty'] as $relation => $label) {
            foreach ($billing->$relation as $component) {
                $components[] = ['label' => $label, 'total_amount' => $relation === 'penalties' ? $component->amount : $component->total_amount, 'paid_amount' => $component->paid_amount ?? '0.00', 'balance_amount' => $component->remaining_amount ?? '0.00'];
            }
        }

        return $components;
    }

    /** @return array<string, mixed> */
    public function payment(Collection $payment, UnitOwner $owner, OwnerAccess $access): array
    {
        return ['id' => $payment->id, 'reference_number' => $payment->reference_number, 'official_receipt_no' => $payment->official_receipt_no, 'payment_method' => $payment->payment_method, 'amount' => $payment->amount, 'unit' => $payment->unit?->name, 'date' => $payment->actual_date_collection?->toDateString() ?? $payment->processed_at?->toIso8601String(), 'allocations' => $payment->allocations->filter(fn ($a): bool => $a->billing !== null && (int) $a->billing->unit_owner_id === $owner->id)->map(fn ($a): array => ['billing_id' => $a->billing_id, 'billing_number' => $a->billing->billing_number, 'paid_amount' => $a->paid_amount])->values()->all()];
    }

    /** @return array<string, mixed> */
    public function ticket(Ticket $ticket): array
    {
        return ['id' => $ticket->id, 'subject' => $ticket->subject, 'description' => $ticket->description, 'unit_id' => $ticket->unit_id, 'unit' => $ticket->unit?->name, 'category' => $ticket->category?->name, 'service' => $ticket->ticketService?->name, 'status' => $ticket->ticketStatus?->name, 'priority' => $ticket->priorityStatus?->name, 'assigned_to' => trim(($ticket->assignedTo?->first_name ?? '').' '.($ticket->assignedTo?->last_name ?? '')), 'scheduling_status' => $ticket->scheduling_status, 'scheduled_at' => $ticket->scheduled_at?->toIso8601String(), 'closed_at' => $ticket->closed_at?->toIso8601String(), 'created_at' => $ticket->created_at?->toIso8601String(), 'updated_at' => $ticket->updated_at?->toIso8601String(), 'can_reply' => ! $ticket->isClosed()];
    }

    /** @return array<string, mixed> */
    public function upload(Upload $upload): array
    {
        return ['id' => $upload->id, 'file_name' => $upload->file_name, 'download_url' => route('uploads.show', $upload)];
    }

    /** @return array<string, mixed> */
    public function reply(TicketReply $reply): array
    {
        return ['id' => $reply->id, 'content' => $reply->content, 'author' => $reply->author_type === UnitOwner::class ? 'Unit owner' : 'Management', 'created_at' => $reply->created_at->toIso8601String(), 'uploads' => $reply->uploads->map(fn (Upload $upload): array => $this->upload($upload))->all()];
    }
}
