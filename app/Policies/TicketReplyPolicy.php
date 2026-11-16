<?php

namespace App\Policies;

use App\Models\TicketReply;
use App\Models\UnitOwner;

class TicketReplyPolicy
{
    public function view(UnitOwner $owner, TicketReply $reply): bool
    {
        return ! $reply->is_internal && $reply->ticket !== null && (new TicketPolicy)->view($owner, $reply->ticket);
    }
}
