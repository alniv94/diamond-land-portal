<?php

namespace App\Services;

use App\Events\NewTicketReply;
use App\Models\PriorityStatus;
use App\Models\StaffMember;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketService;
use App\Models\TicketStatus;
use App\Models\UnitOwner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PortalTicketService
{
    public function __construct(private PortalFiles $files) {}

    /** @param array<string, mixed> $data
     * @param array<int, UploadedFile> $files */
    public function create(UnitOwner $owner, array $data, array $files): Ticket
    {
        $status = TicketStatus::query()->where('name', config('owner-portal.open_ticket_status'))->first();
        $priority = PriorityStatus::query()->where('name', config('owner-portal.default_priority'))->first();
        if (! $status || ! $priority) {
            throw ValidationException::withMessages(['subject' => 'Management must configure the Open ticket status and default priority before tickets can be submitted.']);
        }
        $service = isset($data['ticket_service_id'])
            ? TicketService::find($data['ticket_service_id'])
            : TicketService::query()->where('name', config('owner-portal.default_ticket_service'))->first();
        if (! $service) {
            throw ValidationException::withMessages(['ticket_service_id' => 'Management must configure the General Inquiry service before general requests can be submitted.']);
        }
        $uploads = [];
        try {
            return DB::transaction(function () use ($owner, $data, $files, $service, $status, $priority, &$uploads): Ticket {
                $ticket = Ticket::create(['subject' => $data['subject'], 'description' => $data['description'], 'unit_id' => $data['unit_id'], 'client_type' => UnitOwner::class, 'client_id' => $owner->id, 'category_id' => $data['category_id'], 'ticket_service_id' => $service?->id, 'ticket_status_id' => $status->id, 'priority_status_id' => $priority->id, 'requires_scheduling' => (bool) $service?->requires_scheduling, 'scheduling_status' => $service?->requires_scheduling ? 'pending' : 'not_required', 'due_date' => now()->addHours((int) $priority->hours)]);
                $reply = $ticket->replies()->create(['content' => $ticket->description, 'author_type' => UnitOwner::class, 'author_id' => $owner->id, 'is_internal' => false]);
                $uploads = $this->files->store($reply, $files);
                NewTicketReply::dispatch($reply);
                $propertyId = $ticket->unit?->tower?->property_id;
                StaffMember::query()->where('property_id', $propertyId)->where('status', 'Active')->select('id')->chunkById(100, function ($staff) use ($ticket, $owner): void {
                    $rows = $staff->map(fn ($user): array => ['id' => (string) Str::uuid(), 'type' => 'App\\Notifications\\NewTicketNotification', 'notifiable_type' => 'App\\Models\\User', 'notifiable_id' => $user->id, 'data' => json_encode(['ticket_id' => $ticket->id, 'header' => 'New Ticket Created', 'content' => $ticket->subject, 'created_by' => $owner->display_name], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()])->all();
                    DB::table('notifications')->insert($rows);
                });

                return $ticket;
            });
        } catch (Throwable $exception) {
            $this->files->discard($uploads);
            throw $exception;
        }
    }

    /** @param array<int, UploadedFile> $files */
    public function reply(UnitOwner $owner, Ticket $ticket, string $content, array $files): TicketReply
    {
        $uploads = [];
        try {
            return DB::transaction(function () use ($owner, $ticket, $content, $files, &$uploads): TicketReply {
                $locked = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();
                if ($locked->isClosed()) {
                    throw ValidationException::withMessages(['content' => 'This ticket is closed and cannot receive replies.']);
                }
                $reply = $locked->replies()->create(['content' => $content, 'is_internal' => false, 'author_type' => UnitOwner::class, 'author_id' => $owner->id]);
                $uploads = $this->files->store($reply, $files);
                $locked->touch();
                NewTicketReply::dispatch($reply);

                return $reply->load('uploads');
            });
        } catch (Throwable $exception) {
            $this->files->discard($uploads);
            throw $exception;
        }
    }
}
