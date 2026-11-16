<?php

namespace App\Http\Controllers;

use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Requests\UpdateProfileRequest;
use App\Models\PortalInvitation;
use App\Models\PortalPasswordReset;
use App\Services\PortalData;
use App\Services\PortalFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function index(Request $request, PortalData $data): Response
    {
        return Inertia::render('portal', ['screen' => 'profile', 'data' => ['profile' => $data->owner($request->user()), 'documents' => $request->user()->uploads()->latest('id')->paginate(25)->through(fn ($u) => $data->upload($u))]]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return back()->with('status', 'Your contact details have been updated.');
    }

    public function password(ChangePasswordRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $request->user()->update(['password' => $request->validated('password')]);
            $request->user()->recordPasswordChange();
            PortalInvitation::query()->where('unit_owner_id', $request->user()->id)->whereNull('used_at')->update(['used_at' => now()]);
            PortalPasswordReset::query()->where('unit_owner_id', $request->user()->id)->whereNull('used_at')->update(['used_at' => now()]);
        });
        $request->session()->put('owner.password_hash', $request->user()->password);
        $request->session()->regenerate();

        if ($request->routeIs('password.change.update')) {
            return redirect()->intended(route('dashboard'))->with('status', 'Your password has been updated.');
        }

        return back()->with('status', 'Password updated. Other owner sessions will be signed out.');
    }

    public function documents(StoreDocumentRequest $request, PortalFiles $files): RedirectResponse
    {
        $stored = [];
        try {
            DB::transaction(function () use ($request, $files, &$stored): void {
                $stored = $files->store($request->user(), $request->file('files', []));
            });
        } catch (\Throwable $exception) {
            $files->discard($stored);
            throw $exception;
        }

        return back()->with('status', 'Documents securely uploaded for management.');
    }
}
