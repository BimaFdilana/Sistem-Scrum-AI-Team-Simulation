<?php

namespace Tests\Feature;

use App\Exceptions\AiUnavailableException;
use App\Models\ChatCommand;
use App\Models\Project;
use App\Models\Sprint;
use App\Models\Story;
use App\Models\User;
use App\Services\ScrumMasterClient;
use App\Support\Chat\SprintChat;
use App\Support\Reports\SprintReviewFindings;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class SprintReviewReportTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{user: User, project: Project, sprint: Sprint} */
    private function sprintWithStories(): array
    {
        $project = Project::query()->create(['name' => 'SIPUA', 'description' => 'Sistem Informasi Pengajuan Usulan Anggaran', 'project_type' => 'NEW_PROJECT', 'stack' => 'Laravel', 'status' => 'BASELINE_READY']);
        $sprint = Sprint::create(['backlog_id' => $project->backlog()->firstOrCreate([], ['name' => 'B'])->id, 'project_id' => $project->id, 'name' => 'Sprint 2: Penyusunan & Pengajuan', 'goal' => 'Pengusul dapat menyusun usulan.', 'status' => 'ACTIVE', 'revision' => 1]);
        $story = fn (string $key, string $title, ?string $status, string $criteria) => Story::create([
            'project_id' => $project->id, 'sprint_id' => $sprint->id, 'user_story_key' => $key, 'title' => $title,
            'acceptance_criteria' => $criteria, 'origin' => 'BACKLOG', 'acceptance_status' => $status,
        ]);
        $story('US-08', 'Sebagai Pengusul dapat menyusun KAK & RAB <baru>', 'BERHASIL', "1. Pengusul dapat membuka form.\n2. Nomor usulan dibuat otomatis.");
        $story('US-09', 'Sebagai Pengusul dapat mengirim usulan', 'GAGAL', '1. Usulan terkirim ke Perencanaan.');
        $story('US-10', 'Sebagai Pengusul dapat melihat status', null, '- Status tampil.');

        return ['user' => User::factory()->create(), 'project' => $project, 'sprint' => $sprint];
    }

    private function documentXml(TestResponse $response): string
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'file .docx bisa dibuka');
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();

        return $xml;
    }

    private function validForm(array $overrides = []): array
    {
        return array_replace([
            'lampiran' => 'LAMPIRAN B', 'header' => 'LAMPIRAN SKRIPSI', 'footer' => 'Implementasi Agile Scrum',
            'nama_aplikasi' => 'SIPUA (Sistem Informasi Pengajuan Usulan Anggaran)', 'subjudul' => 'SIPUA — PTN Vokasi',
            'peran_terlibat' => 'Product Owner, Scrum Master',
            'penandatangan' => [
                ['peran' => 'Mengetahui / Menyetujui, Product Owner', 'nama' => 'Budi Santoso, S.T', 'nomor' => 'NIP. 199001012020121001'],
                ['peran' => '', 'nama' => 'diabaikan', 'nomor' => ''],
            ],
            'tanggal' => '2026-10-12', 'ringkasan' => '', 'catatan_po' => 'Modul berjalan sesuai kebutuhan.', 'keputusan' => '',
            'temuan' => [['judul' => 'Alur verifikasi Wadir', 'uraian' => 'Perlu Wadir II.', 'tindak_lanjut' => 'Dirumuskan sebagai US-38.']],
        ], $overrides);
    }

    public function test_sprint_card_offers_the_review_report_export(): void
    {
        ['user' => $user, 'project' => $project, 'sprint' => $sprint] = $this->sprintWithStories();

        $this->actingAs($user)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('Export Laporan Review (Word)')
            ->assertSee(route('sprints.review-report.edit', $sprint), false);
    }

    public function test_form_is_prefilled_from_the_sprint_data(): void
    {
        ['user' => $user, 'sprint' => $sprint] = $this->sprintWithStories();

        $this->actingAs($user)->get(route('sprints.review-report.edit', $sprint))
            ->assertOk()
            ->assertSee('SIPUA — Sistem Informasi Pengajuan Usulan Anggaran')
            ->assertSee('mendemonstrasikan 3 user story')
            ->assertSee('1 item dinyatakan lulus')
            ->assertSee('US-09 belum lulus')
            ->assertSee('Simpan &amp; unduh Word (.docx)', false);
    }

    public function test_download_saves_the_form_and_returns_a_word_file_following_the_template(): void
    {
        ['user' => $user, 'project' => $project, 'sprint' => $sprint] = $this->sprintWithStories();

        $response = $this->actingAs($user)->post(route('sprints.review-report.download', $sprint), $this->validForm())->assertOk();

        $this->assertStringContainsString('wordprocessingml', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-sprint-review-sprint-2-sipua.docx', (string) $response->headers->get('Content-Disposition'));

        $xml = $this->documentXml($response);
        $this->assertTrue((new DOMDocument)->loadXML($xml), 'document.xml valid walau judul story memuat & dan <');
        $text = html_entity_decode(strip_tags(str_replace('</w:p>', "\n", $xml)));
        foreach ([
            'LAMPIRAN B: DOKUMENTASI SPRINT REVIEW — SPRINT 2',
            'Sprint 2 — Penyusunan & Pengajuan',
            'Senin, 12 Oktober 2026',
            '1. Ringkasan Hasil Demonstrasi',
            'Sebagai Pengusul dapat menyusun KAK & RAB <baru>',
            'Memenuhi 2 kriteria: Pengusul dapat membuka form; Nomor usulan dibuat otomatis.',
            'Temuan / Masukan 1: Alur verifikasi Wadir',
            'Tindak Lanjut Scrum: Dirumuskan sebagai US-38.',
            'Selesai (Done): US-08',
            'US-09 (Sebagai Pengusul dapat mengirim usulan, perlu revisi)',
            'Gambar B.1 — Sebagai Pengusul dapat menyusun KAK & RAB <baru>',
            'Catatan Product Owner: Modul berjalan sesuai kebutuhan.',
            'Disetujui dengan catatan',
            'Budi Santoso, S.T',
            'NIP. 199001012020121001',
            'Belum diuji',
        ] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('diabaikan', $text);
        $this->assertSame(2, substr_count($xml, '<w:strike'), 'pilihan status yang tidak berlaku dicoret (Lulus dan Revisi)');

        $this->assertSame('Budi Santoso, S.T', $project->fresh()->report_settings['penandatangan'][0]['nama']);
        $this->assertCount(1, $project->fresh()->report_settings['penandatangan']);
        $this->assertSame('2026-10-12', $sprint->fresh()->review_report['tanggal']);
        $this->assertNull($sprint->fresh()->review_report['ringkasan'], 'ringkasan kosong tetap otomatis');

        // Isian tersimpan dipakai lagi di form berikutnya.
        $this->actingAs($user)->get(route('sprints.review-report.edit', $sprint))
            ->assertSee('value="Budi Santoso, S.T"', false)
            ->assertSee('Alur verifikasi Wadir');
    }

    public function test_project_settings_are_shared_by_every_sprint_report(): void
    {
        ['user' => $user, 'project' => $project, 'sprint' => $sprint] = $this->sprintWithStories();
        $this->actingAs($user)->post(route('sprints.review-report.download', $sprint), $this->validForm())->assertOk();
        $next = Sprint::create(['backlog_id' => $sprint->backlog_id, 'project_id' => $project->id, 'name' => 'Sprint 3', 'status' => 'PLANNING', 'revision' => 1]);

        $this->actingAs($user)->get(route('sprints.review-report.edit', $next))
            ->assertOk()
            ->assertSee('value="Budi Santoso, S.T"', false)
            ->assertDontSee('Alur verifikasi Wadir');
    }

    public function test_invalid_form_returns_with_errors(): void
    {
        ['user' => $user, 'sprint' => $sprint] = $this->sprintWithStories();

        $this->actingAs($user)->from(route('sprints.review-report.edit', $sprint))
            ->post(route('sprints.review-report.download', $sprint), $this->validForm(['tanggal' => '12-10-2026', 'nama_aplikasi' => '']))
            ->assertRedirect(route('sprints.review-report.edit', $sprint))
            ->assertSessionHasErrors(['tanggal', 'nama_aplikasi']);
    }

    private function withChatCommand(User $user, Sprint $sprint): void
    {
        ChatCommand::query()->create(['user_id' => $user->id, 'chat_conversation_id' => SprintChat::conversation($user, $sprint)->id, 'sprint_id' => $sprint->id, 'project_id' => $sprint->project_id, 'command' => 'tambahkan verifikasi Wadir II sebelum SPI', 'title' => 'Verifikasi Wadir II sebelum SPI', 'phase' => ChatCommand::CONFIRMED]);
    }

    public function test_traces_collect_po_commands_new_stories_and_rejections(): void
    {
        ['user' => $user, 'project' => $project, 'sprint' => $sprint] = $this->sprintWithStories();
        $this->withChatCommand($user, $sprint);
        $next = Sprint::create(['backlog_id' => $sprint->backlog_id, 'project_id' => $project->id, 'name' => 'Sprint 3: Verifikasi', 'status' => 'PLANNING', 'revision' => 1]);
        Story::create(['project_id' => $project->id, 'sprint_id' => $next->id, 'user_story_key' => 'US-38', 'title' => 'Alur Wadir II', 'origin' => 'BACKLOG']);

        $traces = app(SprintReviewFindings::class)->traces($sprint);

        $this->assertSame(['Verifikasi Wadir II sebelum SPI'], $traces['perintah']);
        $this->assertSame(['US-38 — Alur Wadir II (dijadwalkan: Sprint 3)'], $traces['story_baru']);
        $this->assertSame(['US-09 — Sebagai Pengusul dapat mengirim usulan'], $traces['ditolak']);
    }

    public function test_form_warns_that_the_ai_draft_uses_the_scrum_master_quota(): void
    {
        ['user' => $user, 'sprint' => $sprint] = $this->sprintWithStories();
        $this->withChatCommand($user, $sprint);

        $this->actingAs($user)->get(route('sprints.review-report.edit', $sprint))
            ->assertOk()
            ->assertSee('Susun dengan Scrum Master AI')
            ->assertSee('Memakai token / kuota model AI Scrum Master setiap kali diklik.')
            ->assertSee('memakai token / kuota model AI Scrum Master (satu kali permintaan)')
            ->assertSee('formaction="'.route('sprints.review-report.findings', $sprint).'"', false)
            ->assertSee('1 perintah PO lewat chat');
    }

    public function test_ai_draft_fills_the_findings_and_keeps_the_other_inputs(): void
    {
        ['user' => $user, 'project' => $project, 'sprint' => $sprint] = $this->sprintWithStories();
        $this->withChatCommand($user, $sprint);
        $this->mock(ScrumMasterClient::class, fn ($mock) => $mock->shouldReceive('sendMessage')->once()
            ->withArgs(fn (string $prompt) => str_contains($prompt, 'Verifikasi Wadir II sebelum SPI') && str_contains($prompt, 'US-09'))
            ->andReturn("Berikut draftnya:\n```json\n[{\"judul\":\"Penyesuaian Alur Verifikasi Wadir II\",\"uraian\":\"Usulan wajib melalui Wadir II.\",\"tindak_lanjut\":\"Dirumuskan sebagai US-38 untuk Sprint 3.\"}]\n```"));

        $this->actingAs($user)->post(route('sprints.review-report.findings', $sprint), $this->validForm(['temuan' => [['judul' => 'Temuan lama']]]))
            ->assertRedirect(route('sprints.review-report.edit', $sprint).'#temuan')
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Draf 1 temuan'));

        $review = $sprint->fresh()->review_report;
        $this->assertSame('Penyesuaian Alur Verifikasi Wadir II', $review['temuan'][0]['judul']);
        $this->assertCount(1, $review['temuan']);
        $this->assertSame('2026-10-12', $review['tanggal'], 'isian lain ikut tersimpan');
        $this->assertSame('Budi Santoso, S.T', $project->fresh()->report_settings['penandatangan'][0]['nama']);
    }

    public function test_ai_failure_keeps_the_findings_and_says_why(): void
    {
        ['user' => $user, 'sprint' => $sprint] = $this->sprintWithStories();
        $this->withChatCommand($user, $sprint);
        $this->mock(ScrumMasterClient::class, fn ($mock) => $mock->shouldReceive('sendMessage')->andThrow(new AiUnavailableException('QUOTA_EXHAUSTED')));

        $this->actingAs($user)->post(route('sprints.review-report.findings', $sprint), $this->validForm(['temuan' => [['judul' => 'Temuan manual']]]))
            ->assertSessionHas('error', fn (string $error) => str_contains($error, 'kuota model AI habis'));

        $this->assertSame('Temuan manual', $sprint->fresh()->review_report['temuan'][0]['judul']);
    }

    public function test_without_traces_the_ai_is_not_called(): void
    {
        ['user' => $user, 'project' => $project] = $this->sprintWithStories();
        $quiet = Sprint::create(['backlog_id' => $project->backlog->id, 'project_id' => $project->id, 'name' => 'Sprint 9', 'status' => 'ACTIVE', 'revision' => 1]);
        Story::create(['project_id' => $project->id, 'sprint_id' => $quiet->id, 'user_story_key' => 'US-90', 'title' => 'Beres', 'origin' => 'BACKLOG', 'acceptance_status' => 'BERHASIL']);
        $this->mock(ScrumMasterClient::class, fn ($mock) => $mock->shouldNotReceive('sendMessage'));

        $this->actingAs($user)->post(route('sprints.review-report.findings', $quiet), $this->validForm())
            ->assertSessionHas('error', fn (string $error) => str_contains($error, 'Kuota AI tidak dipakai'));
    }
}
