<?php

namespace App\Services;

use App\Jobs\SendTicketEmailJob;
use App\Models\Ticket;
use App\Models\TicketEvent;
use Illuminate\Support\Facades\DB;

class TicketService
{
    public function create(array $data, int $userId): Ticket
    {
        return DB::transaction(function () use ($data, $userId) {
            $ticket = Ticket::create([
                'user_id' => $userId,
                'title' => $data['title'],
                'description' => $data['description'],
                'priority' => $data['priority'],
                'status' => 'open',
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'author_id' => $userId,
                'type' => 'created',
                'payload' => [
                    'title' => $ticket->title,
                    'priority' => $ticket->priority,
                    'author_id' => $userId,
                ],
            ]);
            SendTicketEmailJob::dispatch($ticket->id, 'created');

            return $ticket;
        });
    }

    public function assign(Ticket $ticket, int $agentId, int $authorId): Ticket
    {
        return DB::transaction(function () use ($ticket, $agentId, $authorId) {
            $ticket->update(['assigned_to' => $agentId]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'author_id' => $authorId,
                'type' => 'assigned',
                'payload' => [
                    'assigned_agent_id' => $agentId,
                    'assigned_by' => $authorId,
                ],
            ]);
            SendTicketEmailJob::dispatch($ticket->id, 'assigned');

            return $ticket;
        });
    }

    public function changeStatus(Ticket $ticket, string $status, int $authorId): Ticket
    {
        return DB::transaction(function () use ($ticket, $status, $authorId) {
            $oldStatus = $ticket->status;
            $ticket->update(['status' => $status]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'author_id' => $authorId,
                'type' => 'status_changed',
                'payload' => [
                    'old_status' => $oldStatus,
                    'new_status' => $status,
                ],
            ]);
            SendTicketEmailJob::dispatch($ticket->id, 'status_changed');

            return $ticket;
        });
    }

    public function comment(Ticket $ticket, string $text, int $authorId)
    {
        SendTicketEmailJob::dispatch($ticket->id, 'comment');

        return TicketEvent::create([
            'ticket_id' => $ticket->id,
            'author_id' => $authorId,
            'type' => 'comment',
            'payload' => [
                'text' => $text,
                'author_id' => $authorId,
            ],
        ]);
    }
}
