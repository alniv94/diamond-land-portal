<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Models\BillingPeriod;
use App\Services\OwnerAccess;
use App\Services\PortalData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BillingController extends Controller
{
    public function __construct(private OwnerAccess $access, private PortalData $data) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate(['unit_id' => ['nullable', 'integer'], 'period_id' => ['nullable', 'integer'], 'status' => ['nullable', 'in:OPEN,PARTIAL,OVERDUE,PAID,CANCELLED']]);
        $query = $this->access->billings($request->user());
        foreach (['unit_id' => 'unit_id', 'period_id' => 'billing_period_id', 'status' => 'status'] as $field => $column) {
            if (! empty($filters[$field])) {
                $query->where($column, $filters[$field]);
            }
        }

        return Inertia::render('portal', ['screen' => 'billings', 'data' => [
            'billings' => $query->with(['unit', 'billingPeriod'])->latest('id')->paginate(25)->withQueryString()->through(fn ($b) => $this->data->billing($b)),
            'units' => $this->access->units($request->user())->orderBy('name')->get(['units.id', 'units.name']),
            'periods' => BillingPeriod::query()->whereIn('id', $this->access->billings($request->user())->select('billing_period_id'))->orderByDesc('start_date')->get(['id', 'name']), 'filters' => $filters,
        ]]);
    }

    public function show(Billing $billing): Response
    {
        Gate::authorize('view', $billing);
        $billing->load(['unit', 'billingPeriod']);

        return Inertia::render('portal', ['screen' => 'billing', 'data' => ['billing' => $this->data->billing($billing), 'components' => $this->data->billingComponents($billing)]]);
    }
}
