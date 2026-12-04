<?php

namespace App\Support\Agents;

use App\Models\ChatCommand;
use App\Models\ExecutionMessage;
use App\Models\Story;
use App\Models\StoryEstimationAgentRun;
use App\Models\Task;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Log aktivitas satu agent, dikumpulkan dari jejak kerja yang benar-benar tercatat.
 *
 * - Pesan eksekusi yang dikirim agent itu (Scrum Master membagi dan mengirim task,
 *   developer melapor selesai, QA mereview). Ini sumber utama untuk semua agent.
 * - Perintah PO yang dirumuskan Scrum Master di chat sprint.
 * - Task lama yang ditugaskan ke profil agent (tabel tasks).
 *
 * Estimasi User Story ditampilkan terpisah lewat estimations().
 */
class AgentActivityLog
{
    /** Jatah baris aktivitas dalam satu file PDF (dibagi ke tiap agent) agar cepat dibuat. */
    public const PDF_LIMIT = 400;

    /** Waktu log ditampilkan dalam WIB; database menyimpan UTC. */
    public const ZONE = 'Asia/Jakarta';

    private const PHASES = [
        ChatCommand::CONFIRMED => 'dikonfirmasi PO',
        'AWAITING_CONFIRMATION' => 'menunggu konfirmasi PO',
        'CANCELLED' => 'dibatalkan',
        ChatCommand::STOPPED => 'dihentikan PO',
    ];

    /** @return array<string, mixed>|null */
    public function agent(string $slug): ?array
    {
        return collect(config('agents.profiles'))->firstWhere('slug', $slug);
    }

    /**
     * @param  array<string, mixed>  $agent
     * @return Collection<int, array{at: CarbonInterface, kind: string, text: string, context: ?string, recipient: ?string}>
     */
    public function entries(array $agent, ?CarbonInterface $from = null, ?CarbonInterface $to = null, ?int $limit = null): Collection
    {
        $entries = $this->messages($agent, $from, $to, $limit)
            ->concat($agent['slug'] === 'scrum-master' ? $this->commands($from, $to, $limit) : [])
            ->concat($this->tasks($agent, $from, $to, $limit))
            ->sortByDesc(fn (array $entry) => $entry['at']->getTimestamp())
            ->values();

        return $limit ? $entries->take($limit)->values() : $entries;
    }

    /** @return Collection<int, StoryEstimationAgentRun> */
    public function estimations(array $agent, ?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        if (! Schema::hasTable('story_estimation_agent_runs')) {
            return collect();
        }

        return $this->between(StoryEstimationAgentRun::query(), $from, $to)
            ->with(['estimationRun.story.project'])
            ->where('profile_slug', $agent['slug'])
            ->latest('created_at')
            ->get();
    }

    /** Nama yang mudah dibaca untuk penerima pesan. */
    public function recipientName(?string $slug): ?string
    {
        if ($slug === null || $slug === '') {
            return null;
        }

        return match ($slug) {
            'po', 'product-owner' => 'Product Owner',
            'team' => 'Tim',
            default => $this->agent($slug)['name'] ?? Str::headline($slug),
        };
    }

    private function messages(array $agent, ?CarbonInterface $from, ?CarbonInterface $to, ?int $limit): Collection
    {
        return $this->between(ExecutionMessage::query(), $from, $to)
            ->with(['run.story.project'])
            ->where('sender_slug', $agent['slug'])
            ->latest('created_at')->latest('id')
            ->when($limit, fn (Builder $query) => $query->limit($limit))
            ->get()
            ->map(fn (ExecutionMessage $message) => [
                'at' => $message->created_at->copy()->timezone(self::ZONE),
                'kind' => 'Eksekusi',
                'text' => trim((string) $message->content),
                'context' => $this->storyContext($message->run?->story, 'Run #'.$message->execution_run_id),
                'recipient' => $this->recipientName($message->recipient_slug),
            ]);
    }

    private function commands(?CarbonInterface $from, ?CarbonInterface $to, ?int $limit): Collection
    {
        return $this->between(ChatCommand::query(), $from, $to)
            ->with(['story', 'project'])
            ->latest('created_at')->latest('id')
            ->when($limit, fn (Builder $query) => $query->limit($limit))
            ->get()
            ->map(fn (ChatCommand $command) => [
                'at' => $command->created_at->copy()->timezone(self::ZONE),
                'kind' => 'Perintah PO',
                'text' => 'Merumuskan perintah PO: '.Str::limit(trim((string) ($command->title ?: $command->command)), 300)
                    .' ('.(self::PHASES[$command->phase] ?? Str::lower((string) $command->phase)).')',
                'context' => $this->storyContext($command->story, $command->project?->name),
                'recipient' => 'Product Owner',
            ]);
    }

    private function tasks(array $agent, ?CarbonInterface $from, ?CarbonInterface $to, ?int $limit): Collection
    {
        return $this->between(Task::query(), $from, $to)
            ->with(['story.project'])
            ->where('assignee_profile', $agent['profile'])
            ->latest('created_at')
            ->when($limit, fn (Builder $query) => $query->limit($limit))
            ->get()
            ->map(fn (Task $task) => [
                'at' => $task->created_at->copy()->timezone(self::ZONE),
                'kind' => 'Task',
                'text' => trim($task->title.($task->description ? ' — '.$task->description : '').' (status saat dicatat: '.$task->status.')'),
                'context' => $this->storyContext($task->story, null),
                'recipient' => null,
            ]);
    }

    private function storyContext(?Story $story, ?string $fallback): ?string
    {
        if (! $story) {
            return $fallback;
        }

        return collect([$story->project?->name, $story->display_id.' · '.$story->title])->filter()->implode(' — ');
    }

    private function between(Builder $query, ?CarbonInterface $from, ?CarbonInterface $to): Builder
    {
        return $query
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from->copy()->startOfDay()->utc()))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<=', $to->copy()->endOfDay()->utc()));
    }
}
