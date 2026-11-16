<?php

namespace Tests\Feature;

use App\Events\NewTicketReply;
use App\Models\Category;
use App\Models\PriorityStatus;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketService;
use App\Models\TicketStatus;
use App\Models\UnitOwner;
use App\Models\Upload;
use Database\Factories\UnitFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OwnerTicketTest extends TestCase
{
    private function ticket(UnitOwner $owner): Ticket
    {
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $status = $this->record(TicketStatus::class, ['name' => 'Open']);

        return Ticket::create(['subject' => 'My service request', 'description' => 'Public request', 'client_type' => UnitOwner::class, 'client_id' => $owner->id, 'unit_id' => $unit->id, 'ticket_status_id' => $status->id]);
    }

    public function test_ticket_thread_and_html_exclude_internal_notes_and_internal_attachments(): void
    {
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $ticket->replies()->create(['content' => 'Visible message', 'is_internal' => false, 'author_type' => UnitOwner::class, 'author_id' => $owner->id]);
        $internal = TicketReply::withoutGlobalScope('public')->create(['ticket_id' => $ticket->id, 'content' => 'INTERNAL-STAFF-SECRET', 'is_internal' => true, 'author_type' => 'App\\Models\\User', 'author_id' => 1]);
        $upload = $internal->uploads()->create(['file_name' => 'secret.pdf', 'url' => 'owner-portal/secret.pdf', 'file_extension' => 'application/pdf']);
        $this->signIn($owner);
        $this->get('/tickets/'.$ticket->id)->assertOk()->assertDontSee('INTERNAL-STAFF-SECRET')->assertDontSee('secret.pdf')->assertInertia(fn (Assert $p) => $p->has('data.replies.data', 1)->where('data.replies.data.0.content', 'Visible message'));
        $this->get('/uploads/'.$upload->id)->assertForbidden();
    }

    public function test_cross_owner_ticket_access_and_replies_are_denied(): void
    {
        $owner = UnitOwner::factory()->create();
        $other = UnitOwner::factory()->create();
        $ticket = $this->ticket($other);
        $this->signIn($owner);
        $this->get('/tickets/'.$ticket->id)->assertForbidden();
        $this->getJson('/tickets/'.$ticket->id.'/replies?after_id=0')->assertForbidden();
        $this->postJson('/tickets/'.$ticket->id.'/replies', ['content' => 'Unauthorized'])->assertForbidden();
        $this->assertDatabaseCount('ticket_replies', 0);
    }

    public function test_conversation_opens_at_the_latest_page_in_chronological_order(): void
    {
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        foreach (range(1, 30) as $number) {
            $ticket->replies()->create(['content' => 'Message '.$number, 'is_internal' => false, 'author_type' => UnitOwner::class, 'author_id' => $owner->id]);
        }
        TicketReply::withoutGlobalScope('public')->create(['ticket_id' => $ticket->id, 'content' => 'Internal note', 'is_internal' => true, 'author_type' => 'App\\Models\\User', 'author_id' => 1]);
        $this->signIn($owner);

        $this->get('/tickets/'.$ticket->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('data.replies.current_page', 2)
            ->where('data.replies.total', 30)
            ->has('data.replies.data', 5)
            ->where('data.replies.data.0.content', 'Message 26')
            ->where('data.replies.data.4.content', 'Message 30')
            ->where('data.replies.next_page_url', null));

        $this->get('/tickets/'.$ticket->id.'?page=1')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('data.replies.current_page', 1)
            ->has('data.replies.data', 25)
            ->where('data.replies.data.0.content', 'Message 1')
            ->where('data.replies.data.24.content', 'Message 25'));

        $this->from('/tickets/'.$ticket->id.'?page=1')
            ->post('/tickets/'.$ticket->id.'/replies', ['content' => 'Newest reply'])
            ->assertRedirect('/tickets/'.$ticket->id);

        $this->get('/tickets/'.$ticket->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('data.replies.current_page', 2)
            ->where('data.replies.data.5.content', 'Newest reply'));
    }

    public function test_create_ticket_matches_admin_morph_initial_reply_and_scheduling_and_rejects_spoofed_identity(): void
    {
        Storage::fake('local');
        $owner = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $other = UnitOwner::factory()->create();
        $foreign = UnitFactory::new()->ownedBy($other)->create();
        $category = $this->record(Category::class, ['name' => 'Maintenance']);
        $this->record(TicketStatus::class, ['name' => 'Open']);
        $this->record(PriorityStatus::class, ['name' => 'Medium', 'hours' => 48]);
        $service = $this->record(TicketService::class, ['name' => 'Repair', 'requires_scheduling' => true]);
        $this->signIn($owner);
        $payload = ['unit_id' => $unit->id, 'category_id' => $category->id, 'ticket_service_id' => $service->id, 'subject' => 'Repair needed', 'description' => 'Please help'];
        $this->postJson('/tickets', array_merge($payload, ['unit_id' => $foreign->id]))->assertUnprocessable()->assertJsonValidationErrors('unit_id');
        $this->postJson('/tickets', $payload + ['client_id' => $other->id])->assertUnprocessable()->assertJsonValidationErrors('client_id');
        Event::fake([NewTicketReply::class]);
        $this->post('/tickets', $payload + ['files' => [UploadedFile::fake()->create('photo.pdf', 20, 'application/pdf')]])->assertRedirect();
        $ticket = Ticket::firstOrFail();
        Event::assertDispatched(NewTicketReply::class, fn (NewTicketReply $event): bool => $event->reply->ticket_id === $ticket->id && $event->reply->uploads()->count() === 1);
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'client_type' => UnitOwner::class, 'client_id' => $owner->id, 'ticket_service_id' => $service->id, 'scheduling_status' => 'pending']);
        $this->assertDatabaseHas('ticket_replies', ['ticket_id' => $ticket->id, 'author_type' => UnitOwner::class, 'author_id' => $owner->id, 'content' => 'Please help', 'is_internal' => false]);
        $upload = Upload::firstOrFail();
        Storage::disk('local')->assertExists($upload->url);
        $this->get('/uploads/'.$upload->id)->assertOk();
        $this->assertDatabaseHas('audits', ['auditable_type' => Ticket::class, 'user_id' => $owner->id]);
    }

    public function test_owner_reply_is_public_and_closed_tickets_refuse_replies(): void
    {
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $this->signIn($owner);
        $this->postJson('/tickets/'.$ticket->id.'/replies', ['content' => 'Hello', 'is_internal' => true])->assertUnprocessable()->assertJsonValidationErrors('is_internal');
        $this->post('/tickets/'.$ticket->id.'/replies', ['content' => 'Please update'])->assertRedirect();
        $this->assertDatabaseHas('ticket_replies', ['ticket_id' => $ticket->id, 'is_internal' => false, 'author_id' => $owner->id]);
        $ticket->update(['closed_at' => now()]);
        $this->postJson('/tickets/'.$ticket->id.'/replies', ['content' => 'Reopen'])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->assertDatabaseCount('ticket_replies', 1);
    }

    #[DataProvider('terminalTicketStatuses')]
    public function test_terminal_ticket_statuses_disable_and_reject_owner_replies(string $statusName): void
    {
        Storage::fake('local');
        Event::fake([NewTicketReply::class]);
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $status = $this->record(TicketStatus::class, ['name' => $statusName]);
        $ticket->update(['ticket_status_id' => $status->id]);
        $this->signIn($owner);

        $this->get('/tickets/'.$ticket->id)->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('data.ticket.status', $statusName)
            ->where('data.ticket.can_reply', false));
        $this->getJson('/tickets/'.$ticket->id.'/replies?after_id=0')->assertOk()
            ->assertJsonPath('ticket.can_reply', false);
        $this->from('/tickets/'.$ticket->id)->post('/tickets/'.$ticket->id.'/replies', ['content' => 'Please reopen'])
            ->assertRedirect('/tickets/'.$ticket->id)->assertSessionHasErrors('content');
        $this->withHeader('Accept', 'application/json')->post('/tickets/'.$ticket->id.'/replies', [
            'content' => 'Please reopen', 'files' => [UploadedFile::fake()->create('attachment.pdf', 20, 'application/pdf')],
        ])->assertUnprocessable()->assertJsonValidationErrors('content');

        $this->assertDatabaseCount('ticket_replies', 0);
        $this->assertDatabaseCount('uploads', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        Event::assertNotDispatched(NewTicketReply::class);
    }

    public static function terminalTicketStatuses(): array
    {
        return [
            'resolved' => ['Resolved'],
            'resolve' => ['Resolve'],
            'closed' => ['Closed'],
            'cancelled' => ['Cancelled'],
            'resolved with whitespace' => [' resolved '],
            'closed with mixed casing and whitespace' => [' cLoSeD '],
        ];
    }

    public function test_ticket_create_reports_missing_management_configuration(): void
    {
        $owner = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $category = $this->record(Category::class, ['name' => 'Maintenance']);
        $this->signIn($owner);
        $this->postJson('/tickets', ['unit_id' => $unit->id, 'category_id' => $category->id, 'subject' => 'Help', 'description' => 'Please help'])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->assertDatabaseCount('tickets', 0);
    }

    #[DataProvider('emptyServiceInputs')]
    public function test_ticket_without_a_selected_service_saves_general_inquiry(array $serviceInput): void
    {
        $owner = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $category = $this->record(Category::class, ['name' => 'Data Privacy']);
        $this->record(TicketStatus::class, ['name' => 'Open']);
        $this->record(PriorityStatus::class, ['name' => 'Medium', 'hours' => 48]);
        $service = $this->record(TicketService::class, ['name' => 'General Inquiry', 'requires_scheduling' => false]);
        $this->signIn($owner);

        $this->post('/tickets', $serviceInput + ['unit_id' => $unit->id, 'category_id' => $category->id, 'subject' => 'Privacy question', 'description' => 'Please help'])->assertRedirect();

        $this->assertDatabaseHas('tickets', ['client_id' => $owner->id, 'ticket_service_id' => $service->id, 'requires_scheduling' => false, 'scheduling_status' => 'not_required']);
    }

    public static function emptyServiceInputs(): array
    {
        return [
            'omitted' => [[]],
            'blank form option' => [['ticket_service_id' => '']],
            'null' => [['ticket_service_id' => null]],
        ];
    }

    #[DataProvider('unavailableDefaultServices')]
    public function test_ticket_create_returns_422_when_general_inquiry_is_unavailable(array $serviceAttributes): void
    {
        $owner = UnitOwner::factory()->create();
        $unit = UnitFactory::new()->ownedBy($owner)->create();
        $category = $this->record(Category::class, ['name' => 'Data Privacy']);
        $this->record(TicketStatus::class, ['name' => 'Open']);
        $this->record(PriorityStatus::class, ['name' => 'Medium', 'hours' => 48]);
        $this->record(TicketService::class, $serviceAttributes);
        $this->signIn($owner);

        $this->postJson('/tickets', ['unit_id' => $unit->id, 'category_id' => $category->id, 'subject' => 'Help', 'description' => 'Please help'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ticket_service_id' => 'Management must configure the General Inquiry service before general requests can be submitted.']);

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('ticket_replies', 0);
    }

    public static function unavailableDefaultServices(): array
    {
        return [
            'missing' => [['name' => 'Other service']],
            'deleted' => [['name' => 'General Inquiry', 'deleted_at' => '2026-11-15 00:00:00']],
        ];
    }

    public function test_json_replies_return_the_saved_message_and_attachments_without_redirecting(): void
    {
        Storage::fake('local');
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $this->signIn($owner);

        $this->withHeader('Accept', 'application/json')->post('/tickets/'.$ticket->id.'/replies', [
            'content' => 'Owner response', 'files' => [UploadedFile::fake()->create('attachment.pdf', 20, 'application/pdf')],
        ])->assertCreated()
            ->assertJsonPath('reply.content', 'Owner response')
            ->assertJsonPath('reply.author', 'Unit owner')
            ->assertJsonPath('reply.uploads.0.file_name', 'attachment.pdf')
            ->assertJsonMissingPath('reply.author_id');

        $this->assertDatabaseHas('ticket_replies', ['ticket_id' => $ticket->id, 'content' => 'Owner response', 'is_internal' => false]);
        Storage::disk('local')->assertExists($ticket->replies()->firstOrFail()->uploads()->firstOrFail()->url);
    }

    public function test_live_reply_feed_returns_only_new_public_messages_and_private_download_links(): void
    {
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $old = $ticket->replies()->create(['content' => 'Old message', 'author_type' => UnitOwner::class, 'author_id' => $owner->id, 'is_internal' => false]);
        $public = $ticket->replies()->create(['content' => 'Management response', 'author_type' => 'App\\Models\\User', 'author_id' => 1, 'is_internal' => false]);
        $upload = $public->uploads()->create(['file_name' => 'notice.pdf', 'url' => 'owner-portal/notice.pdf', 'file_extension' => 'application/pdf']);
        TicketReply::withoutGlobalScope('public')->create(['ticket_id' => $ticket->id, 'content' => 'Internal secret', 'is_internal' => true]);
        $this->signIn($owner);

        $this->getJson('/tickets/'.$ticket->id.'/replies?after_id='.$old->id)->assertOk()
            ->assertJsonCount(1, 'replies')
            ->assertJsonPath('replies.0.id', $public->id)
            ->assertJsonPath('replies.0.author', 'Management')
            ->assertJsonPath('replies.0.uploads.0.download_url', route('uploads.show', $upload))
            ->assertJsonPath('ticket.id', $ticket->id)
            ->assertJsonPath('has_more', false)
            ->assertDontSee('Internal secret');
    }

    public function test_live_reply_feed_limits_each_batch_and_supports_catching_up_without_gaps(): void
    {
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        foreach (range(1, 102) as $number) {
            $ticket->replies()->create(['content' => 'Reply '.$number, 'is_internal' => false, 'author_type' => UnitOwner::class, 'author_id' => $owner->id]);
        }
        $this->signIn($owner);

        $first = $this->getJson('/tickets/'.$ticket->id.'/replies?after_id=0')->assertOk()
            ->assertJsonCount(100, 'replies')->assertJsonPath('has_more', true);
        $this->getJson('/tickets/'.$ticket->id.'/replies?after_id='.$first->json('replies.99.id'))->assertOk()
            ->assertJsonCount(2, 'replies')->assertJsonPath('replies.0.content', 'Reply 101')->assertJsonPath('has_more', false);
    }

    public function test_live_reply_feed_requires_authentication_and_a_valid_cursor(): void
    {
        $this->getJson('/tickets/1/replies?after_id=0')->assertUnauthorized();
        $owner = UnitOwner::factory()->create();
        $ticket = $this->ticket($owner);
        $this->signIn($owner);

        $this->getJson('/tickets/'.$ticket->id.'/replies?after_id=-1')->assertUnprocessable()->assertJsonValidationErrors('after_id');
    }
}
