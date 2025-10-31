<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Http\Request;


class TicketController extends Controller
{
    public function store(Request $request)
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

    public function show($id)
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
}
