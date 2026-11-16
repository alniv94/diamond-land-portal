<?php

namespace App\Http\Middleware;

use App\Models\DataPrivacyAcceptance;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePrivacyAcceptance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! DataPrivacyAcceptance::query()->where('unit_owner_id', $request->user()->id)->where('agreement_version', config('owner-portal.agreement_version'))->exists()) {
            return redirect()->route('privacy');
        }

        return $next($request);
    }
}
