<?php

namespace App\Http\Controllers;

use App\Exceptions\AiUnavailableException;
use App\Models\Sprint;
use App\Support\Ai\AiQuota;
use App\Support\Reports\SprintReviewDocx;
use App\Support\Reports\SprintReviewFindings;
use App\Support\Reports\SprintReviewReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SprintReviewReportController extends Controller
{
    /** Kolom yang disimpan per project (berlaku untuk laporan semua sprint). */
    private const PROJECT_FIELDS = ['lampiran', 'header', 'footer', 'nama_aplikasi', 'subjudul', 'peran_terlibat', 'penandatangan'];

    /** Kolom yang disimpan per sprint. */
    private const SPRINT_FIELDS = ['tanggal', 'ringkasan', 'temuan', 'catatan_po', 'keputusan'];

    public function edit(Sprint $sprint, SprintReviewReport $report, SprintReviewFindings $findings): View
    {
        $sprint->load('project');
        $traces = $findings->traces($sprint);

        return view('sprints.review-report', [
            'sprint' => $sprint,
            'project' => $sprint->project,
            'settings' => $report->settings($sprint),
            'storyCount' => $sprint->stories()->count(),
            'traceCounts' => array_map('count', $traces),
            'hasTraces' => $findings->hasTraces($traces),
            'quota' => AiQuota::current(),
            'activePage' => 'backlog',
        ]);
    }

    /** Simpan isian form lalu unduh laporannya sebagai Word. */
    public function download(Request $request, Sprint $sprint, SprintReviewReport $report, SprintReviewDocx $docx): BinaryFileResponse
    {
        $this->persist($request, $sprint);

        $path = tempnam(sys_get_temp_dir(), 'review-').'.docx';
        $docx->write($report->build($sprint->fresh('project')), $path);

        return response()->download($path, $report->fileName($sprint), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Simpan isian form, lalu minta Scrum Master AI menyusun draf temuan dari jejak sprint.
     * Memakai kuota model AI; temuan yang sudah ada diganti draf baru.
     */
    public function draftFindings(Request $request, Sprint $sprint, SprintReviewFindings $findings): RedirectResponse
    {
        $this->persist($request, $sprint);
        $back = redirect()->route('sprints.review-report.edit', $sprint)->withFragment('temuan');

        $traces = $findings->traces($sprint);
        if (! $findings->hasTraces($traces)) {
            return $back->with('error', 'Tidak ada jejak yang bisa dirangkum (perintah PO, story baru, story ditolak, atau temuan QA). Kuota AI tidak dipakai. Isi temuan secara manual bila ada.');
        }

        try {
            $draft = $findings->draft($sprint, $traces);
        } catch (AiUnavailableException $exception) {
            return $back->with('error', $exception->errorCode === 'MODEL_PROBLEMATIC'
                ? $exception->getMessage()
                : 'Scrum Master AI belum bisa dihubungi'.(AiQuota::isQuotaText($exception->getMessage()) || $exception->errorCode === 'QUOTA_EXHAUSTED' ? ' karena kuota model AI habis' : '').'. Temuan tidak berubah; coba lagi nanti atau isi manual.');
        } catch (RuntimeException $exception) {
            return $back->with('error', 'Scrum Master AI belum berhasil menyusun temuan: '.$exception->getMessage().' Temuan tidak berubah.');
        }

        $sprint->forceFill(['review_report' => [...(array) $sprint->fresh()->review_report, 'temuan' => $draft]])->save();

        return $back->with('status', $draft === []
            ? 'Scrum Master AI menilai tidak ada temuan berarti dari jejak sprint ini. Isi manual bila ada masukan dari sesi review.'
            : 'Draf '.count($draft).' temuan dari Scrum Master AI sudah diisi. Periksa dan sesuaikan sebelum mengunduh Word.');
    }

    private function persist(Request $request, Sprint $sprint): void
    {
        $validated = $request->validate([
            'lampiran' => ['nullable', 'string', 'max:60'],
            'header' => ['nullable', 'string', 'max:120'],
            'footer' => ['nullable', 'string', 'max:200'],
            'nama_aplikasi' => ['required', 'string', 'max:300'],
            'subjudul' => ['nullable', 'string', 'max:200'],
            'peran_terlibat' => ['nullable', 'string', 'max:300'],
            'penandatangan' => ['nullable', 'array', 'max:'.SprintReviewReport::SIGNER_SLOTS],
            'penandatangan.*.peran' => ['nullable', 'string', 'max:150'],
            'penandatangan.*.nama' => ['nullable', 'string', 'max:150'],
            'penandatangan.*.nomor' => ['nullable', 'string', 'max:60'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'ringkasan' => ['nullable', 'string', 'max:5000'],
            'temuan' => ['nullable', 'array', 'max:'.SprintReviewReport::FINDING_SLOTS],
            'temuan.*.judul' => ['nullable', 'string', 'max:200'],
            'temuan.*.uraian' => ['nullable', 'string', 'max:2000'],
            'temuan.*.tindak_lanjut' => ['nullable', 'string', 'max:2000'],
            'catatan_po' => ['nullable', 'string', 'max:3000'],
            'keputusan' => ['nullable', 'string', 'max:500'],
        ]);

        $clean = fn (array $rows, string $key) => array_values(array_filter(
            array_map(fn ($row) => array_map(fn ($value) => trim((string) $value), (array) $row), $rows),
            fn (array $row) => ($row[$key] ?? '') !== '',
        ));
        $validated['penandatangan'] = $clean($validated['penandatangan'] ?? [], 'peran');
        $validated['temuan'] = $clean($validated['temuan'] ?? [], 'judul');
        // Kosong berarti "pakai teks otomatis" agar ringkasan dan keputusan ikut data terbaru.
        foreach (['ringkasan', 'keputusan'] as $field) {
            $validated[$field] = filled($validated[$field] ?? null) ? $validated[$field] : null;
        }

        $sprint->project->forceFill(['report_settings' => collect($validated)->only(self::PROJECT_FIELDS)->map(fn ($value) => $value ?? '')->all()])->save();
        $sprint->forceFill(['review_report' => collect($validated)->only(self::SPRINT_FIELDS)->all()])->save();
    }
}
