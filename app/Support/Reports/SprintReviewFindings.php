<?php

namespace App\Support\Reports;

use App\Models\ChatCommand;
use App\Models\ExecutionFinding;
use App\Models\Sprint;
use App\Models\Story;
use App\Services\ScrumMasterClient;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Bahan bagian "Catatan Masukan, Temuan, dan Tindak Lanjut Backlog" Laporan Sprint Review.
 *
 * traces() mengumpulkan jejak yang tercatat selama sprint (tanpa AI): perintah PO lewat chat,
 * story baru yang dirumuskan untuk sprint berikutnya, story yang ditolak, dan temuan QA.
 * draft() meminta Scrum Master AI merangkum jejak itu menjadi temuan bergaya template.
 * draft() memakai kuota model AI, jadi hanya dijalankan atas permintaan PO.
 */
class SprintReviewFindings
{
    private const MAX_PER_KIND = 15;

    public function __construct(private ScrumMasterClient $scrumMaster) {}

    /**
     * @return array{perintah: array<int, string>, story_baru: array<int, string>, ditolak: array<int, string>, qa: array<int, string>}
     */
    public function traces(Sprint $sprint): array
    {
        $since = $sprint->started_at ?? $sprint->created_at;
        $until = $sprint->completed_at ?? now();
        $sprintNumber = fn (?Sprint $other) => $other ? Str::before($other->name, ':') : 'Backlog';

        $commands = ChatCommand::query()->with('story')
            ->where('sprint_id', $sprint->id)
            ->whereNull('parent_id')
            ->whereNotIn('phase', [ChatCommand::CANCELLED, ChatCommand::NOT_UNDERSTOOD])
            ->latest('id')->limit(self::MAX_PER_KIND)->get()
            ->map(fn (ChatCommand $command) => Str::limit(trim((string) ($command->title ?: $command->command)), 220)
                .($command->story ? ' → dikerjakan sebagai '.$command->story->display_id.($command->story->acceptance_status ? ' ('.$command->story->acceptance_status.')' : '') : ''))
            ->values()->all();

        $newStories = Story::query()->with('sprint')
            ->where('project_id', $sprint->project_id)
            ->where('origin', '!=', 'CHAT')
            ->where(fn ($query) => $query->whereNull('sprint_id')->orWhere('sprint_id', '>', $sprint->id))
            ->whereBetween('created_at', [$since, $until])
            ->orderBy('id')->limit(self::MAX_PER_KIND)->get()
            ->map(fn (Story $story) => $story->display_id.' — '.Str::limit($story->title, 200).' (dijadwalkan: '.$sprintNumber($story->sprint).')')
            ->values()->all();

        $rejected = $sprint->stories()->where('acceptance_status', 'GAGAL')->orderBy('id')->limit(self::MAX_PER_KIND)->get()
            ->map(fn (Story $story) => $story->display_id.' — '.Str::limit($story->title, 200))
            ->values()->all();

        $qa = ExecutionFinding::query()
            ->join('execution_runs', 'execution_runs.id', '=', 'execution_findings.execution_run_id')
            ->join('stories', 'stories.id', '=', 'execution_runs.story_id')
            ->where('stories.sprint_id', $sprint->id)
            ->whereIn('execution_findings.severity', ['high', 'critical'])
            ->orderByDesc('execution_findings.id')
            ->limit(self::MAX_PER_KIND)
            ->get(['execution_findings.issue', 'stories.user_story_key', 'stories.id as story_id'])
            ->map(fn ($finding) => ($finding->user_story_key ?: 'Story #'.$finding->story_id).': '.Str::limit(trim((string) $finding->issue), 200))
            ->values()->all();

        return ['perintah' => $commands, 'story_baru' => $newStories, 'ditolak' => $rejected, 'qa' => $qa];
    }

    public function hasTraces(array $traces): bool
    {
        return collect($traces)->flatten()->isNotEmpty();
    }

    /**
     * Minta Scrum Master AI menyusun draf temuan. Memakai kuota model AI.
     *
     * @return array<int, array{judul: string, uraian: string, tindak_lanjut: string}>
     *
     * @throws RuntimeException bila AI tidak bisa dihubungi atau jawabannya tidak terbaca
     */
    public function draft(Sprint $sprint, array $traces): array
    {
        $section = fn (string $title, array $lines) => $title.":\n".($lines === [] ? '- (tidak ada)' : '- '.implode("\n- ", $lines));
        $prompt = implode("\n\n", [
            'Sebagai Scrum Master, susun bagian "Catatan Masukan, Temuan, dan Tindak Lanjut Backlog" untuk dokumen Sprint Review (lampiran skripsi, bahasa Indonesia baku).',
            'Gunakan HANYA jejak di bawah. Gabungkan jejak yang membahas hal sama. Abaikan hal teknis kecil yang tidak relevan bagi pengguna. Maksimal '.SprintReviewReport::FINDING_SLOTS.' temuan, urut dari yang paling penting.',
            'Setiap temuan: "judul" (frasa singkat, mis. "Penyesuaian Alur Verifikasi Berjenjang Lintas Wadir dan SPI"), "uraian" (1–2 kalimat kondisi yang ditemukan), "tindak_lanjut" (1 kalimat; sebut ID story bila ada, mis. "Dirumuskan sebagai User Story baru (US-38) untuk Sprint 3.").',
            'Kembalikan HANYA JSON array, tanpa penjelasan: [{"judul":"...","uraian":"...","tindak_lanjut":"..."}]. Bila tidak ada temuan berarti, kembalikan [].',
            'Sprint: '.$sprint->name."\nSprint Goal: ".($sprint->goal ?: '-'),
            $section('Perintah/masukan PO lewat chat selama sprint', $traces['perintah']),
            $section('User story baru yang dirumuskan selama sprint untuk sprint berikutnya', $traces['story_baru']),
            $section('Story yang ditolak PO (GAGAL)', $traces['ditolak']),
            $section('Temuan penting QA saat review hasil kerja', $traces['qa']),
        ]);

        $answer = $this->scrumMaster->sendMessage($prompt, 'sprint-review-findings-'.$sprint->id.'-'.now()->timestamp);

        return $this->parse($answer);
    }

    /** @return array<int, array{judul: string, uraian: string, tindak_lanjut: string}> */
    public function parse(string $answer): array
    {
        $json = preg_match('/\[[\s\S]*\]/', $answer, $match) ? $match[0] : '';
        $items = json_decode($json, true);
        if (! is_array($items)) {
            throw new RuntimeException('Jawaban Scrum Master AI bukan daftar temuan yang terbaca.');
        }

        return collect($items)
            ->filter(fn ($item) => is_array($item) && trim((string) ($item['judul'] ?? '')) !== '')
            ->take(SprintReviewReport::FINDING_SLOTS)
            ->map(fn (array $item) => [
                'judul' => Str::limit(trim((string) $item['judul']), 200, ''),
                'uraian' => Str::limit(trim((string) ($item['uraian'] ?? '')), 2000, ''),
                'tindak_lanjut' => Str::limit(trim((string) ($item['tindak_lanjut'] ?? '')), 2000, ''),
            ])->values()->all();
    }
}
