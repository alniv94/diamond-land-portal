<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class OwnerSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($owner = $request->user('owner')) {
            $now = now()->timestamp;
            $started = $request->session()->get('owner.started_at', $now);
            $last = $request->session()->get('owner.last_active', $now);
            $password = $request->session()->get('owner.password_hash', $owner->password);
            if (! $owner->isActive() || $now - $started >= config('owner-portal.session_absolute_hours') * 3600 || $now - $last >= config('owner-portal.session_idle_minutes') * 60 || ! hash_equals((string) $password, (string) $owner->password)) {
                Auth::guard('owner')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login', ['expired' => 1]);
            }
            $request->session()->put(['owner.started_at' => $started, 'owner.last_active' => $now, 'owner.password_hash' => $password]);
            Context::add('owner_id', $owner->id);
        }
        Context::add('request_id', (string) Str::uuid());
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
