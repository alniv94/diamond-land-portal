<?php

namespace Tests\Feature;

use App\Events\NewTicketReply;
use App\Models\Ticket;
use App\Models\TicketStatus;
use App\Models\UnitOwner;
use App\Services\PortalTicketService;
use Database\Factories\UnitFactory;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerTicketBroadcastTest extends TestCase
{
    private function ticket(UnitOwner $owner): Ticket
    {
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $status = $this->record(TicketStatus::class, ['name' => 'Open']);

        return Ticket::create(['subject' => 'Support request', 'client_type' => UnitOwner::class, 'client_id' => $owner->id, 'unit_id' => $unit->id, 'ticket_status_id' => $status->id]);
    }

    private function configurePusher(): void
    {
        config(['broadcasting.default' => 'pusher', 'broadcasting.connections.pusher' => ['driver' => 'pusher', 'key' => 'test-key', 'secret' => 'test-secret', 'app_id' => 'test-app', 'options' => ['cluster' => 'ap1', 'useTLS' => true]]]);
        Broadcast::purge('pusher');
        require base_path('routes/channels.php');
    }

    public function test_anonymous_clients_cannot_subscribe_to_ticket_chats(): void
    {
        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-ticket.1.public'])->assertUnauthorized();
    }

    public function test_owners_can_only_authorize_their_own_public_ticket_channel(): void
    {
        $this->configurePusher();
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $otherTicket = $this->ticket(UnitOwner::factory()->create());
        $this->signIn($owner);
        $channel = 'private-ticket.'.$ticket->id.'.public';

        $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $channel])
            ->assertOk()->assertExactJson(['auth' => 'test-key:'.hash_hmac('sha256', '123.456:'.$channel, 'test-secret')]);
        foreach (['private-ticket.'.$otherTicket->id.'.public', 'private-ticket.999.public', 'private-ticket.'.$ticket->id] as $forbiddenChannel) {
            $this->postJson('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => $forbiddenChannel])->assertForbidden();
        }
    }

    public function test_ticket_subscriptions_require_an_active_owner_and_privacy_acceptance(): void
    {
        $this->configurePusher();
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $this->signIn($owner, privacy: false);
        $payload = ['socket_id' => '123.456', 'channel_name' => 'private-ticket.'.$ticket->id.'.public'];

        $this->postJson('/broadcasting/auth', $payload)->assertRedirect('/privacy');
        $owner->forceFill(['status' => 'Inactive'])->save();
        $this->postJson('/broadcasting/auth', $payload)->assertRedirect('/login?expired=1');
    }

    public function test_reply_events_are_published_after_commit_with_saved_attachments_and_identifiers_only(): void
    {
        Storage::fake('local');
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $this->signIn($owner);
        $received = [];
        Event::listen(NewTicketReply::class, function (NewTicketReply $event) use (&$received): void {
            $received[] = ['payload' => $event->broadcastWith(), 'channels' => array_column($event->broadcastOn(), 'name'), 'attachments' => $event->reply->uploads()->count(), 'transaction_level' => DB::transactionLevel()];
        });
        DB::beginTransaction();

        $this->post('/tickets/'.$ticket->id.'/replies', ['content' => 'Private message', 'files' => [UploadedFile::fake()->create('photo.pdf', 20, 'application/pdf')]])->assertRedirect('/tickets/'.$ticket->id);
        $this->assertSame([], $received);
        DB::commit();

        $reply = $ticket->replies()->firstOrFail();
        $this->assertSame([['payload' => ['reply' => ['id' => $reply->id, 'ticket_id' => $ticket->id]], 'channels' => ['private-ticket.'.$ticket->id, 'private-ticket.'.$ticket->id.'.public'], 'attachments' => 1, 'transaction_level' => 0]], $received);
        Storage::disk('local')->assertExists($reply->uploads()->firstOrFail()->url);
    }

    public function test_rolled_back_replies_do_not_broadcast(): void
    {
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $received = [];
        Event::listen(NewTicketReply::class, function (NewTicketReply $event) use (&$received): void {
            $received[] = $event;
        });
        DB::beginTransaction();

        app(PortalTicketService::class)->reply($owner, $ticket, 'Rolled back reply', []);
        DB::rollBack();

        $this->assertSame([], $received);
        $this->assertDatabaseCount('ticket_replies', 0);
    }

    public function test_broadcast_failure_preserves_the_saved_message_and_attachments(): void
    {
        Storage::fake('local');
        Exceptions::fake();
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $this->signIn($owner);
        $broadcaster = \Mockery::mock(Broadcaster::class);
        $broadcaster->shouldReceive('broadcast')->once()->andThrow(new BroadcastException('Pusher unavailable'));
        Broadcast::extend('unavailable', fn () => $broadcaster);
        config(['broadcasting.default' => 'unavailable', 'broadcasting.connections.unavailable' => ['driver' => 'unavailable']]);

        $this->post('/tickets/'.$ticket->id.'/replies', ['content' => 'Keep this message', 'files' => [UploadedFile::fake()->create('photo.pdf', 20, 'application/pdf')]])->assertRedirect('/tickets/'.$ticket->id);

        $this->assertDatabaseHas('ticket_replies', ['ticket_id' => $ticket->id, 'content' => 'Keep this message']);
        Storage::disk('local')->assertExists($ticket->replies()->firstOrFail()->uploads()->firstOrFail()->url);
        Exceptions::assertReported(BroadcastException::class);
    }
}
