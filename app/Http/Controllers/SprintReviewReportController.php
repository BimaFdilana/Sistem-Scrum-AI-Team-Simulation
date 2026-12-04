<?php

namespace App\Http\Controllers;

use App\Models\Sprint;
use App\Support\Reports\SprintReviewDocx;
use App\Support\Reports\SprintReviewReport;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SprintReviewReportController extends Controller
{
    /** Kolom yang disimpan per project (berlaku untuk laporan semua sprint). */
    private const PROJECT_FIELDS = ['lampiran', 'header', 'footer', 'nama_aplikasi', 'subjudul', 'peran_terlibat', 'penandatangan'];

    /** Kolom yang disimpan per sprint. */
    private const SPRINT_FIELDS = ['tanggal', 'ringkasan', 'temuan', 'catatan_po', 'keputusan'];

    public function edit(Sprint $sprint, SprintReviewReport $report): View
    {
        $sprint->load('project');

        return view('sprints.review-report', [
            'sprint' => $sprint,
            'project' => $sprint->project,
            'settings' => $report->settings($sprint),
            'storyCount' => $sprint->stories()->count(),
            'activePage' => 'backlog',
        ]);
    }

    /** Simpan isian form lalu unduh laporannya sebagai Word. */
    public function download(Request $request, Sprint $sprint, SprintReviewReport $report, SprintReviewDocx $docx): BinaryFileResponse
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

        $path = tempnam(sys_get_temp_dir(), 'review-').'.docx';
        $docx->write($report->build($sprint->fresh('project')), $path);

        return response()->download($path, $report->fileName($sprint), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }
}
