<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TicketResource;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class TicketController extends Controller
{
    public function __construct(private TicketService $ticketService) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string',
            'description' => 'required|string',
            'priority' => 'required|in:low,medium,high',
        ]);

        $ticket = $this->ticketService->create($data, auth()->id());

        return (new TicketResource($ticket))
            ->response()
            ->setStatusCode(201);
    }


    public function index(Request $request)
    {
        $query = Ticket::query();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }

        if ($assigned = $request->query('assigned')) {
            if ($assigned === 'me') {
                $query->where('assigned_to', auth()->id());
            } elseif ($assigned === 'unassigned') {
                $query->whereNull('assigned_to');
            }
        }

        if (auth()->user()->role === 'user') {
            $query->where('user_id', auth()->id());
        }

        $tickets = $query->paginate(10);

        return TicketResource::collection($tickets);
    }


    public function show($id): JsonResponse
    {
        $cacheKey = "ticket:$id";

        $ticket = Cache::remember($cacheKey, 60, function () use ($id) {
            return Ticket::with(['events' => fn($q) => $q->orderByDesc('created_at')])
                ->findOrFail($id);
        });

        if (auth()->user()->role === 'user' && $ticket->user_id !== auth()->id()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        return (new TicketResource($ticket))->response();
    }


    public function assign(Request $request, $id): JsonResponse
    {
        $this->authorizeRole(['admin', 'agent']);

        $ticket = Ticket::findOrFail($id);
        $data = $request->validate([
            'agent_id' => 'nullable|exists:users,id',
        ]);

        $ticket = $this->ticketService->assign($ticket, $data['agent_id'] ?? auth()->id(), auth()->id());

        Cache::forget("ticket:{$ticket->id}");
        Cache::increment('tickets_version');

        return (new TicketResource($ticket))->response();
    }


    public function changeStatus(Request $request, $id): JsonResponse
    {
        $this->authorizeRole(['admin', 'agent']);

        $ticket = Ticket::findOrFail($id);
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed',
        ]);

        $ticket = $this->ticketService->changeStatus($ticket, $data['status'], auth()->id());

        Cache::forget("ticket:{$ticket->id}");
        Cache::increment('tickets_version');

        return (new TicketResource($ticket))->response();
    }


    public function comment(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);

        if (! in_array(auth()->user()->role, ['admin', 'agent'])
            && $ticket->user_id !== auth()->id()) {
            return response()->json(['message' => 'Forbidden'], 403);
        }

        $data = $request->validate([
            'text' => 'required|string',
        ]);

        $this->ticketService->comment($ticket, $data['text'], auth()->id());

        $ticket = $ticket->fresh()->load(['events' => fn($q) => $q->orderByDesc('created_at')]);

        Cache::forget("ticket:{$ticket->id}");
        Cache::increment('tickets_version');

        return (new TicketResource($ticket))->response();
    }


    private function authorizeRole(array $roles): void
    {
        if (! in_array(auth()->user()->role, $roles, true)) {
            abort(403, 'Forbidden');
        }
    }
}
