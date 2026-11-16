<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\UnitOwner;

class TicketPolicy
{
    public function view(UnitOwner $owner, Ticket $ticket): bool
    {
        return $ticket->client_type === UnitOwner::class && (int) $ticket->client_id === $owner->id;
    }

    public function reply(UnitOwner $owner, Ticket $ticket): bool
    {
        return $this->view($owner, $ticket);
    }
}
