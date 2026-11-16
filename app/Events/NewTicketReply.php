<?php

namespace App\Events;

use App\Models\TicketReply;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NewTicketReply implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public TicketReply $reply) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel('ticket.'.$this->reply->ticket_id)];

        if (! $this->reply->is_internal) {
            $channels[] = new PrivateChannel('ticket.'.$this->reply->ticket_id.'.public');
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'new-reply';
    }

    /** @return array{reply: array{id: int, ticket_id: int}} */
    public function broadcastWith(): array
    {
        return ['reply' => ['id' => $this->reply->id, 'ticket_id' => $this->reply->ticket_id]];
    }
}
