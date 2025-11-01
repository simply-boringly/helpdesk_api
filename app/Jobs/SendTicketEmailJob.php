<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendTicketEmailJob implements ShouldQueue
{
    use Queueable;

    public int $ticketId;

    public string $eventType;

    public function __construct(int $ticketId, string $eventType)
    {
        $this->ticketId = $ticketId;
        $this->eventType = $eventType;
    }

    public function handle(): void
    {
        DB::table('outbox_emails')->insert([
            'ticket_id' => $this->ticketId,
            'event_type' => $this->eventType,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
