<?php

namespace App\Http\Controllers;

use App\Models\BillingPeriod;
use App\Models\Unit;
use App\Services\OwnerAccess;
use App\Services\StatementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StatementController extends Controller
{
    public function index(Request $request, OwnerAccess $access, StatementService $statements): Response
    {
        $filters = $request->validate(['unit_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'period_id' => ['nullable', 'integer']]);
        $from = $filters['from'] ?? now()->startOfYear()->toDateString();
        $to = $filters['to'] ?? today()->toDateString();
        if (! empty($filters['period_id'])) {
            $period = BillingPeriod::query()->whereIn('id', $access->billings($request->user())->select('billing_period_id'))->findOrFail($filters['period_id']);
            $from = $period->start_date;
            $to = $period->end_date;
        }
        $unit = ! empty($filters['unit_id']) ? $access->units($request->user())->findOrFail($filters['unit_id']) : null;
        $snapshot = $unit ? $statements->snapshot($request->user(), $unit, $from, $to) : null;

        return Inertia::render('portal', ['screen' => 'statements', 'data' => ['units' => $access->units($request->user())->orderBy('name')->get(['id', 'name']), 'periods' => BillingPeriod::query()->whereIn('id', $access->billings($request->user())->select('billing_period_id'))->latest('start_date')->get(['id', 'name']), 'snapshot' => $snapshot, 'filters' => ['unit_id' => $unit?->id, 'from' => $from, 'to' => $to, 'period_id' => $filters['period_id'] ?? null], 'pdf_url' => $unit ? URL::temporarySignedRoute('statements.pdf', now()->addMinutes(15), ['unit' => $unit, 'from' => $from, 'to' => $to]) : null]]);
    }

    public function download(Request $request, Unit $unit, StatementService $statements): \Illuminate\Http\Response
    {
        Gate::authorize('view', $unit);
        $dates = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $snapshot = $statements->snapshot($request->user(), $unit, $dates['from'], $dates['to'], false);
        $filename = 'SOA-'.Str::slug($unit->name).'-'.$dates['from'].'-'.$dates['to'].'.pdf';

        return Pdf::loadView('statement', ['statement' => $snapshot, 'owner' => $request->user()->display_name])->setOption('isRemoteEnabled', false)->download($filename);
    }
}
