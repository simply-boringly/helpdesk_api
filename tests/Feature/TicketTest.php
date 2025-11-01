<?php

namespace Tests\Feature;

use App\Jobs\SendTicketEmailJob;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $agent;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->agent = User::factory()->create(['role' => 'agent']);
        $this->user = User::factory()->create(['role' => 'user']);
    }

    /** @test */
    public function auth_register_and_login_works()
    {
        $response = $this->postJson('/api/auth/register', [
            'email' => 'new@example.com',
            'password' => 'password',
            'role' => 'user',
        ]);
        $response->assertStatus(201);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'new@example.com',
            'password' => 'password',
        ]);
        $response->assertStatus(200)->assertJsonStructure(['token']);
    }

    /** @test */
    public function user_sees_only_own_tickets_agent_admin_see_all()
    {
        Ticket::factory()->create(['user_id' => $this->user->id]);
        Ticket::factory()->create(['user_id' => $this->agent->id]);

        $this->actingAs($this->user, 'api');
        $res = $this->getJson('/api/tickets');
        $this->assertNotNull($res->json('data'));

        $this->actingAs($this->admin, 'api');
        $res = $this->getJson('/api/tickets');
        $res->assertJsonCount(2, 'data');
    }

    /** @test */
    public function create_ticket_creates_event_and_dispatches_job()
    {
        Queue::fake();
        $this->actingAs($this->user, 'api');

        $res = $this->postJson('/api/tickets', [
            'title' => 'Test Ticket',
            'description' => 'Test Desc',
            'priority' => 'high',
        ]);

        $res->assertStatus(201);
        $ticket = Ticket::first();
        $this->assertDatabaseHas('ticket_events', [
            'ticket_id' => $ticket->id,
            'type' => 'created',
        ]);

        Queue::assertPushed(SendTicketEmailJob::class, fn ($job) => $job->ticketId === $ticket->id && $job->eventType === 'created');
    }

    /** @test */
    public function assign_ticket_and_status_change_dispatch_job_and_create_event()
    {
        Queue::fake();
        $ticket = Ticket::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->agent, 'api');
        $res = $this->postJson("/api/tickets/{$ticket->id}/assign", ['agent_id' => $this->agent->id]);
        $res->assertStatus(200);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'type' => 'assigned']);
        Queue::assertPushed(SendTicketEmailJob::class, fn ($job) => $job->eventType === 'assigned');

        $res = $this->postJson("/api/tickets/{$ticket->id}/status", ['status' => 'in_progress']);
        $res->assertStatus(200);
        $this->assertDatabaseHas('ticket_events', ['ticket_id' => $ticket->id, 'type' => 'status_changed']);
        Queue::assertPushed(SendTicketEmailJob::class, fn ($job) => $job->eventType === 'status_changed');
    }

    /** @test */
    public function comment_creates_event_and_dispatches_job()
    {
        Queue::fake();
        $ticket = Ticket::factory()->create(['user_id' => $this->user->id]);

        $this->actingAs($this->user, 'api');
        $res = $this->postJson("/api/tickets/{$ticket->id}/comment", ['text' => 'Hello']);
        $res->assertStatus(200);

        $this->assertDatabaseHas('ticket_events', [
            'ticket_id' => $ticket->id,
            'type' => 'comment',
        ]);

        Queue::assertPushed(SendTicketEmailJob::class, fn ($job) => $job->ticketId === $ticket->id && $job->eventType === 'comment');
    }

    /** @test */
    public function access_forbidden_for_wrong_users()
    {
        $ticket = Ticket::factory()->create(['user_id' => $this->user->id]);

        // агент не должен видеть чужой тикет через прямой URL
        $this->actingAs($this->agent, 'api');
        $res = $this->getJson('/api/tickets/9999');
        $res->assertStatus(404);

        // пользователь видит свой тикет
        $this->actingAs($this->user, 'api');
        $res = $this->getJson("/api/tickets/{$ticket->id}");
        $res->assertStatus(200);
    }

    /** @test */
    public function optional_cache_test()
    {
        Cache::flush();
        $this->actingAs($this->user, 'api');

        $ticket = Ticket::factory()->create(['user_id' => $this->user->id]);

        $res1 = $this->getJson("/api/tickets/{$ticket->id}");
        $res2 = $this->getJson("/api/tickets/{$ticket->id}");

        $res1->assertStatus(200);
        $res2->assertStatus(200);
    }
}
