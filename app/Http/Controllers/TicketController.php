<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReplyRequest;
use App\Http\Requests\StoreTicketRequest;
use App\Models\Category;
use App\Models\Ticket;
use App\Models\TicketReply;
use App\Models\TicketService;
use App\Models\TicketStatus;
use App\Services\OwnerAccess;
use App\Services\PortalData;
use App\Services\PortalTicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TicketController extends Controller
{
    private const RELATIONS = ['unit', 'category', 'ticketService', 'ticketStatus', 'priorityStatus', 'assignedTo'];

    public function __construct(private OwnerAccess $access, private PortalData $data) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate(['unit_id' => ['nullable', 'integer'], 'status_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);
        $query = $this->access->tickets($request->user())->with(self::RELATIONS);
        if (! empty($filters['unit_id'])) {
            $query->where('unit_id', $filters['unit_id']);
        }
        if (! empty($filters['status_id'])) {
            $query->where('ticket_status_id', $filters['status_id']);
        }
        if (! empty($filters['q'])) {
            $query->where('subject', 'like', '%'.$filters['q'].'%');
        }

        return Inertia::render('portal', ['screen' => 'tickets', 'data' => ['tickets' => $query->latest('updated_at')->latest('id')->paginate(25)->withQueryString()->through(fn ($t) => $this->data->ticket($t)), 'units' => $this->access->units($request->user())->orderBy('name')->get(['id', 'name']), 'statuses' => TicketStatus::orderBy('name')->get(['id', 'name']), 'filters' => $filters]]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('portal', ['screen' => 'ticket-create', 'data' => ['units' => $this->access->units($request->user())->orderBy('name')->get(['id', 'name']), 'categories' => Category::orderBy('name')->get(['id', 'name']), 'services' => TicketService::orderBy('name')->get(['id', 'name', 'requires_scheduling'])]]);
    }

    public function store(StoreTicketRequest $request, PortalTicketService $tickets): RedirectResponse
    {
        $ticket = $tickets->create($request->user(), $request->safe()->except('files'), $request->file('files', []));

        return redirect()->route('tickets.show', $ticket)->with('status', 'Your request has been sent to management.');
    }

    public function show(Request $request, Ticket $ticket): Response
    {
        Gate::authorize('view', $ticket);
        $ticket->load(self::RELATIONS);
        $query = $ticket->replies()->where('is_internal', false);
        $page = $request->has('page') ? null : max(1, (int) ceil((clone $query)->count() / 25));
        $replies = $query->with('uploads')->oldest('id')->paginate(25, ['*'], 'page', $page)
            ->through(fn (TicketReply $reply): array => $this->data->reply($reply));

        return Inertia::render('portal', ['screen' => 'ticket', 'data' => ['ticket' => $this->data->ticket($ticket), 'replies' => $replies, 'uploads' => $ticket->uploads()->get()->map(fn ($u) => $this->data->upload($u))]]);
    }

    public function replies(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);
        $validated = $request->validate(['after_id' => ['required', 'integer', 'min:0']]);
        $replies = $ticket->replies()->where('is_internal', false)->where('id', '>', $validated['after_id'])
            ->with('uploads')->oldest('id')->limit(101)->get();

        return response()->json([
            'ticket' => $this->data->ticket($ticket->load(self::RELATIONS)),
            'replies' => $replies->take(100)->map(fn (TicketReply $reply): array => $this->data->reply($reply))->values(),
            'has_more' => $replies->count() > 100,
        ]);
    }

    public function reply(StoreReplyRequest $request, Ticket $ticket, PortalTicketService $tickets): JsonResponse|RedirectResponse
    {
        Gate::authorize('reply', $ticket);
        $reply = $tickets->reply($request->user(), $ticket, $request->validated('content'), $request->file('files', []));

        if ($request->expectsJson()) {
            return response()->json(['reply' => $this->data->reply($reply)], 201);
        }

        return redirect()->route('tickets.show', $ticket);
    }
}
