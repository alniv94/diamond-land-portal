<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptPrivacyRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RecoveryRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\DataPrivacyAcceptance;
use App\Models\PortalInvitation;
use App\Models\PortalLogin;
use App\Models\PortalPasswordReset;
use App\Services\OwnerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function loginPage(): Response
    {
        return Inertia::render('auth', ['mode' => 'login']);
    }

    public function login(LoginRequest $request, OwnerAccountService $accounts): RedirectResponse
    {
        $owner = $accounts->resolve($request->validated('email'), $request->filled('owner_reference') ? (int) $request->validated('owner_reference') : null);
        $valid = $owner && $owner->isActive() && $owner->password && Hash::check($request->validated('password'), $owner->password);
        PortalLogin::create(['unit_owner_id' => $valid ? $owner->id : null, 'email' => mb_strtolower($request->validated('email')), 'successful' => (bool) $valid, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent()]);
        if (! $valid) {
            throw ValidationException::withMessages(['email' => 'Unable to sign in with those details. Check your email and password or contact management.']);
        }
        Auth::guard('owner')->login($owner);
        $request->session()->regenerate();
        $request->session()->put(['owner.started_at' => now()->timestamp, 'owner.last_active' => now()->timestamp, 'owner.password_hash' => $owner->password]);

        if ($owner->requiresPasswordChange()) {
            return redirect()->route('password.change');
        }

        return redirect()->intended(route('dashboard'));
    }

    public function changePasswordPage(Request $request): Response|RedirectResponse
    {
        if (! $request->user('owner')->requiresPasswordChange()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('auth', ['mode' => 'change-password']);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('owner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function forgot(): Response
    {
        return Inertia::render('auth', ['mode' => 'forgot']);
    }

    public function recover(RecoveryRequest $request, OwnerAccountService $accounts): RedirectResponse
    {
        $owner = $accounts->resolve($request->validated('email'), $request->filled('owner_reference') ? (int) $request->validated('owner_reference') : null);
        if ($owner?->isActive()) {
            $accounts->issue($owner);
        }

        return back()->with('status', 'If the account details match, a password reset link will be emailed. Contact management if you need help accessing your account.');
    }

    public function resetPage(Request $request, string $token): Response
    {
        $model = $request->routeIs('activation') ? new PortalInvitation : new PortalPasswordReset;
        $record = $model->newQuery()->where('unit_owner_id', $request->integer('owner_reference'))->where('token', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())->first();
        abort_unless($record !== null, 403, 'This link has expired or has already been used. Request a new link from management.');

        return Inertia::render('auth', ['mode' => $request->routeIs('activation') ? 'activate' : 'reset', 'token' => $token, 'owner_reference' => $request->integer('owner_reference'), 'action' => $request->fullUrl()]);
    }

    public function reset(ResetPasswordRequest $request, OwnerAccountService $accounts): RedirectResponse
    {
        $accounts->reset($request->integer('owner_reference'), $request->validated('token'), $request->validated('password'), $request->routeIs('activation.store'));

        return redirect()->route('login')->with('status', 'Your password has been set. You can now sign in.');
    }

    public function privacy(): Response
    {
        return Inertia::render('auth', ['mode' => 'privacy', 'agreement_version' => config('owner-portal.agreement_version')]);
    }

    public function acceptPrivacy(AcceptPrivacyRequest $request): RedirectResponse
    {
        DataPrivacyAcceptance::firstOrCreate(['unit_owner_id' => $request->user()->id, 'agreement_version' => config('owner-portal.agreement_version')], ['user_id' => null, 'accepted_at' => now(), 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'session_identifier' => hash('sha256', $request->session()->getId())]);

        return redirect()->route('dashboard');
    }
}
