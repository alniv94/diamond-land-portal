<?php

namespace App\Http\Middleware;

use App\Models\Configuration;
use App\Services\PortalData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [...parent::share($request), 'owner' => fn () => $request->user() ? app(PortalData::class)->owner($request->user()) : null, 'status' => fn () => $request->session()->get('status'), 'unread_count' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            'realtime' => fn (): array => [
                'key' => $request->user() && config('broadcasting.default') === 'pusher' ? config('broadcasting.connections.pusher.key') : null,
                'cluster' => config('broadcasting.connections.pusher.options.cluster', 'mt1'),
            ],
            'brand' => fn () => Cache::remember('owner-portal.brand', 3600, function (): array {
                $values = Configuration::query()->whereIn('name', ['Color Scheme Primary', 'Color Scheme Secondary'])->pluck('value', 'name');
                $color = fn ($value, string $fallback): string => is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? $value : $fallback;

                return ['primary' => $color($values['Color Scheme Primary'] ?? null, '#006636'), 'secondary' => $color($values['Color Scheme Secondary'] ?? null, '#D9C66B')];
            }),
        ];
    }
}
