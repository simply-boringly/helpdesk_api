<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Services\TicketService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;


class  TicketController extends Controller
{
    public function __construct(private TicketService $ticketService){}
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string',
            'description' => 'required|string',
            'priority' => 'required|in:low,medium,high',
        ]);

        $ticket = $this->ticketService->create($data, auth()->id());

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
        $page = $request->query('page', 1);
        $filtersHash = md5(json_encode($request->query(['status', 'priority', 'assigned'])));
        $scope = auth()->user()->role === 'user' ? 'user:'.auth()->id() : 'all';
        $cacheKey= "tickets:list:$scope:$filtersHash:$page";
        $tickets = Cache::remember($cacheKey,60, function () use ($query) {
            return $query->paginate(10);
        });
        return response()->json($tickets, 200);
    }

    public function show($id): JsonResponse
    {
        $cacheKey = "ticket:$id";
        $ticket = Cache::remember($cacheKey, 60, function () use ($id) {
            return Ticket::with(['events' => fn($q) => $q->orderByDesc('created_at')])->findOrFail($id);
        });

        if (auth()->user()->role === 'user' && $ticket->user_id !== auth()->id()) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        return response()->json($ticket);

    }

    public function assign(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);
        $this->authorizeRole(['admin', 'agent']);
        $data = $request->validate([
            'agent_id' => 'nullable|exists:users,id',
        ]);
        $ticket = $this->ticketService->assign($ticket, $data['agent_id'] ?? auth()->id(), auth()->id());
        Cache::forget("ticket:{$ticket->id}");
        Cache::increment('tickets_version');
        return response()->json($ticket);

    }

    public function changeStatus(Request $request, $id): JsonResponse
    {
        $ticket = Ticket::findOrFail($id);
        $this->authorizeRole(['admin', 'agent']);
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,resolved,closed'
        ]);
        $ticket = $this->ticketService->changeStatus($ticket, $data['status'], auth()->id());
        Cache::forget("ticket:{$ticket->id}");
        Cache::increment('tickets_version');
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

        $this->ticketService->comment($ticket, $data['text'], auth()->id());

        $ticket = $ticket->fresh()->load(['events' => fn($q) => $q->orderByDesc('created_at')]);
        Cache::forget("ticket:{$ticket->id}");
        Cache::increment('tickets_version');
        return response()->json($ticket);


    }
}
