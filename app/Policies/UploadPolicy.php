<?php

namespace App\Policies;

use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\UnitOwner;
use App\Models\Upload;

class UploadPolicy
{
    public function view(UnitOwner $owner, Upload $upload): bool
    {
        $record = $upload->uploadable;

        return match (true) {
            $record instanceof UnitOwner => $record->is($owner),
            $record instanceof Ticket => (new TicketPolicy)->view($owner, $record),
            $record instanceof TicketReply => (new TicketReplyPolicy)->view($owner, $record),
            default => false,
        };
    }
}
