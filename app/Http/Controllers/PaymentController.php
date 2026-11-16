<?php

namespace App\Http\Controllers;

use App\Services\OwnerAccess;
use App\Services\PortalData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function index(Request $request, OwnerAccess $access, PortalData $data): Response
    {
        return Inertia::render('portal', ['screen' => 'payments', 'data' => ['payments' => $access->payments($request->user())->latest('processed_at')->latest('id')->paginate(25)->through(fn ($p) => $data->payment($p, $request->user(), $access)), 'credit_balance' => $request->user()->credit_balance]]);
    }
}
