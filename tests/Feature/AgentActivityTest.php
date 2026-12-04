<?php

namespace Tests\Feature;

use App\Models\ChatCommand;
use App\Models\ExecutionMessage;
use App\Models\ExecutionRun;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Story;
use App\Models\User;
use App\Support\Agents\AgentActivityLog;
use App\Support\Chat\SprintChat;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_cards_route_po_chat_through_scrum_master_and_keep_activity_links(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);
        $owner = User::factory()->create();

        $response = $this->actingAs($owner)->get('/agents')->assertOk();
        $response->assertSee('href="/chat"', false)->assertSee('Chat dengan Scrum Master');

        foreach (['backend-developer', 'frontend-developer', 'qa-engineer'] as $slug) {
            $response->assertDontSee('href="/agents/'.$slug.'/chat"', false)
                ->assertSee('Dipanggil melalui Scrum Master');
        }

        foreach (['scrum-master', 'backend-developer', 'frontend-developer', 'qa-engineer'] as $slug) {
            $response->assertSee('href="/agents/'.$slug.'/activity"', false)
                ->assertSee('Log activity');
        }
    }

    public function test_activity_page_shows_only_the_agents_tasks_with_date_and_time(): void
    {
        $owner = User::factory()->create();
        $project = Project::query()->create([
            'name' => 'Demo project',
            'project_type' => 'NEW_PROJECT',
            'stack' => 'Laravel',
            'status' => 'SETUP_REQUIRED',
        ]);
        $story = $project->stories()->create([
            'title' => 'Secure access',
            'description' => 'Keep workspace access safe.',
            'acceptance_criteria' => 'Guests cannot view protected pages.',
            'priority' => 1,
            'scope_status' => 'NEEDS_REFINEMENT',
            'revision' => 1,
        ]);
        $timestamp = Carbon::create(2026, 10, 7, 9, 5, 0);

        $backendTask = $story->tasks()->create([
            'created_by' => $owner->id,
            'title' => 'Implement login throttling',
            'description' => 'Limit repeated failed authentication attempts.',
            'assignee_profile' => 'backend-developer',
            'status' => 'BACKLOG',
            'story_revision' => 1,
            'revision' => 1,
        ]);
        $backendTask->forceFill(['created_at' => $timestamp, 'updated_at' => $timestamp])->save();

        $frontendTask = $story->tasks()->create([
            'created_by' => $owner->id,
            'title' => 'Build login form',
            'description' => 'Show validation feedback.',
            'assignee_profile' => 'frontend-developer',
            'status' => 'BACKLOG',
            'story_revision' => 1,
            'revision' => 1,
        ]);
        $frontendTask->forceFill(['created_at' => $timestamp->copy()->subDay(), 'updated_at' => $timestamp->copy()->subDay()])->save();

        $this->actingAs($owner)
            ->get('/agents/backend-developer/activity')
            ->assertOk()
            ->assertSee('Isi log')
            ->assertSee('Tanggal')
            ->assertSee('Jam (WIB)')
            ->assertSee('Implement login throttling')
            ->assertSee('07/10/2026')
            ->assertSee('16:05') // 09:05 UTC ditampilkan sebagai WIB
            ->assertDontSee('Build login form');

        $this->actingAs($owner)
            ->get('/agents/qa-engineer/activity')
            ->assertOk()
            ->assertSee('Belum ada aktivitas yang tercatat');
    }

    public function test_unknown_agent_activity_page_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/agents/not-an-agent/activity')
            ->assertNotFound();
    }

    /** @return array{owner: User, run: ExecutionRun, story: Story} */
    private function executionWithMessages(): array
    {
        $owner = User::factory()->create();
        $project = Project::query()->create(['name' => 'SIPUA', 'project_type' => 'NEW_PROJECT', 'stack' => 'Laravel', 'status' => 'BASELINE_READY']);
        $sprint = Sprint::create(['backlog_id' => $project->backlog()->firstOrCreate([], ['name' => 'B'])->id, 'project_id' => $project->id, 'name' => 'Sprint 1', 'status' => 'ACTIVE', 'revision' => 1]);
        $story = Story::create(['project_id' => $project->id, 'title' => 'Rekap pagu', 'origin' => 'CHAT']);
        $run = ExecutionRun::query()->create(['story_id' => $story->id, 'requested_by' => $owner->id, 'status' => 'EXECUTING', 'mode' => 'worktree']);
        ChatCommand::query()->create(['user_id' => $owner->id, 'chat_conversation_id' => SprintChat::conversation($owner, $sprint)->id, 'sprint_id' => $sprint->id, 'project_id' => $project->id, 'story_id' => $story->id, 'command' => 'buat rekap pagu', 'title' => 'Rekap pagu per unit', 'phase' => ChatCommand::CONFIRMED]);

        $sent = ExecutionMessage::query()->create(['execution_run_id' => $run->id, 'sender_slug' => 'scrum-master', 'recipient_slug' => 'backend-developer', 'content' => 'Task #9 dikirim ke developer AI.']);
        $sent->forceFill(['created_at' => Carbon::create(2026, 12, 1, 2, 30, 0)])->save();
        $old = ExecutionMessage::query()->create(['execution_run_id' => $run->id, 'sender_slug' => 'scrum-master', 'recipient_slug' => 'team', 'content' => 'Story dibagi menjadi 2 task.']);
        $old->forceFill(['created_at' => Carbon::create(2026, 11, 1, 2, 30, 0)])->save();
        ExecutionMessage::query()->create(['execution_run_id' => $run->id, 'sender_slug' => 'backend-developer', 'recipient_slug' => 'qa-engineer', 'content' => 'Developer AI selesai: 1 file.']);

        return ['owner' => $owner, 'run' => $run, 'story' => $story];
    }

    public function test_scrum_master_activity_shows_the_commands_it_shaped_and_the_messages_it_sent(): void
    {
        ['owner' => $owner] = $this->executionWithMessages();

        $this->actingAs($owner)->get('/agents/scrum-master/activity')
            ->assertOk()
            ->assertSee('Task #9 dikirim ke developer AI.')
            ->assertSee('Backend Developer')
            ->assertSee('Story dibagi menjadi 2 task.')
            ->assertSee('Merumuskan perintah PO: Rekap pagu per unit (dikonfirmasi PO)')
            ->assertSee('SIPUA')
            ->assertSee('01/12/2026')
            ->assertSee('09:30') // 02:30 UTC = 09:30 WIB
            ->assertDontSee('Developer AI selesai: 1 file.')
            ->assertDontSee('Belum ada aktivitas yang tercatat');

        $this->actingAs($owner)->get('/agents/backend-developer/activity')
            ->assertOk()->assertSee('Developer AI selesai: 1 file.')->assertDontSee('Task #9 dikirim ke developer AI.');
    }

    public function test_activity_can_be_limited_to_a_date_range(): void
    {
        ['owner' => $owner] = $this->executionWithMessages();

        $this->actingAs($owner)->get('/agents/scrum-master/activity?dari=2026-11-15&sampai=2026-12-02')
            ->assertOk()
            ->assertSee('Task #9 dikirim ke developer AI.')
            ->assertDontSee('Story dibagi menjadi 2 task.')
            ->assertSee('href="/agents/scrum-master/activity/pdf?dari=2026-11-15&amp;sampai=2026-12-02"', false);

        $this->actingAs($owner)->get('/agents/scrum-master/activity?dari=bukan-tanggal')->assertSessionHasErrors('dari');
    }

    public function test_agents_page_offers_pdf_export_per_agent_and_for_the_whole_team(): void
    {
        Http::fake(['*' => Http::response(['data' => []])]);

        $response = $this->actingAs(User::factory()->create())->get('/agents')->assertOk();

        $response->assertSee('href="/agents/semua/activity/pdf"', false)->assertSee('Export semua log (PDF)');
        foreach (['scrum-master', 'backend-developer', 'frontend-developer', 'qa-engineer'] as $slug) {
            $response->assertSee('href="/agents/'.$slug.'/activity/pdf"', false);
        }
    }

    public function test_activity_log_downloads_as_a_pdf_for_one_agent_or_the_whole_team(): void
    {
        ['owner' => $owner] = $this->executionWithMessages();

        $single = $this->actingAs($owner)->get('/agents/scrum-master/activity/pdf')->assertOk();
        $this->assertSame('application/pdf', $single->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=log-aktivitas-scrum-master-', (string) $single->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $single->getContent());

        $team = $this->actingAs($owner)->get('/agents/semua/activity/pdf?dari=2026-12-01')->assertOk();
        $this->assertStringContainsString('log-aktivitas-tim-agent-20261201-', (string) $team->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $team->getContent());

        $this->actingAs($owner)->get('/agents/bukan-agent/activity/pdf')->assertNotFound();
        auth()->logout();
        $this->get('/agents/semua/activity/pdf')->assertRedirect();
    }

    public function test_pdf_lists_the_scrum_master_entries_readably(): void
    {
        ['owner' => $owner] = $this->executionWithMessages();
        $this->actingAs($owner);

        $html = view('workspace.agent-activity-pdf', [
            'title' => 'Log Aktivitas Scrum Master',
            'sections' => collect([[
                'agent' => config('agents.profiles')[0],
                'entries' => app(AgentActivityLog::class)->entries(config('agents.profiles')[0]),
                'truncated' => false,
                'estimations' => collect(),
            ]]),
            'from' => null, 'to' => null, 'generatedAt' => now(), 'generatedBy' => $owner->name, 'log' => null,
        ])->render();

        $this->assertStringContainsString('Task #9 dikirim ke developer AI.', $html);
        $this->assertStringContainsString('Semua waktu', $html);
        $this->assertStringContainsString('<th class="kepada">Kepada</th>', $html);
    }
}
