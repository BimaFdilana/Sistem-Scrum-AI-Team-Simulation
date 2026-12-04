<?php

namespace App\Support\Reports;

use App\Models\Sprint;
use App\Models\Story;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Isi Laporan Sprint Review (dokumentasi sprint review untuk lampiran).
 *
 * Bagian yang bisa dihitung dari data (daftar story, status demo, ringkasan acceptance
 * criteria, status item) dibuat otomatis. Identitas dokumen dan penandatangan disimpan
 * per project; catatan review (tanggal, temuan, catatan PO, keputusan) disimpan per sprint.
 * Semua nilai bisa diubah PO di form sebelum diunduh.
 */
class SprintReviewReport
{
    public const SIGNER_SLOTS = 9;

    public const FINDING_SLOTS = 5;

    /** Pengaturan project yang dipakai bila PO belum pernah mengisinya. */
    public function projectDefaults(Sprint $sprint): array
    {
        $project = $sprint->project;

        return [
            'lampiran' => 'LAMPIRAN B',
            'header' => 'LAMPIRAN SKRIPSI',
            'footer' => '',
            'nama_aplikasi' => trim($project->name.($project->description ? ' — '.Str::limit($project->description, 120, '') : '')),
            'subjudul' => $project->name,
            'peran_terlibat' => 'Product Owner, Scrum Master (AI Scrum Master), Development Team (AI-BE, AI-FE, AI-QA)',
            'penandatangan' => [
                ['peran' => 'Mengetahui / Menyetujui, Product Owner', 'nama' => '', 'nomor' => ''],
                ['peran' => 'Disusun oleh, Scrum Master / Peneliti', 'nama' => '', 'nomor' => ''],
            ],
        ];
    }

    /** Catatan sprint yang dipakai bila PO belum pernah mengisinya. */
    public function sprintDefaults(Sprint $sprint): array
    {
        $stories = $this->stories($sprint);
        $number = $this->sprintNumber($sprint);
        $notPassed = $stories->reject(fn (Story $story) => $story->acceptance_status === 'BERHASIL');

        return [
            'tanggal' => ($sprint->completed_at ?? $sprint->end_date ?? now())->format('Y-m-d'),
            'ringkasan' => $this->summaryParagraph($sprint, $stories),
            'temuan' => $notPassed
                ->filter(fn (Story $story) => $story->acceptance_status === 'GAGAL')
                ->take(self::FINDING_SLOTS)
                ->map(fn (Story $story) => [
                    'judul' => $story->display_id.' belum lulus: '.$this->featureName($story),
                    'uraian' => 'Hasil demonstrasi belum memenuhi seluruh Acceptance Criteria story ini.',
                    'tindak_lanjut' => 'Diperbaiki dan dijadwalkan ulang pada Sprint '.($number ? $number + 1 : 'berikutnya').'.',
                ])->values()->all(),
            'catatan_po' => '',
            'keputusan' => $notPassed->isEmpty()
                ? 'Disetujui — Lanjut ke Sprint Retrospective '.$this->sprintLabel($sprint).($number ? ' dan Sprint Planning Sprint '.($number + 1) : '').'.'
                : 'Disetujui dengan catatan — item yang belum lulus dibawa ke '.($number ? 'Sprint '.($number + 1) : 'sprint berikutnya').'.',
        ];
    }

    /** Pengaturan tersimpan digabung dengan nilai bawaan. */
    public function settings(Sprint $sprint): array
    {
        $project = array_replace($this->projectDefaults($sprint), array_filter((array) $sprint->project->report_settings, fn ($value) => $value !== null));
        $review = array_replace($this->sprintDefaults($sprint), array_filter((array) $sprint->review_report, fn ($value) => $value !== null));

        return [...$project, ...$review];
    }

    /** Data lengkap yang dirender ke dokumen. */
    public function build(Sprint $sprint): array
    {
        $settings = $this->settings($sprint);
        $stories = $this->stories($sprint);
        $letter = Str::of($settings['lampiran'])->afterLast(' ')->upper()->value() ?: 'B';

        return [
            ...$settings,
            'judul' => trim(Str::upper($settings['lampiran']).': DOKUMENTASI SPRINT REVIEW — '.Str::upper($this->sprintLabel($sprint)), ': '),
            'header_lengkap' => trim(Str::upper($settings['header']).' — DOKUMENTASI SPRINT REVIEW '.Str::upper($this->sprintLabel($sprint)).' ('.Str::upper($sprint->project->name).')', ' —'),
            'sprint_label' => $this->sprintLabel($sprint).($this->sprintTheme($sprint) ? ' — '.$this->sprintTheme($sprint) : ''),
            'tanggal_label' => $this->dateLabel($settings['tanggal']),
            'sprint_goal' => (string) ($sprint->goal ?: '—'),
            'items' => $stories->values()->map(fn (Story $story, int $index) => [
                'no' => $index + 1,
                'id' => $story->display_id,
                'fitur' => $this->featureName($story),
                'status' => match ($story->acceptance_status) {
                    'BERHASIL' => 'LULUS',
                    'GAGAL' => 'REVISI',
                    default => 'BELUM',
                },
                'verifikasi' => $this->verificationSummary($story),
            ])->all(),
            'selesai' => $stories->filter(fn (Story $story) => $story->acceptance_status === 'BERHASIL')
                ->map(fn (Story $story) => $story->display_id.' ('.$this->featureName($story).')')->values()->all(),
            'lanjutan' => $stories->reject(fn (Story $story) => $story->acceptance_status === 'BERHASIL')
                ->map(fn (Story $story) => $story->display_id.' ('.$this->featureName($story).($story->acceptance_status === 'GAGAL' ? ', perlu revisi' : ', belum diuji').')')->values()->all(),
            'gambar' => $stories->values()->map(fn (Story $story, int $index) => 'Gambar '.$letter.'.'.($index + 1).' — '.$this->featureName($story))->all(),
            'penandatangan' => collect($settings['penandatangan'] ?? [])
                ->filter(fn ($signer) => is_array($signer) && trim(($signer['peran'] ?? '').($signer['nama'] ?? '')) !== '')
                ->values()->all(),
            'temuan' => collect($settings['temuan'] ?? [])
                ->filter(fn ($finding) => is_array($finding) && trim((string) ($finding['judul'] ?? '')) !== '')
                ->values()->all(),
        ];
    }

    public function fileName(Sprint $sprint): string
    {
        return 'laporan-sprint-review-'.Str::slug($this->sprintLabel($sprint)).'-'.Str::slug($sprint->project->name).'.docx';
    }

    /** @return Collection<int, Story> */
    private function stories(Sprint $sprint): Collection
    {
        return $sprint->stories()->orderBy('id')->get()
            ->sortBy(fn (Story $story) => preg_match('/(\d+)/', (string) $story->user_story_key, $match) ? (int) $match[1] : 100000 + $story->id)
            ->values();
    }

    private function summaryParagraph(Sprint $sprint, Collection $stories): string
    {
        if ($stories->isEmpty()) {
            return 'Pada sesi Sprint Review '.$this->sprintLabel($sprint).', belum ada user story yang didemonstrasikan.';
        }

        $passed = $stories->where('acceptance_status', 'BERHASIL')->count();
        $revision = $stories->where('acceptance_status', 'GAGAL')->count();
        $pending = $stories->count() - $passed - $revision;
        $features = $stories->take(6)->map(fn (Story $story) => $this->shortName($story))->implode('; ');

        return 'Pada sesi Sprint Review '.$this->sprintLabel($sprint).', tim pengembang mendemonstrasikan '
            .$stories->count().' user story'.($sprint->goal ? ' untuk mencapai Sprint Goal: '.Str::lcfirst(rtrim($sprint->goal, '.')) : '').'. '
            .'Item yang didemonstrasikan meliputi '.$features.($stories->count() > 6 ? '; serta '.($stories->count() - 6).' item lainnya' : '').'. '
            .'Seluruh item diuji terhadap Acceptance Criteria; '.$passed.' item dinyatakan lulus dan diterima Product Owner'
            .($revision ? ', '.$revision.' item memerlukan revisi' : '')
            .($pending ? ', '.$pending.' item belum diuji' : '').'.';
    }

    /** Ringkasan acceptance criteria story dalam satu paragraf pendek. */
    private function verificationSummary(Story $story): string
    {
        $criteria = collect(preg_split('/\R+/', (string) ($story->acceptance_criteria ?: $story->refined_acceptance_criteria)))
            ->map(fn (string $line) => trim(preg_replace('/^\s*(?:\d+[.)]|[-*•])\s*/u', '', $line)))
            ->filter()
            ->values();

        if ($criteria->isEmpty()) {
            return $story->acceptance_status === 'BERHASIL' ? 'Diterima Product Owner setelah demonstrasi.' : '—';
        }

        $prefix = match ($story->acceptance_status) {
            'BERHASIL' => 'Memenuhi '.$criteria->count().' kriteria: ',
            'GAGAL' => 'Belum memenuhi seluruh kriteria: ',
            default => 'Kriteria yang diuji: ',
        };

        return Str::limit($prefix.$criteria->map(fn (string $line) => rtrim($line, '.;'))->implode('; ').'.', 420);
    }

    /** Judul story apa adanya, seperti yang ditulis PO. */
    private function featureName(Story $story): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) ($story->title ?: $story->refined_title)));
    }

    /** Judul story tanpa awalan "Sebagai <peran> (saya) ingin/dapat", untuk kalimat ringkasan. */
    private function shortName(Story $story): string
    {
        $short = preg_replace('/^sebagai\s+[^\s,]+,?\s+(?:saya\s+)?(?:ingin\s+|dapat\s+|bisa\s+)?/iu', '', $this->featureName($story));

        return Str::lcfirst(rtrim(trim((string) $short) ?: $this->featureName($story), '.;'));
    }

    private function sprintNumber(Sprint $sprint): ?int
    {
        return preg_match('/sprint\s*(\d+)/i', $sprint->name, $match) ? (int) $match[1] : null;
    }

    private function sprintLabel(Sprint $sprint): string
    {
        $number = $this->sprintNumber($sprint);

        return $number ? 'Sprint '.$number : Str::before($sprint->name, ':');
    }

    private function sprintTheme(Sprint $sprint): ?string
    {
        return str_contains($sprint->name, ':') ? trim(Str::after($sprint->name, ':')) : null;
    }

    private function dateLabel(?string $date): string
    {
        try {
            return CarbonImmutable::parse((string) $date)->locale('id')->translatedFormat('l, d F Y');
        } catch (\Throwable) {
            return (string) $date;
        }
    }
}
