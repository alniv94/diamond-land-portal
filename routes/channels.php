<?php

use App\Models\Ticket;
use App\Models\UnitOwner;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

Broadcast::channel('ticket.{id}.public', function (UnitOwner $owner, int $id): bool {
    $ticket = Ticket::find($id);

    return $ticket !== null && Gate::forUser($owner)->allows('view', $ticket);
}, ['guards' => ['owner']]);
