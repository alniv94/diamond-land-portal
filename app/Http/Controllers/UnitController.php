<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Services\OwnerAccess;
use App\Services\PortalData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function __construct(private OwnerAccess $access, private PortalData $data) {}

    public function index(Request $request): Response
    {
        $units = $request->user()->units()->with(['tower.property', 'floor', 'classification'])->orderBy('units.name')->paginate(25)->through(fn ($u) => $this->data->unit($u));

        return Inertia::render('portal', ['screen' => 'units', 'data' => ['units' => $units]]);
    }

    public function show(Request $request, Unit $unit): Response
    {
        Gate::authorize('view', $unit);
        $record = $request->user()->units()->with(['tower.property', 'floor', 'classification', 'owners.individualOwner', 'owners.corporateOwner', 'owners.jointOwner', 'parkings'])->whereKey($unit->id)->firstOrFail();

        return Inertia::render('portal', ['screen' => 'unit', 'data' => [
            'unit' => $this->data->unit($record),
            'co_owners' => $record->owners->map(fn ($o) => ['display_name' => $o->display_name, 'ownership_percentage' => $o->pivot->ownership_percentage]),
            'occupants' => $record->occupants()->where('unit_owner_id', $request->user()->id)->get(['first_name', 'last_name', 'status']),
            'parkings' => $record->parkings->map(fn ($p) => $p->only(['lot_name', 'area_size', 'status'])),
            'balance' => $this->access->outstanding($request->user())->where('unit_id', $unit->id)->sum('balance_amount'),
            'billings' => $this->access->outstanding($request->user())->with(['unit', 'billingPeriod'])->where('unit_id', $unit->id)->latest('id')->paginate(25)->through(fn ($b) => $this->data->billing($b)),
        ]]);
    }
}
