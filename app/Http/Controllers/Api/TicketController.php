<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;


class TicketController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string',
            'description' => 'required|string',
            'priority' => 'required|in:low,medium,high',
        ]);

        $ticket = Ticket::create([
            'user_id' => auth()->id(),
            'title' => $data['title'],
            'description' => $data['description'],
            'priority' => $data['priority'],
            'status' => 'open',
        ]);


        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'author_id' => auth()->id(),
            'type' => 'created',
            'payload' => [
                'title' => $ticket->title,
                'priority' => $ticket->priority,
                'author_id' => $ticket->user_id,
            ],
        ]);

        return response()->json($ticket, 201);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Ticket::query();
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($priority = $request->query('priority')) {
            $query->where('priority', $priority);
        }

        if ($assigned = $request->query('assigned')) {
            if ($assigned == 'me') {
                $query->where('assigned_to', auth()->id());
            } elseif ($assigned == 'unnassigned') {
                $query->where('assigned_to', null);
            }
        }

        if (auth()->user()->role === 'user') {
            $query->where('user_id', auth()->id());
        }
        return response()->json($query->paginate(10));
    }

    public function show($id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);

        if (auth()->user()->role === 'user' && $ticket->user_id !== auth()->id()) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $ticket = Ticket::with(['events' => function ($q) {
            $q->orderByDesc('created_at');
        }])->findOrFail($id);

        return response()->json($ticket);
    }

    public function assign(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);
        $this->authorizeRole(['admin', 'agent']);

        $agentId = $request->input('agent_id', auth()->id());
        $ticket->assigned_to = $agentId;
        $ticket->save();

        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'author_id' => auth()->id(),
            'type' => 'assigned',
            'payload' => [
                'assigned_agent_id' => $agentId,
                'assigned_by' => auth()->id(),
            ],
        ]);
        return response()->json($ticket);
    }

    public function status(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);
        $this->authorizeRole(['admin', 'agent']);

        $data = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed'
        ]);
        $oldStatus = $ticket->status;
        $ticket->status = $data['status'];
        $ticket->save();


        TicketEvent::create([
            'ticket_id' => $ticket->id,
            'author_id' => auth()->id(),
            'type' => 'status_changed',
            'payload' => [
                'old_status' => $oldStatus,
                'new_status' => $ticket->status,
            ],
        ]);
        return response()->json($ticket);
    }

    private function authorizeRole(array $roles): void
    {
        if (!in_array(auth()->user()->role, $roles)) {
            abort(403, 'Forbidden');
        }
    }

    public function comment(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);

        if (!in_array(auth()->user()->role, ['admin', 'agent'])
            && $ticket->user_id !== auth()->id()) {
            return response()->json(['error' => 'Forbidden'], 403);
        }
        $data = $request->validate([
            'text' => 'required|string',
        ]);

        $event = TicketEvent::create([
            'ticket_id' => $ticket->id,
            'author_id' => auth()->id(),
            'type' => 'comment',
            'payload' => [
                'text' => $data['text'],
                'author_id' => auth()->id(),
            ],
        ]);
        $ticket->load(['events' => fn($q) => $q->orderByDesc('created_at')]);
        return response()->json($ticket);
    }
}
