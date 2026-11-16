<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\OwnerAccess;
use App\Services\PortalData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private OwnerAccess $access, private PortalData $data) {}

    public function __invoke(Request $request): Response
    {
        $owner = $request->user();
        $outstanding = $this->access->outstanding($owner);
        $tickets = $this->access->tickets($owner);
        $units = $this->access->units($owner);

        return Inertia::render('portal', ['screen' => 'dashboard', 'data' => [
            'outstanding' => (clone $outstanding)->sum('balance_amount'), 'next_due_date' => (clone $outstanding)->min('due_date'),
            'unit_count' => (clone $units)->count(), 'open_ticket_count' => (clone $tickets)->whereNull('closed_at')->whereHas('ticketStatus', fn ($q) => $q->whereNotIn('name', ['Closed', 'Resolved', 'Cancelled']))->count(),
            'overdue' => (clone $outstanding)->with(['unit', 'billingPeriod'])->whereDate('due_date', '<', today())->orderBy('due_date')->limit(5)->get()->map(fn ($b) => $this->data->billing($b)),
            'tickets' => (clone $tickets)->with(['unit', 'category', 'ticketService', 'ticketStatus', 'priorityStatus', 'assignedTo'])->latest('updated_at')->limit(5)->get()->map(fn ($t) => $this->data->ticket($t)),
            'payments' => $this->access->payments($owner)->latest('processed_at')->limit(3)->get()->map(fn ($p) => $this->data->payment($p, $owner, $this->access)),
            'announcements' => Announcement::query()->whereIn('property_id', (clone $units)->join('towers', 'towers.id', '=', 'units.tower_id')->select('towers.property_id'))->whereIn('status', ['Active', 'PUBLISHED', 'Published'])->latest('id')->limit(3)->get(['id', 'header', 'content']),
            'notices' => $this->access->notices($owner),
            'credit_balance' => $owner->credit_balance, 'as_of' => now()->toIso8601String(),
        ]]);
    }

    public function search(Request $request): Response
    {
        $query = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';
        $owner = $request->user();

        return Inertia::render('portal', ['screen' => 'search', 'data' => ['q' => $query,
            'units' => $this->access->units($owner)->with(['tower.property', 'floor', 'classification'])->where('name', 'like', '%'.$query.'%')->limit(25)->get()->map(fn ($u) => $this->data->unit($u)),
            'billings' => $this->access->billings($owner)->with(['unit', 'billingPeriod'])->where('billings.id', 'like', '%'.$query.'%')->limit(25)->get()->map(fn ($b) => $this->data->billing($b)),
            'tickets' => $this->access->tickets($owner)->with(['unit', 'category', 'ticketService', 'ticketStatus', 'priorityStatus', 'assignedTo'])->where('subject', 'like', '%'.$query.'%')->limit(25)->get()->map(fn ($t) => $this->data->ticket($t)),
        ]]);
    }
}
