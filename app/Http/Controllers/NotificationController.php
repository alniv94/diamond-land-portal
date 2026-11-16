<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('portal', ['screen' => 'notifications', 'data' => ['notifications' => $request->user()->notifications()->latest('id')->paginate(25)->through(fn ($n): array => ['id' => $n->id, 'header' => $n->data['header'] ?? 'Management update', 'content' => $n->data['content'] ?? '', 'read_at' => $n->read_at, 'created_at' => $n->created_at->toIso8601String(), 'ticket_id' => $n->data['ticket_id'] ?? null])]]);
    }

    public function read(Request $request, string $notification): RedirectResponse
    {
        $request->user()->notifications()->findOrFail($notification)->markAsRead();

        return back();
    }
}
